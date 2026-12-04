<?php

declare(strict_types=1);

namespace Mignuti\Geo\Analysis;

use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Texts of the checks in the language of the backend user. The core only returns check IDs, status and numbers;
 * stored results stay language-neutral.
 */
final class Messages
{
    public const LL = 'LLL:EXT:mignuti_geo/Resources/Private/Language/locallang.xlf:';
    public const GROUPS = ['access', 'answers', 'content', 'trust'];

    private LanguageService $lang;

    public function __construct(?string $language = null)
    {
        $current = $GLOBALS['LANG'] ?? null;
        if ($language === null && $current instanceof LanguageService) {
            $this->lang = $current;
        } else {
            $this->lang = GeneralUtility::makeInstance(LanguageServiceFactory::class)->create($language ?? 'default');
        }
    }

    public function label(string $key, mixed ...$args): string
    {
        $text = (string) $this->lang->sL(self::LL . $key);
        if ($text === '') {
            $text = $key;
        }
        if ($args !== []) {
            try {
                $text = vsprintf($text, array_map(static fn ($a): string => (string) $a, $args));
            } catch (\Throwable) {
            }
        }

        return $text;
    }

    public function status(string $status): string
    {
        return $this->label('status.' . ($status !== '' ? $status : 'none'));
    }

    /**
     * @param array{id: string, group: string, status: string, params?: array<string, int|string>} $check
     * @return array{id: string, group: string, status: string, title: string, text: string}
     */
    public function check(array $check): array
    {
        [$key, $args] = self::variant($check);

        return [
            'id' => (string) $check['id'],
            'group' => (string) $check['group'],
            'status' => (string) $check['status'],
            'title' => $this->label('check.' . $check['id']),
            'text' => $this->label('check.' . $check['id'] . '.' . $key, ...$args),
        ];
    }

    /**
     * Checks sorted for display: problems first, then improvements, then good, then notes.
     *
     * @param list<array<string, mixed>> $checks
     * @return list<array{id: string, group: string, status: string, title: string, text: string}>
     */
    public function checks(array $checks): array
    {
        $order = ['bad' => 0, 'ok' => 1, 'good' => 2, 'info' => 3];
        $out = array_map(fn (array $c): array => $this->check($c), $checks);
        usort($out, static fn (array $a, array $b): int => ($order[$a['status']] ?? 9) <=> ($order[$b['status']] ?? 9));

        return $out;
    }

    /**
     * Text variant and its numbers (same wording rules as the WordPress plugin).
     *
     * @param array<string, mixed> $c
     * @return array{0: string, 1: list<int|string>}
     */
    public static function variant(array $c): array
    {
        $p = (array) ($c['params'] ?? []);
        $n = static fn (string $k): int => (int) ($p[$k] ?? 0);
        $one = static fn (string $base, string $k): string => $n($k) === 1 ? $base . '.one' : $base;
        $st = (string) $c['status'];

        return match ((string) $c['id']) {
            'indexable' => [$st === 'good' ? 'good' : 'bad', []],
            'crawlers' => $st === 'good' ? ['good', []] : ($st === 'bad' ? ['bad', []] : [$one('ok', 'blocked'), [$n('blocked')]]),
            'schema' => $st === 'good' ? ['good', [(string) ($p['types'] ?? '')]] : ((string) ($p['missing'] ?? '') !== '' ? ['missing', [(string) $p['missing']]] : ['none', []]),
            'lead' => $st === 'bad' ? ['empty', []] : ($st === 'good' ? [$one('good', 'words'), [$n('words')]] : ($n('words') > $n('max') ? ['long', [$n('words'), $n('max')]] : ['short', [$n('max')]])),
            'question_headings' => $st === 'good' ? [$one('good', 'questions'), [$n('questions')]] : ($st === 'bad' ? ['bad', []] : ($n('headings') > 0 ? ['some', []] : ['short', []])),
            'direct_answers' => $st === 'info' ? ['info', []] : ($st === 'good' ? ['good', [$n('answered'), $n('questions')]] : ['ok', [$n('answered'), $n('questions'), $n('max')]]),
            'length' => $st === 'good' ? [$one('good', 'words'), [$n('words')]] : ($st === 'ok' ? ['ok', [$n('words'), $n('min')]] : [$one('bad', 'words'), [$n('words')]]),
            'structure' => [$st === 'info' ? 'info' : ($st === 'good' ? 'good' : 'ok'), []],
            'paragraphs' => $st === 'info' ? ['info', []] : ($st === 'good' ? ['good', [$n('avg')]] : ['ok', [$n('avg'), $n('max')]]),
            'facts' => $st === 'info' ? ['info', []] : ($st === 'good' ? [$one('good', 'facts'), [$n('facts')]] : ($st === 'ok' ? ['ok', [$n('facts'), $n('needed')]] : ['bad', []])),
            'sources' => $st === 'good' ? ['good', [$n('links'), $n('quotes')]] : ['ok', []],
            'freshness' => $st === 'info' ? ['info', []] : ($st === 'good' ? ($n('months') === 0 ? ['now', []] : [$one('good', 'months'), [$n('months')]]) : ($st === 'ok' ? ['ok', [$n('months')]] : ['bad', [$n('months')]])),
            'author' => [$st === 'good' ? 'good' : 'ok', []],
            default => ['info', []],
        };
    }
}

<?php

declare(strict_types=1);

namespace Mignuti\Geo\Analysis;

use Mignuti\Geo\Core\CoreLoader;
use Mignuti\Geo\Domain\Crawlers;
use Mignuti\Geo\Domain\Llms;
use Mignuti\Geo\Domain\Settings;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * GEO check of one detail page of a record (entry of Mignuti\Geo\Domain\RecordPages): fetches the rendered page,
 * runs the core analyzer on its content area and stores the result together with title, description and the
 * Markdown of the content (llms.txt / llms-full.txt read it from there). No fallback to content elements: they belong
 * to the plugin page, not to the record.
 */
final class RecordAnalysis
{
    /** Part of the state: a new version of the checks re-checks all detail pages. */
    public const RULES_VERSION = PageAnalysis::RULES_VERSION . '-r1';
    private const MARKDOWN_MAX = 200000;

    /**
     * @param array<string, mixed> $entry
     * @return array<string, mixed>
     */
    public function run(Site $site, array $entry, bool $persist = false, bool $useCache = true): array
    {
        $settings = Settings::forSite($site);
        $languageId = (int) $entry['language'];
        $state = self::state($entry, $settings);
        $content = GeneralUtility::makeInstance(ContentFetcher::class)->fetch($site, (int) $entry['detailPage'], $languageId, (string) $entry['url'], $state, $settings, $useCache, false);
        $repo = GeneralUtility::makeInstance(RecordResultRepository::class);
        $out = ['id' => $entry['id'], 'url' => $entry['url'], 'language' => $languageId, 'state' => $state];
        if ($content['source'] !== 'frontend') {
            if ($persist) {
                $repo->save($site->getIdentifier(), $entry, [], 'error', $state, ['title' => (string) $entry['title'], 'description' => (string) $entry['description'], 'fetchError' => $content['fetchError']]);
            }

            return $out + ['error' => 'fetch', 'fetchError' => $content['fetchError']];
        }
        CoreLoader::load();
        $access = Crawlers::searchAccess($site, $settings);
        $url = (string) $entry['url'];
        $result = \Mignuti_Geo_Analyzer::analyze([
            'html' => $content['scope'],
            'site_host' => strtolower((string) preg_replace('/^www\./', '', (string) parse_url($url, \PHP_URL_HOST))),
            'is_article' => false,
            'noindex' => $content['noindex'],
            'search_blocked' => \count($access['blocked']),
            'search_total' => $access['total'],
            'modified' => (int) $entry['modified'],
            'now' => time(),
            'author' => '',
            'schema_types' => array_values(array_filter(\Mignuti_Geo_Schema::detect_types($content['html']))),
            'skip_classes' => $settings->skipClasses(),
        ], $settings->thresholds());
        $result['status'] = ['green' => 'good', 'yellow' => 'ok', 'red' => 'bad'][$result['light']] ?? 'bad';
        $problems = 0;
        $improvements = 0;
        foreach ($result['checks'] as $c) {
            $problems += $c['status'] === 'bad' ? 1 : 0;
            $improvements += $c['status'] === 'ok' ? 1 : 0;
        }
        $result['stats'] = ['problems' => $problems, 'improvements' => $improvements, 'words' => (int) $result['words'], 'blocked' => $access['blocked']];

        $h1 = (string) ($content['h1'] ?? '');
        $title = $h1 !== '' ? $h1 : ((string) $entry['title'] !== '' ? (string) $entry['title'] : (string) ($content['title'] ?? ''));
        $description = (string) ($content['description'] ?? '') !== '' ? (string) $content['description'] : (string) $entry['description'];
        try {
            $origin = Llms::origin($site->getLanguageById($languageId));
        } catch (\Throwable) {
            $origin = '';
        }
        $origin = $origin !== '' ? $origin : (string) preg_replace('#^(https?://[^/]+).*$#i', '$1', $url);
        $markdown = trim((new \Mignuti_Geo_Markdown($origin, $settings->skipClasses(), false))->convert($content['scope']));
        if (\strlen($markdown) > self::MARKDOWN_MAX) {
            $markdown = mb_strcut($markdown, 0, self::MARKDOWN_MAX);
        }
        if ($persist) {
            $repo->save($site->getIdentifier(), $entry, $result, 'frontend', $state, [
                'title' => $title,
                'description' => $description,
                'markdown' => $markdown,
                'noindex' => $content['noindex'],
            ]);
        }

        return $out + ['result' => $result, 'title' => $title, 'source' => 'frontend', 'settings' => $settings->all()];
    }

    /** @param array<string, mixed> $entry */
    public static function state(array $entry, Settings $settings): string
    {
        return sha1((string) $entry['state'] . '|' . self::RULES_VERSION . '|' . sha1(serialize($settings->all())));
    }

    /**
     * Results age by themselves ("up to date" depends on today), like pages.
     *
     * @param array<string, mixed>|null $stored
     * @param array<string, mixed> $entry
     */
    public static function isStale(?array $stored, array $entry, Settings $settings): bool
    {
        return $stored === null || ($stored['state'] ?? '') !== self::state($entry, $settings) || (int) ($stored['analyzed'] ?? 0) < time() - 14 * 86400;
    }

    /** llms.txt / llms-full.txt contain the stored titles and Markdown: call once after a batch of run(…, true). */
    public static function flushLlms(): void
    {
        try {
            GeneralUtility::makeInstance(CacheManager::class)->getCache('mignuti_geo')->flushByTag(Llms::RECORDS_TAG);
        } catch (\Throwable) {
        }
    }
}

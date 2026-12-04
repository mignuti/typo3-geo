<?php

declare(strict_types=1);

namespace Mignuti\Geo\Domain;

use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * Settings of Mignuti GEO per site: defaults ← site settings mignutiGeo.* (TYPO3 13+: site set "mignuti/geo" and the
 * site settings editor; TYPO3 12: config/sites/<site>/settings.yaml). Read without TypoScript, because robots.txt,
 * llms.txt and the Markdown versions are answered before any page is rendered.
 */
final class Settings
{
    public const DEFAULTS = [
        // AI crawler rules (robots.txt). allow | block per purpose, plus single overrides "Token:block, Token:allow".
        'crawlersTraining' => 'allow',
        'crawlersSearch' => 'allow',
        'crawlersUser' => 'allow',
        'crawlersOverrides' => '',
        // llms.txt / llms-full.txt / Markdown versions.
        'llmsEnabled' => 1,
        'llmsFullEnabled' => 1,
        'llmsSummary' => '',
        'llmsDetails' => '',
        'llmsMaxPages' => 200,
        'markdownEnabled' => 1,
        // Structured data (JSON-LD).
        'schemaEnabled' => 1,
        'schemaFaq' => 1,
        'schemaBreadcrumb' => 1,
        'orgType' => 'Organization',
        'orgName' => '',
        'orgDescription' => '',
        'orgLogo' => '',
        'orgEmail' => '',
        'orgPhone' => '',
        'orgStreet' => '',
        'orgZip' => '',
        'orgCity' => '',
        'orgRegion' => '',
        'orgCountry' => '',
        'orgSameAs' => '',
        // Statistics.
        'statsEnabled' => 1,
        'statsRetentionDays' => 395,
        // Analysis.
        'contentSelector' => 'main',
        'skipClasses' => '',
        'doktypes' => '1',
        'minWords' => 300,
        'leadMaxWords' => 80,
        'answerMaxWords' => 70,
        'freshMonths' => 12,
        'staleMonths' => 24,
        'scoreGood' => 75,
        'scoreOk' => 45,
    ];

    /** Classes whose content never counts (consent placeholders of the Mignuti family, screen reader shortcuts). */
    public const SKIP_CLASSES = ['mig-consent-placeholder', 'mig-consent-embed', 'mig-map__placeholder', 'mig-video__placeholder', 'mig-video__consent', 'mig-social-feed__placeholder', 'screen-reader-shortcut', 'visually-hidden-focusable'];

    /** @var array<string, int|string> */
    private array $values;

    /** @var array<string, self> */
    private static array $cache = [];

    /** @param array<string, mixed> $overrides */
    private function __construct(array $overrides)
    {
        $values = self::DEFAULTS;
        foreach ($overrides as $key => $value) {
            if (!\array_key_exists($key, self::DEFAULTS) || $value === null || \is_array($value)) {
                continue;
            }
            if (\is_bool($value)) {
                $value = $value ? 1 : 0;
            }
            $values[$key] = \is_int(self::DEFAULTS[$key]) ? (int) $value : trim((string) $value);
        }
        foreach (['crawlersTraining', 'crawlersSearch', 'crawlersUser'] as $key) {
            $values[$key] = $values[$key] === 'block' ? 'block' : 'allow';
        }
        $this->values = $values;
    }

    public static function forSite(?Site $site): self
    {
        if ($site === null) {
            return new self([]);
        }
        $id = $site->getIdentifier();

        return self::$cache[$id] ??= new self(self::siteSettings($site));
    }

    /** @param array<string, mixed> $values */
    public static function fromArray(array $values): self
    {
        return new self($values);
    }

    /** @return array<string, mixed> */
    private static function siteSettings(Site $site): array
    {
        $out = [];
        try {
            if (method_exists($site, 'getSettings')) {
                $settings = $site->getSettings();
                foreach (array_keys(self::DEFAULTS) as $key) {
                    if ($settings->has('mignutiGeo.' . $key)) {
                        $out[$key] = $settings->get('mignutiGeo.' . $key);
                    }
                }
            }
        } catch (\Throwable) {
        }
        $raw = $site->getConfiguration()['settings']['mignutiGeo'] ?? null;
        if (\is_array($raw)) {
            foreach ($raw as $key => $value) {
                $out[$key] ??= $value;
            }
        }

        return $out;
    }

    public function int(string $key): int
    {
        return (int) $this->values[$key];
    }

    public function bool(string $key): bool
    {
        return (int) $this->values[$key] === 1;
    }

    public function string(string $key): string
    {
        return (string) $this->values[$key];
    }

    /** @return array<string, int|string> */
    public function all(): array
    {
        return $this->values;
    }

    /** @return list<int> */
    public function doktypes(): array
    {
        return array_values(array_filter(array_map('intval', explode(',', $this->string('doktypes')))));
    }

    /** @return list<string> */
    public function skipClasses(): array
    {
        $own = array_filter(array_map('trim', preg_split('/[\s,]+/', $this->string('skipClasses')) ?: []));

        return array_values(array_unique(array_merge(self::SKIP_CLASSES, $own)));
    }

    /** @return array{training: string, search: string, user: string} */
    public function purposePolicy(): array
    {
        return ['training' => $this->string('crawlersTraining'), 'search' => $this->string('crawlersSearch'), 'user' => $this->string('crawlersUser')];
    }

    /** @return array<string, string> token → allow|block (case of the token as in the crawler list) */
    public function overrides(): array
    {
        $out = [];
        foreach (preg_split('/[,;\n]+/', $this->string('crawlersOverrides')) ?: [] as $part) {
            $part = trim($part);
            if ($part === '' || !str_contains($part, ':')) {
                continue;
            }
            [$token, $rule] = array_map('trim', explode(':', $part, 2));
            $rule = strtolower($rule);
            if ($token !== '' && ($rule === 'allow' || $rule === 'block')) {
                $out[$token] = $rule;
            }
        }

        return $out;
    }

    /** Thresholds for the core analyzer (keys of Mignuti_Geo_Analyzer::defaults()). @return array<string, int> */
    public function thresholds(): array
    {
        $min = max(50, $this->int('minWords'));

        return [
            'min_words' => $min,
            'min_words_bad' => (int) round($min * 0.4),
            'lead_max_words' => max(20, $this->int('leadMaxWords')),
            'answer_max_words' => max(20, $this->int('answerMaxWords')),
            'fresh_months' => max(1, $this->int('freshMonths')),
            'stale_months' => max($this->int('freshMonths') + 1, $this->int('staleMonths')),
            'green' => min(100, max(1, $this->int('scoreGood'))),
            'yellow' => min(max(1, $this->int('scoreGood')) - 1, max(1, $this->int('scoreOk'))),
        ];
    }

    /** @return list<string> */
    public function sameAs(): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/[\s,]+/', $this->string('orgSameAs')) ?: []), static fn (string $u): bool => (bool) preg_match('#^https?://#i', $u)));
    }
}

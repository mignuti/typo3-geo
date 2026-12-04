<?php

declare(strict_types=1);

namespace Mignuti\Geo\Domain;

use Mignuti\Geo\Analysis\RecordResultRepository;
use Mignuti\Geo\Core\CoreLoader;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * llms.txt (llmstxt.org) and llms-full.txt of a site language. Sections follow the page tree: main pages (first level),
 * then one section per main page with its sub pages; pages hidden in menus go to "Optional" (legal pages and the like).
 * Links point to the Markdown versions when they are switched on. Detail pages of records (RecordPages: study
 * programmes, news …) get one section per source; llms-full.txt takes their content from the stored check results.
 * Cached in the cache "mignuti_geo" (group pages, tag RECORDS_TAG for new check results).
 */
final class Llms
{
    public const RECORDS_TAG = 'mgeo_records';
    private const FULL_MAX_BYTES = 2_000_000;
    private const RECORDS_MAX = 2000;

    public function txt(Site $site, SiteLanguage $language, Settings $settings): string
    {
        $cache = GeneralUtility::makeInstance(CacheManager::class)->getCache('mignuti_geo');
        $key = 'llms_' . sha1($site->getIdentifier() . '|' . $language->getLanguageId() . '|' . serialize($settings->all()));
        if (\is_string($hit = $cache->get($key))) {
            return $hit;
        }
        CoreLoader::load();
        $pages = GeneralUtility::makeInstance(PageTree::class)->publicPages($site, $language->getLanguageId(), $settings, max(1, $settings->int('llmsMaxPages')));
        $md = $settings->bool('markdownEnabled');
        $byUid = [];
        foreach ($pages as $p) {
            $byUid[$p['default']] = $p;
        }
        $main = [];
        $sub = [];
        $optional = [];
        foreach ($pages as $p) {
            $link = ['title' => $p['title'], 'url' => self::url($site, $language, $p['default'], $md)];
            if ($p['description'] !== '') {
                $link['description'] = $p['description'];
            }
            if ($p['navHide'] && $p['level'] > 0) {
                $optional[] = $link;
            } elseif ($p['level'] <= 1) {
                $main[] = $link;
            } else {
                $sub[$p['top']][] = $link;
            }
        }
        $sections = [];
        if ($main !== []) {
            $sections[] = ['title' => str_starts_with(strtolower((string) $language->getLocale()), 'de') ? 'Hauptseiten' : 'Main pages', 'links' => $main];
        }
        foreach ($sub as $top => $links) {
            $sections[] = ['title' => $byUid[$top]['title'] ?? 'Pages', 'links' => $links];
        }
        foreach ($this->recordSections($site, $language->getLanguageId(), $md) as $section) {
            $sections[] = $section;
        }
        if ($optional !== []) {
            $sections[] = ['title' => 'Optional', 'optional' => true, 'links' => $optional];
        }
        $root = $byUid[$site->getRootPageId()] ?? null;
        $summary = $settings->string('llmsSummary') !== '' ? $settings->string('llmsSummary') : (string) ($root['description'] ?? '');
        $out = \Mignuti_Geo_Llms::build(['name' => self::siteName($site, $language), 'summary' => $summary, 'details' => $settings->string('llmsDetails')], $sections);
        $cache->set($key, $out, ['pages', self::RECORDS_TAG], 3600);

        return $out;
    }

    public function full(Site $site, SiteLanguage $language, Settings $settings): string
    {
        $cache = GeneralUtility::makeInstance(CacheManager::class)->getCache('mignuti_geo');
        $key = 'llmsfull_' . sha1($site->getIdentifier() . '|' . $language->getLanguageId() . '|' . serialize($settings->all()));
        if (\is_string($hit = $cache->get($key))) {
            return $hit;
        }
        CoreLoader::load();
        $pages = GeneralUtility::makeInstance(PageTree::class)->publicPages($site, $language->getLanguageId(), $settings, max(1, $settings->int('llmsMaxPages')));
        $base = self::origin($language);
        $converter = new \Mignuti_Geo_Markdown($base, $settings->skipClasses(), false);
        $docs = [];
        $size = 0;
        foreach ($pages as $p) {
            $html = RecordContent::html($site, $p['default'], $language->getLanguageId(), true);
            $markdown = trim($converter->convert($html));
            if ($markdown === '') {
                continue;
            }
            $docs[] = ['title' => $p['title'], 'url' => self::url($site, $language, $p['default'], false), 'markdown' => $markdown, 'updated' => $p['modified'] > 0 ? date('Y-m-d', $p['modified']) : ''];
            $size += \strlen($markdown);
            if ($size > self::FULL_MAX_BYTES) {
                break;
            }
        }
        if ($size <= self::FULL_MAX_BYTES) {
            foreach ($this->recordDocs($site, $language->getLanguageId()) as $doc) {
                $docs[] = $doc;
                $size += \strlen($doc['markdown']);
                if ($size > self::FULL_MAX_BYTES) {
                    break;
                }
            }
        }
        $root = null;
        foreach ($pages as $p) {
            if ($p['default'] === $site->getRootPageId()) {
                $root = $p;
            }
        }
        $summary = $settings->string('llmsSummary') !== '' ? $settings->string('llmsSummary') : (string) ($root['description'] ?? '');
        $out = \Mignuti_Geo_Llms::build_full(['name' => self::siteName($site, $language), 'summary' => $summary], $docs, self::FULL_MAX_BYTES);
        $cache->set($key, $out, ['pages', self::RECORDS_TAG], 6 * 3600);

        return $out;
    }

    /**
     * One section per record source: title and description from the record (fields of the source) or from the last
     * check of the rendered detail page; detail pages found noindex by the check are left out.
     *
     * @return list<array{title: string, links: list<array<string, string>>}>
     */
    private function recordSections(Site $site, int $languageId, bool $markdown): array
    {
        $sections = [];
        try {
            $repo = GeneralUtility::makeInstance(RecordResultRepository::class);
            foreach ($this->recordEntries($site, $languageId) as $label => $entries) {
                $stored = $repo->forIds(array_map(static fn (array $e): string => (string) $e['id'], $entries));
                $links = [];
                foreach ($entries as $e) {
                    $res = $stored[$e['id']] ?? null;
                    if ($res !== null && ((int) $res['noindex'] === 1 || $res['status'] === 'error')) {
                        continue;
                    }
                    // Records: the title field is current; sitemap URLs: the title read by the last check beats the URL.
                    $checked = (string) ($res['title'] ?? '');
                    $title = $e['table'] !== '' ? ((string) $e['title'] !== '' ? (string) $e['title'] : $checked) : ($checked !== '' ? $checked : (string) $e['title']);
                    $link = ['title' => $title !== '' ? $title : (string) $e['url'], 'url' => $markdown ? self::markdownUrl((string) $e['url']) : (string) $e['url']];
                    $description = (string) $e['description'] !== '' ? (string) $e['description'] : (string) ($res['description'] ?? '');
                    if ($description !== '') {
                        $link['description'] = $description;
                    }
                    $links[] = $link;
                }
                if ($links !== []) {
                    $sections[] = ['title' => (string) $label, 'links' => $links];
                }
            }
        } catch (\Throwable) {
            // A broken source (missing table, unreachable sitemap, table not created yet) must not break llms.txt.
        }

        return $sections;
    }

    /**
     * Entries of one language grouped by source label (order of the sources, each URL once).
     *
     * @return array<string, list<array<string, mixed>>>
     */
    private function recordEntries(Site $site, int $languageId): array
    {
        $out = [];
        foreach (GeneralUtility::makeInstance(RecordPages::class)->allEntries($site) as $e) {
            if ((int) $e['language'] === $languageId && \count($out[$e['label']] ?? []) < self::RECORDS_MAX) {
                $out[(string) $e['label']][] = $e;
            }
        }

        return $out;
    }

    /**
     * Documents of checked detail pages for llms-full.txt (Markdown of the content area from the last check).
     *
     * @return list<array{title: string, url: string, markdown: string, updated: string}>
     */
    private function recordDocs(Site $site, int $languageId): array
    {
        $docs = [];
        try {
            $repo = GeneralUtility::makeInstance(RecordResultRepository::class);
            foreach ($this->recordEntries($site, $languageId) as $entries) {
                $stored = $repo->forIds(array_map(static fn (array $e): string => (string) $e['id'], $entries), true);
                foreach ($entries as $e) {
                    $res = $stored[$e['id']] ?? null;
                    if ($res === null || (int) $res['noindex'] === 1 || $res['status'] === 'error' || trim((string) $res['markdown']) === '') {
                        continue;
                    }
                    $modified = (int) $e['modified'] > 0 ? (int) $e['modified'] : 0;
                    $docs[] = ['title' => (string) $res['title'] !== '' ? (string) $res['title'] : (string) $e['title'], 'url' => (string) $e['url'], 'markdown' => (string) $res['markdown'], 'updated' => $modified > 0 ? date('Y-m-d', $modified) : ''];
                }
            }
        } catch (\Throwable) {
        }

        return $docs;
    }

    public static function url(Site $site, SiteLanguage $language, int $defaultUid, bool $markdown): string
    {
        try {
            $url = (string) $site->getRouter()->generateUri($defaultUid, ['_language' => $language]);
        } catch (\Throwable) {
            return '';
        }

        return $markdown ? self::markdownUrl($url) : $url;
    }

    /** …/page → …/page.md, …/ (start page or trailing slash) → …/index.md */
    public static function markdownUrl(string $url): string
    {
        $parts = parse_url($url);
        $path = (string) ($parts['path'] ?? '/');
        $path = str_ends_with($path, '/') ? $path . 'index.md' : preg_replace('/\.html?$/', '', $path) . '.md';
        $origin = isset($parts['host']) ? ($parts['scheme'] ?? 'https') . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '') : '';

        return $origin . $path;
    }

    public static function siteName(Site $site, SiteLanguage $language): string
    {
        $name = method_exists($language, 'getWebsiteTitle') ? trim((string) $language->getWebsiteTitle()) : '';
        $name = $name !== '' ? $name : trim((string) ($site->getConfiguration()['websiteTitle'] ?? ''));

        return $name !== '' ? $name : (string) $language->getBase()->getHost();
    }

    /** scheme://host[:port] of the language base ('' when the base has no host). */
    public static function origin(SiteLanguage $language): string
    {
        $base = $language->getBase();
        if ($base->getHost() === '') {
            return '';
        }

        return ($base->getScheme() !== '' ? $base->getScheme() : 'https') . '://' . $base->getHost() . ($base->getPort() !== null ? ':' . $base->getPort() : '');
    }
}

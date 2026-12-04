<?php

declare(strict_types=1);

namespace Mignuti\Geo\Analysis;

use Mignuti\Geo\Core\CoreLoader;
use Mignuti\Geo\Domain\Crawlers;
use Mignuti\Geo\Domain\Llms;
use Mignuti\Geo\Domain\Settings;
use Mignuti\Geo\EventListener\SchemaInjector;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * GEO check of one page record (default language or translation): fetches the rendered content, works out crawler
 * access, structured data and dates, runs the core analyzer (Mignuti_Geo_Analyzer) and – on request – stores it.
 */
final class PageAnalysis
{
    /** Part of the page state: a new version of the checks re-checks all pages. */
    public const RULES_VERSION = '1.0.0';

    /** @return array<string, mixed> */
    public function run(int $uid, bool $persist = false, bool $useCache = true): array
    {
        $record = BackendUtility::getRecord('pages', $uid);
        if (!\is_array($record)) {
            return ['error' => 'not_found'];
        }
        $languageId = (int) ($record['sys_language_uid'] ?? 0);
        $defaultUid = $languageId > 0 ? (int) ($record['l10n_parent'] ?? 0) : $uid;
        try {
            $site = GeneralUtility::makeInstance(SiteFinder::class)->getSiteByPageId($defaultUid);
            $language = $site->getLanguageById($languageId);
        } catch (\Throwable) {
            return ['error' => 'no_site', 'uid' => $uid];
        }
        $settings = Settings::forSite($site);
        $default = $languageId > 0 ? (BackendUtility::getRecord('pages', $defaultUid) ?? []) : $record;
        $out = ['uid' => $uid, 'defaultUid' => $defaultUid, 'language' => $languageId, 'site' => $site->getIdentifier()];
        if (!\in_array((int) ($default['doktype'] ?? $record['doktype']), $settings->doktypes(), true)) {
            return $out + ['skip' => true, 'reason' => 'doktype'];
        }
        $url = Llms::url($site, $language, $defaultUid, false);
        $out['url'] = $url;
        $state = $this->state($record, $defaultUid, $languageId, $settings);
        $content = GeneralUtility::makeInstance(ContentFetcher::class)->fetch($site, $defaultUid, $languageId, $url, $state, $settings, $useCache);

        CoreLoader::load();
        $access = Crawlers::searchAccess($site, $settings);
        $isArticle = (int) ($default['tx_mignutigeo_article'] ?? 0) === 1;
        if ($content['source'] === 'frontend') {
            $types = \Mignuti_Geo_Schema::detect_types($content['html']);
        } else {
            // Records only: the types Mignuti GEO would add when the page is rendered.
            $types = [];
            if ($settings->bool('schemaEnabled')) {
                $page = $record + ['_mgeoDefault' => $defaultUid, 'tx_mignutigeo_article' => $isArticle ? 1 : 0];
                $rootLine = BackendUtility::BEgetRootLine($defaultUid, '', true);
                $nodes = SchemaInjector::nodes($site, $language, $settings, $page, array_values($rootLine), '<main>' . $content['scope'] . '</main>', []);
                foreach ($nodes as $node) {
                    $types[] = (string) ($node['@type'] ?? '');
                }
            }
        }
        $noindex = (int) ($record['no_index'] ?? 0) === 1 || (int) ($default['no_index'] ?? 0) === 1 || $content['noindex'];
        $modified = (int) ($record['lastUpdated'] ?? 0) ?: max((int) ($record['SYS_LASTCHANGED'] ?? 0), (int) ($record['tstamp'] ?? 0));
        $result = \Mignuti_Geo_Analyzer::analyze([
            'html' => $content['scope'],
            'site_host' => strtolower((string) preg_replace('/^www\./', '', (string) parse_url($url, \PHP_URL_HOST))),
            'is_article' => $isArticle,
            'noindex' => $noindex,
            'search_blocked' => \count($access['blocked']),
            'search_total' => $access['total'],
            'modified' => $modified,
            'now' => time(),
            'author' => (string) ($record['author'] ?? ''),
            'schema_types' => array_values(array_filter($types)),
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
        if ($persist) {
            GeneralUtility::makeInstance(ResultRepository::class)->save($uid, $defaultUid, $languageId, $result, $content['source'], $state);
        }

        return $out + [
            'skip' => false,
            'result' => $result,
            'source' => $content['source'],
            'scopeFound' => $content['found'],
            'fetchError' => $content['fetchError'],
            'state' => $state,
            'settings' => $settings->all(),
        ];
    }

    /** @param array<string, mixed>|null $stored */
    public function isStale(int $uid, ?array $stored): bool
    {
        if ($stored === null) {
            return true;
        }
        $record = BackendUtility::getRecord('pages', $uid);
        if (!\is_array($record)) {
            return false;
        }
        $languageId = (int) ($record['sys_language_uid'] ?? 0);
        $defaultUid = $languageId > 0 ? (int) ($record['l10n_parent'] ?? 0) : $uid;
        try {
            $settings = Settings::forSite(GeneralUtility::makeInstance(SiteFinder::class)->getSiteByPageId($defaultUid));
        } catch (\Throwable) {
            return false;
        }

        return self::staleByState($stored, $this->state($record, $defaultUid, $languageId, $settings));
    }

    /** @param array<string, mixed>|null $stored */
    public static function staleByState(?array $stored, string $state): bool
    {
        // Results also age by themselves: "up to date" depends on today's date.
        return $stored === null || ($stored['state'] ?? '') !== $state || (int) ($stored['analyzed'] ?? 0) < time() - 14 * 86400;
    }

    /**
     * States of many page records with one query (module list).
     *
     * @param list<array<string, mixed>> $records
     * @return array<int, string>
     */
    public function states(array $records, Settings $settings): array
    {
        $agg = $this->contentAggregates(array_map(static fn (array $r): int => (int) $r['sys_language_uid'] > 0 ? (int) $r['l10n_parent'] : (int) $r['uid'], $records));
        $out = [];
        foreach ($records as $r) {
            $default = (int) $r['sys_language_uid'] > 0 ? (int) $r['l10n_parent'] : (int) $r['uid'];
            $out[(int) $r['uid']] = self::stateOf($r, $agg[$default][(int) $r['sys_language_uid']] ?? '', $settings);
        }

        return $out;
    }

    /** @param array<string, mixed> $record */
    private function state(array $record, int $defaultUid, int $languageId, Settings $settings): string
    {
        return self::stateOf($record, $this->contentAggregates([$defaultUid])[$defaultUid][$languageId] ?? '', $settings);
    }

    /** @param array<string, mixed> $record */
    private static function stateOf(array $record, string $content, Settings $settings): string
    {
        $page = implode('|', [(int) ($record['tstamp'] ?? 0), (int) ($record['SYS_LASTCHANGED'] ?? 0), (int) ($record['hidden'] ?? 0), (int) ($record['no_index'] ?? 0), (int) ($record['tx_mignutigeo_article'] ?? 0)]);

        return sha1(self::RULES_VERSION . '|' . $page . '|' . $content . '|' . sha1(serialize($settings->all())));
    }

    /**
     * Last change and number of content elements per page and language (incl. "all languages").
     *
     * @param list<int> $pids
     * @return array<int, array<int, string>>
     */
    private function contentAggregates(array $pids): array
    {
        $rows = [];
        foreach (array_chunk(array_values(array_unique($pids)), 500) as $chunk) {
            $qb = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable('tt_content');
            $qb->getRestrictions()->removeAll();
            $qb->select('pid', 'sys_language_uid')->addSelectLiteral('MAX(tstamp) AS t', 'COUNT(uid) AS n', 'SUM(hidden) AS h', 'SUM(deleted) AS d')->from('tt_content')
                ->where($qb->expr()->in('pid', $qb->createNamedParameter($chunk, Connection::PARAM_INT_ARRAY)))
                ->groupBy('pid', 'sys_language_uid');
            if ($GLOBALS['TCA']['tt_content']['ctrl']['versioningWS'] ?? false) {
                $qb->andWhere($qb->expr()->eq('t3ver_wsid', 0));
            }
            foreach ($qb->executeQuery()->fetchAllAssociative() as $r) {
                $rows[(int) $r['pid']][(int) $r['sys_language_uid']] = $r['t'] . ':' . $r['n'] . ':' . $r['h'] . ':' . $r['d'];
            }
        }
        $out = [];
        foreach ($rows as $pid => $langs) {
            $all = $langs[-1] ?? '';
            foreach ($langs as $lang => $v) {
                if ($lang >= 0) {
                    $out[$pid][$lang] = $v . '/' . $all;
                }
            }
            $out[$pid][0] ??= '/' . $all;
        }

        return $out;
    }

    /** Is a site reachable for the check? Used by the module. */
    public static function siteOf(int $pageId): ?Site
    {
        try {
            return GeneralUtility::makeInstance(SiteFinder::class)->getSiteByPageId($pageId);
        } catch (\Throwable) {
            return null;
        }
    }
}

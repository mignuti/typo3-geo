<?php

declare(strict_types=1);

namespace Mignuti\Geo\Controller;

use Mignuti\Geo\Analysis\Messages;
use Mignuti\Geo\Analysis\PageAnalysis;
use Mignuti\Geo\Analysis\RecordAnalysis;
use Mignuti\Geo\Analysis\RecordResultRepository;
use Mignuti\Geo\Analysis\ResultRepository;
use Mignuti\Geo\Core\CoreLoader;
use Mignuti\Geo\Domain\Crawlers;
use Mignuti\Geo\Domain\Llms;
use Mignuti\Geo\Domain\RecordPages;
use Mignuti\Geo\Domain\Settings;
use Mignuti\Geo\Domain\StatsRepository;
use Mignuti\Geo\Feature;
use Mignuti\Geo\License\LicensePanel;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryHelper;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\FormProtection\AbstractFormProtection;
use TYPO3\CMS\Core\Http\HtmlResponse;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Http\Stream;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Type\Bitmask\Permission;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Web → KI-Sichtbarkeit: overview of the site (AI crawler access, llms.txt, Markdown, structured data, AI visits in
 * the last 30 days), all pages below the selected page with the GEO traffic light (check in steps, CSV export) and
 * the crawler list with the robots.txt rules. Only pages the user may see are listed.
 */
final class ModuleController
{
    public const ROUTE = 'web_mignutigeo';
    private const MAX_PAGES = 3000;
    private const STEP_SECONDS = 20.0;
    private const STATUSES = ['bad', 'ok', 'good', 'none', 'skip'];
    private const TABS = ['overview', 'pages', 'crawlers'];
    private const DAYS = 30;

    public function handleRequest(ServerRequestInterface $request): ResponseInterface
    {
        $params = array_merge($request->getQueryParams(), \is_array($request->getParsedBody()) ? $request->getParsedBody() : []);
        $id = (int) ($params['id'] ?? 0);
        $tab = \in_array((string) ($params['tab'] ?? ''), self::TABS, true) ? (string) $params['tab'] : 'overview';
        $m = new Messages();
        $protection = AjaxController::formProtection($request);
        $moduleUrl = (string) GeneralUtility::makeInstance(UriBuilder::class)->buildUriFromRoute(self::ROUTE);
        $site = $id > 0 && $this->mayAccess($id) ? PageAnalysis::siteOf($id) : null;
        $settings = Settings::forSite($site);
        $filter = [
            'status' => \in_array((string) ($params['status'] ?? ''), self::STATUSES, true) ? (string) $params['status'] : '',
            'q' => mb_substr(trim((string) ($params['q'] ?? '')), 0, 100),
        ];

        $action = (string) ($params['action'] ?? '');
        // WORD-167: licence key form (own token, system maintainers only).
        if ($action === LicensePanel::ACTION && $request->getMethod() === 'POST') {
            $code = (string) LicensePanel::handle($params, $protection);
            if (method_exists($protection, 'persistSessionToken')) {
                $protection->persistSessionToken();
            }

            return new RedirectResponse($this->url($moduleUrl, ['id' => $id, 'tab' => $tab, 'lic' => $code]) . '#mig-license', 303);
        }
        if ($action !== '' && $request->getMethod() === 'POST' && $site !== null) {
            if (!Feature::trafficLightEnabled()) {
                return new RedirectResponse($this->url($moduleUrl, ['id' => $id, 'tab' => 'pages']), 303);
            }
            if (!$protection->validateToken((string) ($params['formToken'] ?? ''), 'mignuti_geo', $action === 'export' ? 'export' : 'analyze')) {
                return new HtmlResponse('Invalid form token', 403);
            }
            $pages = $this->pages($id);
            $records = $this->records($site, $pages);
            if ($action === 'export') {
                return $this->csv(self::filter(array_merge($this->rows($pages, $m, $settings, $site), $this->recordRows($records, $m, $settings, $site)), $filter), $m);
            }
            if (method_exists($protection, 'persistSessionToken')) {
                $protection->persistSessionToken();
            }
            $since = (int) ($params['since'] ?? 0) ?: time();
            [$done, $left] = $this->analyzeStep($pages, $settings, $action === 'all' ? $since : 0, $site, $records);
            $done += (int) ($params['doneBefore'] ?? 0);

            return new RedirectResponse($this->url($moduleUrl, ['id' => $id, 'tab' => 'pages'] + array_filter($filter) + ['done' => $done, 'left' => $left, 'mode' => $action === 'all' ? 'all' : 'stale', 'since' => $since]), 303);
        }

        $vars = [
            'id' => $id,
            'tab' => $tab,
            'hasSite' => $site !== null,
            'moduleUrl' => $moduleUrl,
            'moduleParams' => self::queryParams($moduleUrl),
            'tabs' => array_map(fn (string $t): array => ['id' => $t, 'label' => $m->label('tab.' . $t), 'url' => $this->url($moduleUrl, ['id' => $id, 'tab' => $t]), 'current' => $t === $tab], self::TABS),
            'l' => $this->labels($m),
            // WORD-167: licence card; Pro parts show a short note instead of their content.
            'lic' => LicensePanel::vars($protection, (string) ($params['lic'] ?? '')),
            'proLocked' => LicensePanel::t('proLocked'),
            'proLight' => Feature::trafficLightEnabled(),
            'proStats' => Feature::statsEnabled(),
        ];
        if ($site !== null) {
            $vars += match ($tab) {
                'pages' => Feature::trafficLightEnabled() ? $this->pagesVars($id, $params, $filter, $m, $settings, $site, $protection) : [],
                'crawlers' => $this->crawlerVars($site, $settings, $m),
                default => $this->overviewVars($site, $settings, $m),
            };
        }
        if (method_exists($protection, 'persistSessionToken')) {
            $protection->persistSessionToken();
        }

        return $this->render($request, $vars, $m);
    }

    /** @return array<string, mixed> */
    private function overviewVars(Site $site, Settings $settings, Messages $m): array
    {
        CoreLoader::load();
        $access = Crawlers::searchAccess($site, $settings);
        $bots = \Mignuti_Geo_Bots::all();
        $stats = GeneralUtility::makeInstance(StatsRepository::class);
        $botRows = [];
        $botTotal = 0;
        try {
            if (!Feature::statsEnabled()) {
                throw new \RuntimeException('Pro');
            }
            $byBot = $stats->byName($site->getIdentifier(), 'bot', self::DAYS);
            $byRef = $stats->byName($site->getIdentifier(), 'ref', self::DAYS);
            $topBot = $stats->topPaths($site->getIdentifier(), 'bot', self::DAYS, 10);
            $topRef = $stats->topPaths($site->getIdentifier(), 'ref', self::DAYS, 10);
        } catch (\Throwable) {
            $byBot = $byRef = $topBot = $topRef = [];
        }
        $max = max(1, ...array_map(static fn (array $r): int => $r['hits'], $byBot ?: [['hits' => 1]]));
        foreach ($byBot as $r) {
            $bot = $bots[$r['name']] ?? null;
            $botTotal += $r['hits'];
            $botRows[] = $r + [
                'vendor' => $bot['vendor'] ?? '',
                'purpose' => $m->label('purpose.' . ($bot['purpose'] ?? 'search')),
                'max' => $max,
                'lastDate' => self::day($r['last']),
            ];
        }
        $refTotal = array_sum(array_map(static fn (array $r): int => $r['hits'], $byRef));
        $languages = [];
        foreach ($site->getLanguages() as $lang) {
            $base = rtrim((string) $lang->getBase(), '/');
            $languages[] = ['title' => $lang->getTitle(), 'llms' => $base . '/llms.txt', 'full' => $base . '/llms-full.txt', 'home' => Llms::markdownUrl($base . '/')];
        }
        $public = Environment::getPublicPath();
        $robotsFile = Crawlers::physicalState($settings);
        $searchStatus = $access['blocked'] === [] ? 'good' : ($access['all'] ? 'bad' : 'ok');

        return [
            'siteName' => Llms::siteName($site, $site->getDefaultLanguage()),
            'siteIdentifier' => $site->getIdentifier(),
            'search' => [
                'status' => $searchStatus,
                'icon' => self::icon($searchStatus),
                'text' => $access['blocked'] === [] ? $m->label('overview.search.good') : $m->label('overview.search.blocked', \count($access['blocked']), $access['total'], implode(', ', $access['blocked'])),
            ],
            'blockedCount' => \count(array_filter(Crawlers::decisions($settings))),
            'robotsRoute' => Crawlers::hasRobotsRoute($site),
            'robotsFile' => $robotsFile['state'] === 'missing',
            'robotsFileCovered' => $robotsFile['state'] === 'covered',
            'robotsFileMissing' => implode(', ', $robotsFile['missing']),
            'llmsFile' => is_file($public . '/llms.txt'),
            'llmsEnabled' => $settings->bool('llmsEnabled'),
            'llmsFullEnabled' => $settings->bool('llmsFullEnabled'),
            'markdownEnabled' => $settings->bool('markdownEnabled'),
            'schemaEnabled' => $settings->bool('schemaEnabled'),
            'statsEnabled' => $settings->bool('statsEnabled'),
            'languages' => $languages,
            'bots' => $botRows,
            'botTotal' => $botTotal,
            'refs' => $byRef,
            'refTotal' => $refTotal,
            'topBot' => $topBot,
            'topRef' => $topRef,
            'days' => self::DAYS,
            'retention' => max(30, $settings->int('statsRetentionDays')),
        ];
    }

    /** @return array<string, mixed> */
    private function crawlerVars(Site $site, Settings $settings, Messages $m): array
    {
        CoreLoader::load();
        $decisions = Crawlers::decisions($settings);
        $policy = $settings->purposePolicy();
        $overrides = $settings->overrides();
        $parsed = \Mignuti_Geo_Robots::parse_blocked(Crawlers::siteRobots($site));
        $rows = [];
        foreach (\Mignuti_Geo_Bots::all() as $token => $bot) {
            $blocked = !empty($decisions[$token]);
            $bySite = $parsed['all_blocked'] || \in_array($token, $parsed['blocked'], true);
            $source = 'purpose';
            foreach ($overrides as $t => $rule) {
                if (strcasecmp($t, $token) === 0) {
                    $source = 'override';
                }
            }
            $rows[] = [
                'token' => $token,
                'vendor' => $bot['vendor'],
                'product' => $bot['product'],
                'purpose' => $m->label('purpose.' . $bot['purpose']),
                'robots' => $bot['robots'],
                'blocked' => $blocked || $bySite,
                'state' => $m->label($blocked || $bySite ? 'crawler.blocked' : 'crawler.allowed'),
                'source' => $bySite && !$blocked ? $m->label('crawler.source.site') : $m->label('crawler.source.' . $source),
            ];
        }
        $language = $site->getDefaultLanguage();
        $llms = $settings->bool('llmsEnabled') ? Llms::origin($language) . rtrim($language->getBase()->getPath(), '/') . '/llms.txt' : '';
        $block = Crawlers::block($settings, $llms);
        $purposes = [];
        foreach (['training', 'search', 'user'] as $p) {
            $purposes[] = ['id' => $p, 'label' => $m->label('purpose.' . $p), 'help' => $m->label('purpose.' . $p . '.help'), 'rule' => $m->label('rule.' . $policy[$p]), 'blocked' => $policy[$p] === 'block'];
        }

        return [
            'crawlers' => $rows,
            'purposes' => $purposes,
            'robotsBlock' => $block !== '' ? $block : $m->label('crawlers.nothing'),
            'listVersion' => \Mignuti_Geo_Bots::LIST_VERSION,
            'siteIdentifier' => $site->getIdentifier(),
            'robotsRoute' => Crawlers::hasRobotsRoute($site),
            'robotsFile' => Crawlers::physicalState($settings)['state'] === 'missing',
            'robotsFileCovered' => Crawlers::physicalState($settings)['state'] === 'covered',
        ];
    }

    /**
     * @param array<string, mixed> $params
     * @param array{status: string, q: string} $filter
     * @return array<string, mixed>
     */
    private function pagesVars(int $id, array $params, array $filter, Messages $m, Settings $settings, Site $site, AbstractFormProtection $protection): array
    {
        $pages = $this->pages($id);
        $pageRows = $this->rows($pages, $m, $settings, $site);
        $recordAll = $this->recordRows($this->records($site, $pages), $m, $settings, $site);
        $all = array_merge($pageRows, $recordAll);
        $rows = self::filter($pageRows, $filter);
        $recordGroups = [];
        foreach (self::filter($recordAll, $filter) as $r) {
            $recordGroups[$r['sourceKey']] ??= ['label' => $r['sourceLabel'], 'rows' => [], 'count' => 0];
            $recordGroups[$r['sourceKey']]['rows'][] = $r;
            $recordGroups[$r['sourceKey']]['count']++;
        }
        $counts = array_fill_keys(self::STATUSES, 0);
        $pending = 0;
        foreach ($all as $r) {
            $counts[$r['status']]++;
            $pending += $r['status'] === 'none' || $r['stale'] ? 1 : 0;
        }
        $cards = [];
        foreach (self::STATUSES as $s) {
            $cards[] = ['status' => $s, 'label' => $m->status($s), 'count' => $counts[$s], 'icon' => self::icon($s)];
        }
        $statusOptions = [];
        foreach (self::STATUSES as $s) {
            $statusOptions[] = ['value' => $s, 'label' => $m->status($s), 'selected' => $filter['status'] === $s];
        }

        return [
            'rows' => $rows,
            'recordGroups' => array_values($recordGroups),
            'recordTotal' => \count($recordAll),
            'cards' => $cards,
            'filter' => $filter,
            'statusOptions' => $statusOptions,
            'total' => \count($pages),
            'truncated' => \count($pages) >= self::MAX_PAGES,
            'tokenAnalyze' => $protection->generateToken('mignuti_geo', 'analyze'),
            'tokenExport' => $protection->generateToken('mignuti_geo', 'export'),
            'hasDone' => isset($params['done']),
            'done' => (int) ($params['done'] ?? 0),
            'left' => (int) ($params['left'] ?? 0),
            'lastMode' => (string) ($params['mode'] ?? 'stale') === 'all' ? 'all' : 'stale',
            'since' => (int) ($params['since'] ?? 0),
            'pending' => $pending,
        ];
    }

    private function mayAccess(int $id): bool
    {
        $user = $GLOBALS['BE_USER'] ?? null;

        return $user instanceof BackendUserAuthentication && BackendUtility::readPageAccess($id, $user->getPagePermsClause(Permission::PAGE_SHOW)) !== false;
    }

    /** @return list<array<string, mixed>> page records (default language + translations) below $id the user may see */
    private function pages(int $id): array
    {
        $user = $GLOBALS['BE_USER'];
        if (!$user instanceof BackendUserAuthentication || !$this->mayAccess($id)) {
            return [];
        }
        $perms = $user->getPagePermsClause(Permission::PAGE_SHOW);
        $pool = GeneralUtility::makeInstance(ConnectionPool::class);
        $fields = ['uid', 'pid', 'title', 'slug', 'doktype', 'hidden', 'sys_language_uid', 'l10n_parent', 'tstamp', 'SYS_LASTCHANGED', 'tx_mignutigeo_article', 'tx_mignutigeo_exclude'];
        if (isset($GLOBALS['TCA']['pages']['columns']['no_index'])) {
            $fields[] = 'no_index';
        }
        $ws = $GLOBALS['TCA']['pages']['ctrl']['versioningWS'] ?? false;
        $out = [];
        $queue = [$id];
        $first = true;
        while ($queue !== [] && \count($out) < self::MAX_PAGES) {
            $qb = $pool->getQueryBuilderForTable('pages');
            $qb->getRestrictions()->removeAll()->add(GeneralUtility::makeInstance(DeletedRestriction::class));
            $qb->select(...$fields)->from('pages')->where(
                $qb->expr()->in($first ? 'uid' : 'pid', $qb->createNamedParameter(\array_slice($queue, 0, 500), Connection::PARAM_INT_ARRAY)),
                $qb->expr()->eq('sys_language_uid', 0),
                QueryHelper::stripLogicalOperatorPrefix($perms)
            )->orderBy('pid')->addOrderBy('sorting');
            if ($ws) {
                $qb->andWhere($qb->expr()->eq('t3ver_wsid', 0));
            }
            $queue = \array_slice($queue, 500);
            $first = false;
            foreach ($qb->executeQuery()->fetchAllAssociative() as $row) {
                $out[(int) $row['uid']] = $row;
                $queue[] = (int) $row['uid'];
            }
        }
        $translations = [];
        foreach (array_chunk(array_keys($out), 500) as $chunk) {
            $qb = $pool->getQueryBuilderForTable('pages');
            $qb->getRestrictions()->removeAll()->add(GeneralUtility::makeInstance(DeletedRestriction::class));
            $qb->select(...$fields)->from('pages')->where(
                $qb->expr()->in('l10n_parent', $qb->createNamedParameter($chunk, Connection::PARAM_INT_ARRAY)),
                $qb->expr()->gt('sys_language_uid', 0)
            );
            if ($ws) {
                $qb->andWhere($qb->expr()->eq('t3ver_wsid', 0));
            }
            foreach ($qb->executeQuery()->fetchAllAssociative() as $t) {
                if ($user->checkLanguageAccess((int) $t['sys_language_uid'])) {
                    $translations[(int) $t['l10n_parent']][] = $t;
                }
            }
        }
        $list = [];
        foreach ($out as $uid => $row) {
            $list[] = $row;
            foreach ($translations[$uid] ?? [] as $t) {
                $list[] = $t + ['doktype' => $row['doktype']];
            }
        }

        return \array_slice($list, 0, self::MAX_PAGES);
    }

    /**
     * @param list<array<string, mixed>> $pages
     * @return list<array<string, mixed>>
     */
    private function rows(array $pages, Messages $m, Settings $settings, Site $site): array
    {
        $results = GeneralUtility::makeInstance(ResultRepository::class)->forPages(array_map(static fn (array $p): int => (int) $p['uid'], $pages));
        $states = GeneralUtility::makeInstance(PageAnalysis::class)->states($pages, $settings);
        try {
            $visits = GeneralUtility::makeInstance(StatsRepository::class)->perPath($site->getIdentifier(), self::DAYS);
        } catch (\Throwable) {
            $visits = [];
        }
        $langTitles = [];
        foreach ($site->getLanguages() as $l) {
            $langTitles[$l->getLanguageId()] = $l->getTitle();
        }
        $uriBuilder = GeneralUtility::makeInstance(UriBuilder::class);
        $rows = [];
        foreach ($pages as $p) {
            $uid = (int) $p['uid'];
            $lang = (int) $p['sys_language_uid'];
            $res = $results[$uid] ?? null;
            $status = !\in_array((int) $p['doktype'], $settings->doktypes(), true) ? 'skip' : ($res === null ? 'none' : (string) $res['status']);
            $stale = $res !== null && $status !== 'skip' && PageAnalysis::staleByState($res, $states[$uid] ?? '');
            $issues = [];
            if ($res !== null && $status !== 'skip') {
                foreach ($m->checks($res['checks']) as $c) {
                    if ($c['status'] === 'bad' || $c['status'] === 'ok') {
                        $issues[] = ['status' => $c['status'], 'icon' => self::icon($c['status']), 'statusLabel' => $m->label('icon.' . $c['status']), 'text' => $c['title'] . ': ' . $c['text']];
                    }
                }
            }
            $path = $p['slug'] !== '' ? StatsRepository::normalizePath((string) $p['slug']) : '';
            $botVisits = 0;
            if ($path !== '' && $lang === 0) {
                $botVisits = array_sum($visits[$path] ?? []) + array_sum($visits[rtrim($path, '/') . '/'] ?? []);
            }
            $rows[] = [
                'uid' => $uid,
                'title' => (string) $p['title'],
                'slug' => (string) $p['slug'],
                'hidden' => (int) $p['hidden'] === 1,
                'noIndex' => (int) ($p['no_index'] ?? 0) === 1,
                'excluded' => (int) $p['tx_mignutigeo_exclude'] === 1,
                'article' => (int) $p['tx_mignutigeo_article'] === 1,
                'language' => $lang,
                'languageTitle' => $langTitles[$lang] ?? (string) $lang,
                'status' => $status,
                'statusLabel' => $m->status($status),
                'icon' => self::icon($status),
                'score' => $res !== null && $status !== 'skip' ? (int) $res['score'] : null,
                'words' => $res !== null ? (int) ($res['words'] ?? 0) : null,
                'issues' => \array_slice($issues, 0, 3),
                'moreIssues' => max(0, \count($issues) - 3),
                'allIssues' => $issues,
                'visits' => $botVisits,
                'analyzed' => $res !== null ? BackendUtility::datetime((int) $res['analyzed']) : '',
                'stale' => $stale,
                'editUrl' => (string) $uriBuilder->buildUriFromRoute('record_edit', ['edit' => ['pages' => [$uid => 'edit']], 'returnUrl' => (string) $uriBuilder->buildUriFromRoute(self::ROUTE, ['id' => $lang > 0 ? (int) $p['l10n_parent'] : $uid, 'tab' => 'pages'])]),
            ];
        }

        return $rows;
    }

    /**
     * Detail pages of records whose plugin page is in the list (all of them at the site root).
     *
     * @param list<array<string, mixed>> $pages
     * @return list<array<string, mixed>>
     */
    private function records(Site $site, array $pages): array
    {
        if ($pages === []) {
            return [];
        }

        return GeneralUtility::makeInstance(RecordPages::class)->allEntries($site, array_map(static fn (array $p): int => (int) $p['uid'], $pages));
    }

    /**
     * @param list<array<string, mixed>> $entries
     * @return list<array<string, mixed>>
     */
    private function recordRows(array $entries, Messages $m, Settings $settings, Site $site): array
    {
        if ($entries === []) {
            return [];
        }
        $results = GeneralUtility::makeInstance(RecordResultRepository::class)->forIds(array_map(static fn (array $e): string => (string) $e['id'], $entries));
        try {
            $visits = GeneralUtility::makeInstance(StatsRepository::class)->perPath($site->getIdentifier(), self::DAYS);
        } catch (\Throwable) {
            $visits = [];
        }
        $langTitles = [];
        foreach ($site->getLanguages() as $l) {
            $langTitles[$l->getLanguageId()] = $l->getTitle();
        }
        $user = $GLOBALS['BE_USER'] ?? null;
        $uriBuilder = GeneralUtility::makeInstance(UriBuilder::class);
        $rows = [];
        foreach ($entries as $e) {
            $res = $results[$e['id']] ?? null;
            $status = $res === null ? 'none' : (string) $res['status'];
            $issues = [];
            if ($res !== null && $status === 'error') {
                $issues[] = ['status' => 'bad', 'icon' => self::icon('bad'), 'statusLabel' => $m->label('icon.bad'), 'text' => $m->label('status.error') . ((string) $res['fetch_error'] !== '' ? ' (' . $res['fetch_error'] . ')' : '')];
            } elseif ($res !== null) {
                foreach ($m->checks($res['checks']) as $c) {
                    if ($c['status'] === 'bad' || $c['status'] === 'ok') {
                        $issues[] = ['status' => $c['status'], 'icon' => self::icon($c['status']), 'statusLabel' => $m->label('icon.' . $c['status']), 'text' => $c['title'] . ': ' . $c['text']];
                    }
                }
            }
            $path = StatsRepository::normalizePath((string) parse_url((string) $e['url'], \PHP_URL_PATH));
            $editUrl = '';
            if ($e['table'] !== '' && $e['uid'] > 0 && $user instanceof BackendUserAuthentication && $user->check('tables_modify', $e['table'])) {
                $editUrl = (string) $uriBuilder->buildUriFromRoute('record_edit', ['edit' => [$e['table'] => [$e['uid'] => 'edit']], 'returnUrl' => (string) $uriBuilder->buildUriFromRoute(self::ROUTE, ['id' => $e['detailPage'] ?: $site->getRootPageId(), 'tab' => 'pages'])]);
            }
            $shown = $status === 'error' ? 'bad' : $status;
            $rows[] = [
                'record' => true,
                'sourceKey' => $e['source'],
                'sourceLabel' => $e['label'],
                'uid' => $e['table'] !== '' && $e['uid'] > 0 ? $e['table'] . ':' . $e['uid'] : $e['source'],
                'title' => $res !== null && (string) $res['title'] !== '' ? (string) $res['title'] : (string) $e['title'],
                'slug' => $e['path'],
                'url' => $e['url'],
                'hidden' => false,
                'noIndex' => $res !== null && (int) $res['noindex'] === 1,
                'excluded' => false,
                'article' => false,
                'language' => (int) $e['language'],
                'languageTitle' => $langTitles[(int) $e['language']] ?? (string) $e['language'],
                'status' => $shown,
                'statusLabel' => $m->status($status),
                'icon' => self::icon($shown),
                'score' => $res !== null && $status !== 'error' ? (int) $res['score'] : null,
                'words' => $res !== null && $status !== 'error' ? (int) $res['words'] : null,
                'issues' => \array_slice($issues, 0, 3),
                'moreIssues' => max(0, \count($issues) - 3),
                'allIssues' => $issues,
                'visits' => array_sum($visits[$path] ?? []) + array_sum($visits[rtrim($path, '/') . '/'] ?? []),
                'analyzed' => $res !== null ? BackendUtility::datetime((int) $res['analyzed']) : '',
                'stale' => $res !== null && RecordAnalysis::isStale($res, $e, $settings),
                'editUrl' => $editUrl,
            ];
        }

        return $rows;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param array{status: string, q: string} $filter
     * @return list<array<string, mixed>>
     */
    private static function filter(array $rows, array $filter): array
    {
        return array_values(array_filter($rows, static function (array $r) use ($filter): bool {
            if ($filter['status'] !== '' && $filter['status'] !== $r['status'] && !($filter['status'] === 'none' && $r['stale'])) {
                return false;
            }

            return $filter['q'] === '' || mb_stripos($r['title'] . ' ' . $r['slug'] . ' ' . $r['uid'], $filter['q']) !== false;
        }));
    }

    /**
     * @param list<array<string, mixed>> $pages
     * @return array{0: int, 1: int}
     */
    private function analyzeStep(array $pages, Settings $settings, int $allSince, ?Site $site = null, array $records = []): array
    {
        $start = microtime(true);
        $analysis = GeneralUtility::makeInstance(PageAnalysis::class);
        $results = GeneralUtility::makeInstance(ResultRepository::class)->forPages(array_map(static fn (array $p): int => (int) $p['uid'], $pages));
        $states = $analysis->states($pages, $settings);
        $todo = [];
        foreach ($pages as $p) {
            $uid = (int) $p['uid'];
            if (!\in_array((int) $p['doktype'], $settings->doktypes(), true)) {
                continue;
            }
            if ($allSince > 0 ? (int) ($results[$uid]['analyzed'] ?? 0) < $allSince : PageAnalysis::staleByState($results[$uid] ?? null, $states[$uid] ?? '')) {
                $todo[] = $uid;
            }
        }
        $recordTodo = [];
        if ($site !== null && $records !== []) {
            // Forget results of entries that are gone (only for sources that still deliver entries).
            $bySource = [];
            foreach ($records as $e) {
                $bySource[$e['source']][] = (string) $e['id'];
            }
            foreach ($bySource as $source => $ids) {
                GeneralUtility::makeInstance(RecordResultRepository::class)->prune($site->getIdentifier(), (string) $source, $ids);
            }
            $stored = GeneralUtility::makeInstance(RecordResultRepository::class)->forIds(array_map(static fn (array $e): string => (string) $e['id'], $records));
            foreach ($records as $e) {
                $res = $stored[$e['id']] ?? null;
                if ($allSince > 0 ? (int) ($res['analyzed'] ?? 0) < $allSince : RecordAnalysis::isStale($res, $e, $settings)) {
                    $recordTodo[] = $e;
                }
            }
        }
        $total = \count($todo) + \count($recordTodo);
        $done = 0;
        $i = 0;
        foreach ($todo as $uid) {
            if (microtime(true) - $start > self::STEP_SECONDS) {
                return [$done, $total - $i];
            }
            $run = $analysis->run($uid, true, false);
            $done += isset($run['result']) ? 1 : 0;
            $i++;
        }
        if ($recordTodo !== []) {
            $recordAnalysis = GeneralUtility::makeInstance(RecordAnalysis::class);
            foreach ($recordTodo as $e) {
                if (microtime(true) - $start > self::STEP_SECONDS) {
                    RecordAnalysis::flushLlms();

                    return [$done, $total - $i];
                }
                // A detail page that cannot be fetched is stored as error, so the loop always ends.
                $recordAnalysis->run($site, $e, true, false);
                $done++;
                $i++;
            }
            RecordAnalysis::flushLlms();
        }

        return [$done, 0];
    }

    /** @param list<array<string, mixed>> $rows */
    private function csv(array $rows, Messages $m): ResponseInterface
    {
        $fh = fopen('php://temp', 'w+b');
        fwrite($fh, "\xEF\xBB\xBF");
        $head = ['uid', 'language', 'title', 'slug', 'status', 'score', 'words', 'visits', 'issues', 'analyzed'];
        fputcsv($fh, array_map(static fn (string $h): string => $m->label('csv.' . $h), $head), ';', '"', '\\');
        foreach ($rows as $r) {
            $line = [$r['uid'], $r['languageTitle'], $r['title'], $r['slug'], $r['statusLabel'], $r['score'] ?? '', $r['words'] ?? '', $r['visits'],
                implode(' | ', array_map(static fn (array $i): string => $i['statusLabel'] . ': ' . $i['text'], $r['allIssues'])), $r['analyzed']];
            // No formulas in spreadsheet programs.
            $line = array_map(static fn ($v): string => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'" . $v : (string) $v, $line);
            fputcsv($fh, $line, ';', '"', '\\');
        }
        rewind($fh);
        $body = new Stream('php://temp', 'w+');
        $body->write((string) stream_get_contents($fh));
        fclose($fh);

        return (new Response())->withBody($body)
            ->withHeader('Content-Type', 'text/csv; charset=utf-8')
            ->withHeader('Content-Disposition', 'attachment; filename="ki-sichtbarkeit-' . date('Y-m-d') . '.csv"')
            ->withHeader('Cache-Control', 'no-store');
    }

    /** @param array<string, mixed> $vars */
    private function render(ServerRequestInterface $request, array $vars, Messages $m): ResponseInterface
    {
        $container = GeneralUtility::getContainer();
        $factory = $container->has(ModuleTemplateFactory::class) ? $container->get(ModuleTemplateFactory::class) : GeneralUtility::makeInstance(ModuleTemplateFactory::class);
        $moduleTemplate = $factory->create($request);
        $moduleTemplate->setTitle($m->label('module.title'));
        if ($vars['id'] > 0) {
            $pageInfo = BackendUtility::readPageAccess($vars['id'], $GLOBALS['BE_USER']->getPagePermsClause(Permission::PAGE_SHOW));
            if (\is_array($pageInfo)) {
                $moduleTemplate->getDocHeaderComponent()->setMetaInformation($pageInfo);
            }
        }
        GeneralUtility::makeInstance(PageRenderer::class)->addCssFile('EXT:mignuti_geo/Resources/Public/Css/geo.css');
        $vars['brand'] = \Mignuti\Geo\Backend\Brand::vars();
        $moduleTemplate->assignMultiple($vars);

        return $moduleTemplate->renderResponse('Module/Index');
    }

    /** @return array<string, string> */
    private function labels(Messages $m): array
    {
        $out = [];
        foreach (self::LABEL_KEYS as $k) {
            $out[str_replace('.', '_', $k)] = $m->label($k);
        }

        return $out;
    }

    private const LABEL_KEYS = ['module.title', 'module.intro', 'module.selectPage', 'module.noSite', 'module.status', 'module.all', 'module.search', 'module.apply',
        'module.reset', 'module.analyzeStale', 'module.analyzeAll', 'module.export', 'module.page', 'module.score', 'module.issues', 'module.analyzed',
        'module.stale', 'module.edit', 'module.empty', 'module.hidden', 'module.noindex', 'module.excluded', 'module.article', 'module.truncated', 'module.more',
        'module.continue', 'module.done', 'module.words', 'module.visits', 'module.language', 'module.pending',
        'overview.access', 'overview.files', 'overview.llms', 'overview.llmsFull', 'overview.markdown', 'overview.schema', 'overview.stats', 'overview.on', 'overview.off',
        'overview.robotsRoute', 'overview.robotsNone', 'overview.robotsFile', 'overview.robotsFileCovered', 'overview.robotsFileMissing', 'overview.llmsFile', 'overview.visits', 'overview.crawler', 'overview.vendor',
        'overview.purpose', 'overview.hits', 'overview.lastSeen', 'overview.noVisits', 'overview.assistants', 'overview.assistant', 'overview.noAssistants',
        'overview.topPages', 'overview.path', 'overview.privacy', 'overview.llmsHonest', 'overview.markdownHome', 'overview.change', 'overview.blockedRules',
        'crawlers.intro', 'crawlers.purposes', 'crawlers.rule', 'crawlers.single', 'crawlers.token', 'crawlers.product', 'crawlers.honours', 'crawlers.state',
        'crawlers.source', 'crawlers.yes', 'crawlers.no', 'crawlers.robots', 'crawlers.how', 'crawlers.listVersion', 'crawlers.robotsFile',
        'module.records', 'module.recordsIntro', 'module.recordsEmpty', 'module.editRecord', 'module.newtab'];

    /** @return list<array{name: string, value: string}> */
    private static function queryParams(string $url): array
    {
        parse_str((string) parse_url($url, \PHP_URL_QUERY), $q);
        $out = [];
        foreach ($q as $k => $v) {
            if (\is_scalar($v)) {
                $out[] = ['name' => (string) $k, 'value' => (string) $v];
            }
        }

        return $out;
    }

    private static function icon(string $status): string
    {
        return ['good' => '✓', 'ok' => '!', 'bad' => '✕', 'info' => 'i', 'none' => '–', 'skip' => '–'][$status] ?? '';
    }

    private static function day(int $ymd): string
    {
        $s = (string) $ymd;

        return \strlen($s) === 8 ? substr($s, 6, 2) . '.' . substr($s, 4, 2) . '.' . substr($s, 0, 4) : '';
    }

    /** @param array<string, mixed> $params */
    private function url(string $base, array $params): string
    {
        return $base . (str_contains($base, '?') ? '&' : '?') . http_build_query($params);
    }
}

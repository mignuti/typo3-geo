<?php

declare(strict_types=1);

namespace Mignuti\Geo\Middleware;

use Mignuti\Geo\Core\CoreLoader;
use Mignuti\Geo\Domain\ContentScope;
use Mignuti\Geo\Domain\Crawlers;
use Mignuti\Geo\Domain\Llms;
use Mignuti\Geo\Domain\Settings;
use Mignuti\Geo\Domain\StatsRepository;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Http\Stream;
use TYPO3\CMS\Core\Routing\SiteMatcher;
use TYPO3\CMS\Core\Routing\SiteRouteResult;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Frontend (after the site is resolved, before static routes and authentication):
 * - /robots.txt: adds the AI crawler rules to the robots.txt of the site configuration (static route);
 * - /llms.txt, /llms-full.txt (per language base, e.g. /en/llms.txt);
 * - …/page.md: Markdown version of a page, rendered as an anonymous visitor (cookies are removed before TYPO3 logs
 *   anybody in), marked noindex with a canonical link to the HTML page;
 * - counts visits of AI crawlers and of visitors coming from AI assistants (daily totals, see StatsRepository).
 * A normal page request costs two string checks and nothing else: no query, the GEO core is not even loaded.
 */
final class Endpoints implements MiddlewareInterface
{
    /** Cheap pre-filter for the user agent; the exact crawler list is in the core (Mignuti_Geo_Bots). */
    private const UA_HINT = '/bot|-user|external|spider|crawler|extended/i';

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $site = $request->getAttribute('site');
        $language = $request->getAttribute('language');
        if (!$site instanceof Site || !$language instanceof SiteLanguage) {
            return $handler->handle($request);
        }
        $settings = Settings::forSite($site);
        $path = $request->getUri()->getPath();
        $method = $request->getMethod();
        $response = null;
        if ($method === 'GET' || $method === 'HEAD') {
            $langBase = rtrim($language->getBase()->getPath(), '/') . '/';
            $siteBase = rtrim($site->getBase()->getPath(), '/') . '/';
            if ($path === $siteBase . 'robots.txt') {
                $response = $this->robots($request, $handler, $site, $language, $settings);
            } elseif ($path === $langBase . 'llms.txt' && $settings->bool('llmsEnabled') && !$this->hasRoute($site, 'llms.txt')) {
                $response = $this->text(GeneralUtility::makeInstance(Llms::class)->txt($site, $language, $settings), 'text/plain', 3600);
            } elseif ($path === $langBase . 'llms-full.txt' && $settings->bool('llmsEnabled') && $settings->bool('llmsFullEnabled') && !$this->hasRoute($site, 'llms-full.txt')) {
                $response = $this->text(GeneralUtility::makeInstance(Llms::class)->full($site, $language, $settings), 'text/plain', 3600);
            } elseif ($settings->bool('markdownEnabled') && str_ends_with($path, '.md') && str_starts_with($path, $langBase)) {
                $response = $this->markdown($request, $handler, $settings);
            }
        }
        $response ??= $handler->handle($request);

        // Counting is a Pro function (WORD-167); stored numbers stay when the licence ends.
        if ($settings->bool('statsEnabled') && \Mignuti\Geo\Feature::statsEnabled()) {
            try {
                $this->count($request, $response, $site, $settings, $path);
            } catch (\Throwable) {
                // Statistics must never break a page (e.g. table not created yet after an update).
            }
        }

        return $response;
    }

    private function robots(ServerRequestInterface $request, RequestHandlerInterface $handler, Site $site, SiteLanguage $language, Settings $settings): ResponseInterface
    {
        $response = $handler->handle($request);
        $llms = $settings->bool('llmsEnabled') ? Llms::origin($language) . rtrim($language->getBase()->getPath(), '/') . '/llms.txt' : '';
        $block = Crawlers::block($settings, $llms);
        $status = $response->getStatusCode();
        if ($status === 200 && str_starts_with(strtolower($response->getHeaderLine('Content-Type')), 'text/plain')) {
            if ($block === '') {
                return $response;
            }
            $body = rtrim((string) $response->getBody()) . "\n\n" . $block;

            return $this->text($body, 'text/plain', 3600, $response);
        }
        if ($status === 404 && str_contains($block, 'User-agent:')) {
            // No robots.txt in the site configuration: a minimal one that allows everything except the blocked AI crawlers.
            return $this->text("User-agent: *\nDisallow:\n\n" . $block, 'text/plain', 3600);
        }

        return $response;
    }

    private function markdown(ServerRequestInterface $request, RequestHandlerInterface $handler, Settings $settings): ResponseInterface
    {
        $path = substr($request->getUri()->getPath(), 0, -3);
        // …/index.md → …/ (start page, trailing slash, PageTypeSuffix "/"); …/page.md → …/page, …/page/ or …/page.html.
        $candidates = str_ends_with($path, '/index') ? [substr($path, 0, -5)] : [$path, $path . '/', $path . '.html'];
        foreach ($candidates as $htmlPath) {
            $sub = $this->anonymous($request, $htmlPath);
            if ($sub === null) {
                continue;
            }
            [$subRequest, $pageId, $site, $language, $isRecord] = $sub;
            if (!$this->mayPublish($pageId, $language->getLanguageId(), $settings)) {
                return $this->notFound();
            }
            $response = $handler->handle($subRequest);
            if ($response->getStatusCode() !== 200 || !str_contains(strtolower($response->getHeaderLine('Content-Type')), 'html')) {
                continue;
            }
            $scope = ContentScope::extract((string) $response->getBody(), $settings->string('contentSelector'));
            if ($scope['noindex']) {
                return $this->notFound();
            }
            CoreLoader::load();
            $origin = Llms::origin($language);
            $origin = $origin !== '' ? $origin : $request->getUri()->getScheme() . '://' . $request->getUri()->getAuthority();
            $md = trim((new \Mignuti_Geo_Markdown($origin, $settings->skipClasses(), true))->convert($scope['html']));
            // Detail page of a record (route enhancer arguments): the page record is the plugin page – take the heading.
            $title = $isRecord ? ($scope['h1'] !== '' ? $scope['h1'] : $scope['title']) : $this->pageTitle($pageId, $language->getLanguageId());
            if ($title !== '' && !str_starts_with($md, '# ')) {
                $md = '# ' . $title . "\n\n" . $md;
            }
            $canonical = $origin . $htmlPath;
            $out = $this->text($md . "\n", 'text/markdown', 600);

            return $out->withHeader('X-Robots-Tag', 'noindex, follow')->withHeader('Link', '<' . $canonical . '>; rel="canonical"');
        }

        return $this->notFound();
    }

    /**
     * Request for the HTML page as an anonymous visitor: other path, no query, no cookies (no frontend or backend
     * login, no preview), routing re-resolved.
     *
     * @return array{0: ServerRequestInterface, 1: int, 2: Site, 3: SiteLanguage, 4: bool}|null
     */
    private function anonymous(ServerRequestInterface $request, string $htmlPath): ?array
    {
        $uri = $request->getUri()->withPath($htmlPath)->withQuery('')->withFragment('');
        $sub = $request->withUri($uri)->withQueryParams([])->withCookieParams([])->withoutHeader('Cookie')
            ->withoutHeader('Authorization')->withoutHeader(PreviewAccess::HEADER)->withoutHeader('X-Mignuti-Seo')
            ->withAttribute('noCache', false);
        try {
            $routing = GeneralUtility::makeInstance(SiteMatcher::class)->matchRequest($sub);
            if (!$routing instanceof SiteRouteResult || !$routing->getSite() instanceof Site || !$routing->getLanguage() instanceof SiteLanguage) {
                return null;
            }
            /** @var Site $site */
            $site = $routing->getSite();
            $language = $routing->getLanguage();
            $sub = $sub->withAttribute('site', $site)->withAttribute('language', $language)->withAttribute('routing', $routing);
            $pageArguments = $site->getRouter()->matchRequest($sub, $routing);
            $pageId = (int) $pageArguments->getPageId();
            $isRecord = array_diff_key($pageArguments->getRouteArguments(), ['type' => 0, 'cHash' => 0]) !== [];
        } catch (\Throwable) {
            return null;
        }
        if ($pageId <= 0) {
            return null;
        }
        $server = $request->getServerParams();
        $server['REQUEST_URI'] = $htmlPath;
        $server['QUERY_STRING'] = '';
        unset($server['HTTP_COOKIE'], $server['PHP_AUTH_USER'], $server['PHP_AUTH_PW'], $server['HTTP_AUTHORIZATION']);
        $sub = $sub->withAttribute('normalizedParams', NormalizedParams::createFromServerParams($server, $GLOBALS['TYPO3_CONF_VARS']['SYS'] ?? []));

        return [$sub, $pageId, $site, $language, $isRecord];
    }

    /** Page (default language uid) is public, of a listed type and not left out (noindex / "leave out for AI"). */
    private function mayPublish(int $pageId, int $languageId, Settings $settings): bool
    {
        $now = $GLOBALS['EXEC_TIME'] ?? time();
        $fields = ['uid', 'doktype', 'hidden', 'starttime', 'endtime', 'fe_group', 'tx_mignutigeo_exclude', 'sys_language_uid'];
        if (isset($GLOBALS['TCA']['pages']['columns']['no_index'])) {
            $fields[] = 'no_index';
        }
        $qb = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable('pages');
        $qb->getRestrictions()->removeAll();
        $e = $qb->expr();
        $qb->select(...$fields)->from('pages')->where(
            $e->eq('deleted', 0),
            $e->or(
                $e->eq('uid', $qb->createNamedParameter($pageId, Connection::PARAM_INT)),
                $e->and($e->eq('l10n_parent', $qb->createNamedParameter($pageId, Connection::PARAM_INT)), $e->eq('sys_language_uid', $qb->createNamedParameter($languageId, Connection::PARAM_INT)))
            )
        );
        if ($GLOBALS['TCA']['pages']['ctrl']['versioningWS'] ?? false) {
            $qb->andWhere($e->eq('t3ver_wsid', 0));
        }
        $rows = $qb->executeQuery()->fetchAllAssociative();
        $default = null;
        $translation = null;
        foreach ($rows as $r) {
            if ((int) $r['uid'] === $pageId) {
                $default = $r;
            } elseif ((int) $r['sys_language_uid'] === $languageId) {
                $translation = $r;
            }
        }
        if ($default === null || ($languageId > 0 && $translation === null) || !\in_array((int) $default['doktype'], $settings->doktypes(), true)) {
            return false;
        }
        foreach (array_filter([$default, $translation]) as $r) {
            if ((int) $r['hidden'] === 1 || (int) $r['starttime'] > $now || ((int) $r['endtime'] !== 0 && (int) $r['endtime'] <= $now)
                || !\in_array((string) ($r['fe_group'] ?? ''), ['', '0', '-1'], true) || (int) $r['tx_mignutigeo_exclude'] === 1 || (int) ($r['no_index'] ?? 0) === 1) {
                return false;
            }
        }

        return true;
    }

    private function pageTitle(int $pageId, int $languageId): string
    {
        $qb = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable('pages');
        $qb->getRestrictions()->removeAll();
        $e = $qb->expr();
        $qb->select('title')->from('pages')->where(
            $e->eq('deleted', 0),
            $languageId > 0
                ? $e->and($e->eq('l10n_parent', $qb->createNamedParameter($pageId, Connection::PARAM_INT)), $e->eq('sys_language_uid', $qb->createNamedParameter($languageId, Connection::PARAM_INT)))
                : $e->eq('uid', $qb->createNamedParameter($pageId, Connection::PARAM_INT))
        )->setMaxResults(1);

        return trim((string) $qb->executeQuery()->fetchOne());
    }

    private function count(ServerRequestInterface $request, ResponseInterface $response, Site $site, Settings $settings, string $path): void
    {
        $ua = $request->getHeaderLine('User-Agent');
        $status = $response->getStatusCode();
        $retention = max(30, $settings->int('statsRetentionDays'));
        if ($ua !== '' && preg_match(self::UA_HINT, $ua)) {
            CoreLoader::load();
            $token = \Mignuti_Geo_Bots::classify($ua);
            if ($token !== null) {
                GeneralUtility::makeInstance(StatsRepository::class)->count($site->getIdentifier(), 'bot', $token, $status === 200 ? $path : StatsRepository::OTHER, $retention);

                return;
            }
        }
        $referrer = $request->getHeaderLine('Referer');
        $utm = (string) ($request->getQueryParams()['utm_source'] ?? '');
        if (($referrer === '' && $utm === '') || $status !== 200 || $request->getMethod() !== 'GET'
            || !str_contains(strtolower($response->getHeaderLine('Content-Type')), 'html')) {
            return;
        }
        $own = strtolower((string) preg_replace('/^www\./', '', $request->getUri()->getHost()));
        if ($utm === '' && strtolower((string) preg_replace('/^www\./', '', (string) parse_url($referrer, \PHP_URL_HOST))) === $own) {
            return;
        }
        CoreLoader::load();
        $assistant = \Mignuti_Geo_Referrers::classify($referrer, $utm, $own);
        if ($assistant !== null) {
            GeneralUtility::makeInstance(StatsRepository::class)->count($site->getIdentifier(), 'ref', $assistant, $path, $retention);
        }
    }

    private function hasRoute(Site $site, string $route): bool
    {
        foreach ((array) ($site->getConfiguration()['routes'] ?? []) as $r) {
            if (\is_array($r) && ltrim((string) ($r['route'] ?? ''), '/') === $route) {
                return true;
            }
        }

        return false;
    }

    private function text(string $body, string $type, int $maxAge, ?ResponseInterface $base = null): ResponseInterface
    {
        $stream = new Stream('php://temp', 'rw');
        $stream->write($body);
        $response = ($base ?? new Response())->withBody($stream)->withoutHeader('Content-Length')
            ->withHeader('Content-Type', $type . '; charset=utf-8')
            ->withHeader('X-Content-Type-Options', 'nosniff');
        if ($base === null) {
            $response = $response->withStatus(200)->withHeader('Cache-Control', 'public, max-age=' . $maxAge);
        }

        return $response;
    }

    private function notFound(): ResponseInterface
    {
        $stream = new Stream('php://temp', 'rw');
        $stream->write("Not found\n");

        return (new Response())->withStatus(404)->withBody($stream)->withHeader('Content-Type', 'text/plain; charset=utf-8')
            ->withHeader('X-Robots-Tag', 'noindex')->withHeader('Cache-Control', 'no-store');
    }
}

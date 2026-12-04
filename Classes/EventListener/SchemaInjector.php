<?php

declare(strict_types=1);

namespace Mignuti\Geo\EventListener;

use Mignuti\Geo\Core\CoreLoader;
use Mignuti\Geo\Domain\ContentScope;
use Mignuti\Geo\Domain\Llms;
use Mignuti\Geo\Domain\Settings;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Frontend\Event\AfterCacheableContentIsGeneratedEvent;

/**
 * Structured data (JSON-LD) for the rendered page, written into the page before it is cached – a cached page costs
 * nothing extra. Only types that the page does not have yet (from EXT:seo extensions, the site package or other
 * extensions): Organization + WebSite on the start page, Article for pages marked as article, BreadcrumbList,
 * FAQPage from question headings with an answer below (two or more).
 */
final class SchemaInjector
{
    public function __invoke(AfterCacheableContentIsGeneratedEvent $event): void
    {
        try {
            $this->inject($event);
        } catch (\Throwable) {
            // Never break the page for structured data.
        }
    }

    private function inject(AfterCacheableContentIsGeneratedEvent $event): void
    {
        $request = $event->getRequest();
        $site = $request->getAttribute('site');
        $language = $request->getAttribute('language');
        if (!$site instanceof Site || !$language instanceof SiteLanguage) {
            return;
        }
        $settings = Settings::forSite($site);
        if (!$settings->bool('schemaEnabled')) {
            return;
        }
        [$page, $rootLine] = self::pageAndRootLine($event, $request);
        if ($page === [] || !\in_array((int) ($page['doktype'] ?? 0), $settings->doktypes(), true)) {
            return;
        }
        $content = self::content($event);
        $headEnd = stripos($content, '</head>');
        if ($headEnd === false) {
            return;
        }
        CoreLoader::load();
        $existing = \Mignuti_Geo_Schema::detect_types($content);
        $nodes = self::nodes($site, $language, $settings, $page, $rootLine, $content, $existing);
        $graph = \Mignuti_Geo_Schema::graph($nodes);
        if ($graph === null) {
            return;
        }
        $json = json_encode($graph, \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_HEX_TAG | \JSON_HEX_AMP);
        if ($json === false) {
            return;
        }
        $tag = '<script type="application/ld+json" data-mignuti-geo>' . $json . '</script>' . "\n";
        self::setContent($event, substr($content, 0, $headEnd) . $tag . substr($content, $headEnd));
    }

    /**
     * Nodes for one page (also used by the check to know which types the page will get).
     *
     * @param array<string, mixed> $page
     * @param list<array<string, mixed>> $rootLine from the page up to the root
     * @param list<string> $existing types already in the page
     * @return list<array<string, mixed>>
     */
    public static function nodes(Site $site, SiteLanguage $language, Settings $settings, array $page, array $rootLine, string $html, array $existing): array
    {
        CoreLoader::load();
        $has = static fn (array $types): bool => array_intersect($types, $existing) !== [];
        // Frontend page records keep the uid of the default language when overlaid; the check passes _mgeoDefault.
        $defaultUid = (int) ($page['_mgeoDefault'] ?? $page['uid']);
        $url = Llms::url($site, $language, $defaultUid, false);
        $home = Llms::url($site, $language, $site->getRootPageId(), false);
        $orgId = rtrim($home, '/') . '/#organization';
        $nodes = [];
        $isRoot = $defaultUid === $site->getRootPageId();
        if ($isRoot && !$has(\Mignuti_Geo_Schema::ORG_TYPES)) {
            $nodes[] = \Mignuti_Geo_Schema::organization([
                'id' => $orgId,
                'type' => $settings->string('orgType'),
                'name' => $settings->string('orgName') !== '' ? $settings->string('orgName') : Llms::siteName($site, $language),
                'url' => $home,
                'description' => $settings->string('orgDescription'),
                'logo' => $settings->string('orgLogo'),
                'email' => $settings->string('orgEmail'),
                'phone' => $settings->string('orgPhone'),
                'street' => $settings->string('orgStreet'),
                'zip' => $settings->string('orgZip'),
                'city' => $settings->string('orgCity'),
                'region' => $settings->string('orgRegion'),
                'country' => $settings->string('orgCountry'),
                'same_as' => $settings->sameAs(),
            ]);
        }
        if ($isRoot && !$has(['WebSite'])) {
            $nodes[] = \Mignuti_Geo_Schema::website(Llms::siteName($site, $language), $home, $language->getHreflang(), $orgId);
        }
        if ((int) ($page['tx_mignutigeo_article'] ?? 0) === 1 && !$has(['Article', 'BlogPosting', 'NewsArticle', 'TechArticle'])) {
            $modified = (int) ($page['lastUpdated'] ?? 0) ?: ((int) ($page['SYS_LASTCHANGED'] ?? 0) ?: (int) ($page['tstamp'] ?? 0));
            $nodes[] = \Mignuti_Geo_Schema::article([
                'url' => $url,
                'headline' => trim((string) ($page['seo_title'] ?? '')) !== '' ? (string) $page['seo_title'] : (string) ($page['title'] ?? ''),
                'description' => trim((string) ($page['description'] ?? '')),
                'published' => (int) ($page['crdate'] ?? 0) > 0 ? date('c', (int) $page['crdate']) : '',
                'modified' => $modified > 0 ? date('c', $modified) : '',
                'author_name' => trim((string) ($page['author'] ?? '')),
                'language' => $language->getHreflang(),
                'org_id' => $orgId,
            ]);
        }
        if ($settings->bool('schemaBreadcrumb') && !$isRoot && !$has(['BreadcrumbList']) && \count($rootLine) >= 2) {
            $items = [];
            foreach (array_reverse($rootLine) as $p) {
                if (!\in_array((int) ($p['doktype'] ?? 1), [1, 4, 7], true) && (int) $p['uid'] !== $defaultUid) {
                    continue;
                }
                $pUrl = Llms::url($site, $language, (int) $p['uid'], false);
                if ($pUrl !== '') {
                    $items[] = ['name' => (string) (($p['nav_title'] ?? '') !== '' ? $p['nav_title'] : $p['title']), 'url' => $pUrl];
                }
            }
            $nodes[] = \Mignuti_Geo_Schema::breadcrumb($items, $url);
        }
        if ($settings->bool('schemaFaq') && !$has(['FAQPage'])) {
            $scope = ContentScope::extract($html, $settings->string('contentSelector'));
            $qas = \Mignuti_Geo_Schema::extract_faq($scope['html']);
            if (\count($qas) >= 2) {
                $nodes[] = \Mignuti_Geo_Schema::faq_page($qas, $url);
            }
        }

        return array_values(array_filter($nodes));
    }

    /** @return array{0: array<string, mixed>, 1: list<array<string, mixed>>} */
    private static function pageAndRootLine(AfterCacheableContentIsGeneratedEvent $event, ServerRequestInterface $request): array
    {
        $info = $request->getAttribute('frontend.page.information');
        if (\is_object($info) && method_exists($info, 'getPageRecord')) {
            return [(array) $info->getPageRecord(), array_values((array) $info->getRootLine())];
        }
        if (method_exists($event, 'getController')) {
            $tsfe = $event->getController();

            return [(array) ($tsfe->page ?? []), array_values((array) ($tsfe->rootLine ?? []))];
        }

        return [[], []];
    }

    private static function content(AfterCacheableContentIsGeneratedEvent $event): string
    {
        if (method_exists($event, 'getContent')) {
            return (string) $event->getContent();
        }

        return (string) $event->getController()->content;
    }

    private static function setContent(AfterCacheableContentIsGeneratedEvent $event, string $content): void
    {
        if (method_exists($event, 'setContent')) {
            $event->setContent($content);

            return;
        }
        $event->getController()->content = $content;
    }
}

<?php

declare(strict_types=1);

namespace Mignuti\Geo\Analysis;

use Mignuti\Geo\Domain\ContentScope;
use Mignuti\Geo\Domain\RecordContent;
use Mignuti\Geo\Domain\Settings;
use Mignuti\Geo\Middleware\PreviewAccess;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Content of a page for the check, as visitors see it: fetches the rendered page from this TYPO3 installation
 * (signed header → hidden pages and content are rendered as a preview and not cached) and takes the content area.
 * If the frontend cannot be reached (Basic Auth without credentials, access restriction, error), the content is
 * assembled from the content element records. Cached per page state.
 */
final class ContentFetcher
{
    private const MAX_BYTES = 3000000;
    private string $lastError = '';

    /**
     * $fallback = false (detail pages of records): no content from the plugin page's content elements, source "error".
     *
     * @return array{source: string, html: string, scope: string, found: bool, noindex: bool, fetchError: string, title?: string, description?: string, h1?: string}
     */
    public function fetch(Site $site, int $defaultUid, int $languageId, string $url, string $state, Settings $settings, bool $useCache = true, bool $fallback = true): array
    {
        $cache = GeneralUtility::makeInstance(CacheManager::class)->getCache('mignuti_geo');
        $key = 'c_' . sha1($site->getIdentifier() . '|' . $defaultUid . '|' . $languageId . '|' . $url . '|' . $state . '|' . $settings->string('contentSelector') . '|' . (int) $fallback);
        if ($useCache && \is_array($hit = $cache->get($key))) {
            return $hit;
        }
        $this->lastError = '';
        $html = $this->fromFrontend($url);
        if ($html !== null) {
            $scope = ContentScope::extract($html, $settings->string('contentSelector'));
            $data = ['source' => 'frontend', 'html' => $html, 'scope' => $scope['html'], 'found' => $scope['found'], 'noindex' => $scope['noindex'], 'fetchError' => '',
                'title' => $scope['title'], 'description' => $scope['description'], 'h1' => $scope['h1']];
        } elseif (!$fallback) {
            return ['source' => 'error', 'html' => '', 'scope' => '', 'found' => false, 'noindex' => false, 'fetchError' => $this->lastError];
        } else {
            $records = RecordContent::html($site, $defaultUid, $languageId, false);
            $data = ['source' => 'records', 'html' => '', 'scope' => $records, 'found' => true, 'noindex' => false, 'fetchError' => $this->lastError];
        }
        $cache->set($key, $data, ['pageId_' . $defaultUid], 3600);

        return $data;
    }

    private function fromFrontend(string $url): ?string
    {
        $conf = $this->extConf();
        $parts = parse_url($url) ?: [];
        $base = trim((string) ($conf['frontendBaseUrl'] ?? ''));
        if (!isset($parts['host']) && $base === '') {
            $this->lastError = 'no_url';

            return null;
        }
        $fetchUrl = $url;
        $headers = [
            PreviewAccess::HEADER => PreviewAccess::token((string) ($parts['path'] ?? '/') . (isset($parts['query']) ? '?' . $parts['query'] : '')),
            'User-Agent' => 'Mignuti-GEO/1.0 (TYPO3 backend check)',
            'Accept' => 'text/html',
        ];
        if ($base !== '' && ($b = parse_url($base)) && isset($b['host'])) {
            $fetchUrl = ($b['scheme'] ?? 'http') . '://' . $b['host'] . (isset($b['port']) ? ':' . $b['port'] : '')
                . ($parts['path'] ?? '/') . (isset($parts['query']) ? '?' . $parts['query'] : '');
            if (isset($parts['host'])) {
                $headers['Host'] = $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
            }
        }
        $options = [
            'headers' => $headers,
            'timeout' => max(2, (int) ($conf['fetchTimeout'] ?? 8)),
            'connect_timeout' => 4,
            'http_errors' => false,
            'allow_redirects' => false,
            'verify' => (bool) ($conf['verifyTls'] ?? true),
        ];
        $auth = (string) ($conf['httpAuth'] ?? '');
        if ($auth !== '' && str_contains($auth, ':')) {
            $options['auth'] = explode(':', $auth, 2);
        }
        try {
            $response = GeneralUtility::makeInstance(RequestFactory::class)->request($fetchUrl, 'GET', $options);
        } catch (\Throwable) {
            $this->lastError = 'connect';

            return null;
        }
        if ($response->getStatusCode() !== 200) {
            $this->lastError = 'http_' . $response->getStatusCode();

            return null;
        }
        if (!str_contains(strtolower($response->getHeaderLine('Content-Type')), 'html')) {
            $this->lastError = 'not_html';

            return null;
        }

        return (string) $response->getBody()->read(self::MAX_BYTES);
    }

    /** @return array<string, mixed> */
    private function extConf(): array
    {
        try {
            $conf = GeneralUtility::makeInstance(ExtensionConfiguration::class)->get('mignuti_geo');

            return \is_array($conf) ? $conf : [];
        } catch (\Throwable) {
            return [];
        }
    }
}

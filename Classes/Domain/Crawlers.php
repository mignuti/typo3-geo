<?php

declare(strict_types=1);

namespace Mignuti\Geo\Domain;

use Mignuti\Geo\Core\CoreLoader;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * AI crawler rules of a site: what Mignuti GEO adds to robots.txt, and what the robots.txt of the site configuration
 * (static route "robots.txt") already blocks on its own.
 */
final class Crawlers
{
    /** @return array<string, bool> token → blocked by the Mignuti GEO rules */
    public static function decisions(Settings $settings): array
    {
        CoreLoader::load();
        $known = [];
        foreach (array_keys(\Mignuti_Geo_Bots::all()) as $token) {
            $known[strtolower($token)] = $token;
        }
        $overrides = [];
        foreach ($settings->overrides() as $token => $rule) {
            if (isset($known[strtolower($token)])) {
                $overrides[$known[strtolower($token)]] = $rule;
            }
        }

        return \Mignuti_Geo_Robots::decisions($settings->purposePolicy(), $overrides);
    }

    public static function block(Settings $settings, string $llmsUrl): string
    {
        CoreLoader::load();

        return \Mignuti_Geo_Robots::block(self::decisions($settings), $llmsUrl);
    }

    /** Content of the static route robots.txt of the site configuration ('' = none or not a static text). */
    public static function siteRobots(Site $site): string
    {
        foreach ((array) ($site->getConfiguration()['routes'] ?? []) as $route) {
            if (\is_array($route) && ltrim((string) ($route['route'] ?? ''), '/') === 'robots.txt') {
                return ($route['type'] ?? '') === 'staticText' ? (string) ($route['content'] ?? '') : '';
            }
        }

        return '';
    }

    public static function hasRobotsRoute(Site $site): bool
    {
        foreach ((array) ($site->getConfiguration()['routes'] ?? []) as $route) {
            if (\is_array($route) && ltrim((string) ($route['route'] ?? ''), '/') === 'robots.txt') {
                return true;
            }
        }

        return false;
    }

    /** Content of a robots.txt file in the public folder ('' = none). The web server sends it instead of TYPO3. */
    public static function physicalRobots(): string
    {
        $file = Environment::getPublicPath() . '/robots.txt';

        return is_file($file) && is_readable($file) ? (string) file_get_contents($file, false, null, 0, 512000) : '';
    }

    /**
     * State of a robots.txt file in the public folder: none | covered (blocks every crawler Mignuti GEO would block –
     * then the file is fine, just maintained by hand) | missing (rules of Mignuti GEO do not reach the crawlers).
     *
     * @return array{state: string, missing: list<string>}
     */
    public static function physicalState(Settings $settings): array
    {
        $file = Environment::getPublicPath() . '/robots.txt';
        if (!is_file($file)) {
            return ['state' => 'none', 'missing' => []];
        }
        CoreLoader::load();
        $parsed = \Mignuti_Geo_Robots::parse_blocked(self::physicalRobots());
        $missing = [];
        foreach (self::decisions($settings) as $token => $blocked) {
            if ($blocked && !$parsed['all_blocked'] && !\in_array($token, $parsed['blocked'], true)) {
                $missing[] = $token;
            }
        }

        return ['state' => $missing === [] ? 'covered' : 'missing', 'missing' => $missing];
    }

    /**
     * AI search crawlers that cannot read the site: blocked by Mignuti GEO or by the site's own robots.txt – or, with
     * a robots.txt file in the public folder, by that file alone (it is what crawlers get).
     *
     * @return array{blocked: list<string>, total: int, all: bool}
     */
    public static function searchAccess(Site $site, Settings $settings): array
    {
        CoreLoader::load();
        $search = \Mignuti_Geo_Bots::by_purpose('search');
        $physical = is_file(Environment::getPublicPath() . '/robots.txt');
        $own = $physical ? [] : self::decisions($settings);
        $parsed = \Mignuti_Geo_Robots::parse_blocked($physical ? self::physicalRobots() : self::siteRobots($site));
        $blocked = [];
        foreach ($search as $token) {
            if (!empty($own[$token]) || $parsed['all_blocked'] || \in_array($token, $parsed['blocked'], true)) {
                $blocked[] = $token;
            }
        }

        return ['blocked' => $blocked, 'total' => \count($search), 'all' => \count($blocked) >= \count($search)];
    }
}

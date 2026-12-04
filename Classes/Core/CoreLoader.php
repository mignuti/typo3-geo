<?php

declare(strict_types=1);

namespace Mignuti\Geo\Core;

use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

/**
 * Loads the platform-neutral GEO core (global classes Mignuti_Geo_*, shared with the WordPress plugin; generated copy
 * in Resources/Private/Php/Core, see typo3/tools/sync-geo-core.py). Loaded only when needed – a normal page request
 * without AI user agent / AI referrer never loads it.
 */
final class CoreLoader
{
    private static bool $loaded = false;

    public static function load(): void
    {
        if (self::$loaded || class_exists('Mignuti_Geo_Analyzer', false)) {
            self::$loaded = true;

            return;
        }
        if (!\defined('MIG_GEO_CORE')) {
            \define('MIG_GEO_CORE', true);
        }
        require_once ExtensionManagementUtility::extPath('mignuti_geo') . 'Resources/Private/Php/Core/load.php';
        self::$loaded = true;
    }
}

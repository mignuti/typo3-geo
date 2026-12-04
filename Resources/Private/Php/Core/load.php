<?php
/**
 * Mignuti GEO – TYPO3 extension mignuti_geo.
 *
 * GENERATED copy of plugins/mignuti-geo/includes/core/load.php (platform-neutral GEO core, shared with the
 * WordPress plugin "Mignuti GEO"). Do not edit here – change the original and run
 * python typo3/tools/sync-geo-core.py
 *
 * @copyright 2026 Mignuti Media, Eduard Ditler, Lahnstein, Germany
 * @license   GPL-2.0-or-later
 */

// Inside WordPress ABSPATH is set; other platforms define MIG_GEO_CORE before loading the core.
if ( ! defined( 'ABSPATH' ) ) {
	defined( 'MIG_GEO_CORE' ) || exit;
}

require_once __DIR__ . '/class-mignuti-geo-text.php';
require_once __DIR__ . '/class-mignuti-geo-bots.php';
require_once __DIR__ . '/class-mignuti-geo-robots.php';
require_once __DIR__ . '/class-mignuti-geo-referrers.php';
require_once __DIR__ . '/class-mignuti-geo-markdown.php';
require_once __DIR__ . '/class-mignuti-geo-llms.php';
require_once __DIR__ . '/class-mignuti-geo-schema.php';
require_once __DIR__ . '/class-mignuti-geo-analyzer.php';

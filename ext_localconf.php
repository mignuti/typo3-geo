<?php

declare(strict_types=1);

defined('TYPO3') or die();

// FormEngine element: GEO traffic light (answer readiness) in the page properties, tab "AI visibility".
$GLOBALS['TYPO3_CONF_VARS']['SYS']['formEngine']['nodeRegistry'][1764892800] = [
    'nodeName' => 'mignutiGeoAnalysis',
    'priority' => 40,
    'class' => \Mignuti\Geo\Form\AnalysisElement::class,
];

// llms.txt / llms-full.txt and fetched page content of the check. File backend: no table. Group "pages": flushed
// together with the frontend caches.
$GLOBALS['TYPO3_CONF_VARS']['SYS']['caching']['cacheConfigurations']['mignuti_geo'] ??= [
    'frontend' => \TYPO3\CMS\Core\Cache\Frontend\VariableFrontend::class,
    'backend' => \TYPO3\CMS\Core\Cache\Backend\FileBackend::class,
    'options' => ['defaultLifetime' => 3600],
    'groups' => ['pages'],
];

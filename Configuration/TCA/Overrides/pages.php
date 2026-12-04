<?php

declare(strict_types=1);

defined('TYPO3') or die();

// Tab "AI visibility" in the page properties: two switches and the GEO traffic light.
$ll = 'LLL:EXT:mignuti_geo/Resources/Private/Language/locallang_db.xlf:';
\TYPO3\CMS\Core\Utility\ExtensionManagementUtility::addTCAcolumns('pages', [
    'tx_mignutigeo_article' => [
        'exclude' => true,
        'label' => $ll . 'pages.tx_mignutigeo_article',
        'description' => $ll . 'pages.tx_mignutigeo_article.description',
        'l10n_mode' => 'exclude',
        'config' => [
            'type' => 'check',
            'renderType' => 'checkboxToggle',
            'default' => 0,
        ],
    ],
    'tx_mignutigeo_exclude' => [
        'exclude' => true,
        'label' => $ll . 'pages.tx_mignutigeo_exclude',
        'description' => $ll . 'pages.tx_mignutigeo_exclude.description',
        'config' => [
            'type' => 'check',
            'renderType' => 'checkboxToggle',
            'default' => 0,
        ],
    ],
    'tx_mignutigeo_analysis' => [
        'exclude' => true,
        'label' => $ll . 'pages.tx_mignutigeo_analysis',
        'config' => [
            'type' => 'none',
            'renderType' => 'mignutiGeoAnalysis',
        ],
    ],
]);
\TYPO3\CMS\Core\Utility\ExtensionManagementUtility::addToAllTCAtypes(
    'pages',
    '--div--;' . $ll . 'pages.tab, tx_mignutigeo_analysis, tx_mignutigeo_article, tx_mignutigeo_exclude',
    '1',
    ''
);

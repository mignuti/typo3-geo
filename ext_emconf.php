<?php

/**
 * Extension Manager configuration for "mignuti_geo".
 */
$EM_CONF['mignuti_geo'] = [
    'title' => 'Mignuti GEO',
    'description' => 'Helps AI search engines and assistants find, understand and quote your site: AI crawler rules in robots.txt (training, AI search and user fetches separately), llms.txt / llms-full.txt, Markdown versions of pages, structured data without duplicates, an answer-readiness traffic light in the page properties and the page module, and privacy-friendly statistics of AI crawler and AI assistant visits (daily totals, no IP, no cookies). No external requests. GEO traffic light, statistics and detail pages of records with a Mignuti SEO + GEO Pro licence key, checked offline.',
    'category' => 'fe',
    'author' => 'Mignuti Media (Eduard Ditler)',
    'author_email' => 'media@mignuti.com',
    'author_company' => 'Mignuti Media',
    'state' => 'stable',
    'version' => '1.2.0',
    'constraints' => [
        'depends' => [
            'typo3' => '12.4.0-14.3.99',
            'php' => '8.1.0-8.5.99',
        ],
        'conflicts' => [],
        'suggests' => [
            'seo' => '12.4.0-14.3.99',
            'mignuti_seo' => '1.1.0-1.99.99',
        ],
    ],
    'autoload' => [
        'psr-4' => ['Mignuti\\Geo\\' => 'Classes/'],
    ],
];

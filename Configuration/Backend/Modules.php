<?php

declare(strict_types=1);

// Web → KI-Sichtbarkeit (with page tree). access "user": admins always, editors when granted in their backend group.
return [
    'web_mignutigeo' => [
        'parent' => 'web',
        'position' => ['after' => 'web_mignutiseo'],
        'access' => 'user',
        'workspaces' => 'live',
        'iconIdentifier' => 'mignuti-geo-module',
        'path' => '/module/web/mignuti-geo',
        'labels' => 'LLL:EXT:mignuti_geo/Resources/Private/Language/locallang_mod.xlf',
        'routes' => [
            '_default' => [
                'target' => \Mignuti\Geo\Controller\ModuleController::class . '::handleRequest',
                'methods' => ['GET', 'POST'],
            ],
        ],
    ],
];

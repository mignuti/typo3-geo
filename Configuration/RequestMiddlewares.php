<?php

declare(strict_types=1);

return [
    'frontend' => [
        // robots.txt / llms.txt / Markdown versions / AI visit statistics. Before static routes (robots.txt of the site
        // configuration is extended after it was built) and before any authentication (Markdown = anonymous visitor).
        'mignuti/geo/endpoints' => [
            'target' => \Mignuti\Geo\Middleware\Endpoints::class,
            'after' => ['typo3/cms-frontend/site'],
            'before' => ['typo3/cms-frontend/static-route-resolver', 'typo3/cms-frontend/backend-user-authentication'],
        ],
        // Signed page fetch of the GEO check (renders hidden pages like a preview).
        'mignuti/geo/preview-access' => [
            'target' => \Mignuti\Geo\Middleware\PreviewAccess::class,
            'after' => ['typo3/cms-frontend/backend-user-authentication'],
            'before' => ['typo3/cms-frontend/page-resolver'],
        ],
    ],
];

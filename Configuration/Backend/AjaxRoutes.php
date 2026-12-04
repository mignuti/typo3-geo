<?php

declare(strict_types=1);

// Backend AJAX routes (CSRF token of the backend user session in the header X-Mignuti-Geo-Token).
return [
    'mignuti_geo_analyze' => [
        'path' => '/mignuti-geo/analyze',
        'target' => \Mignuti\Geo\Controller\AjaxController::class . '::analyzeAction',
        'methods' => ['POST'],
    ],
    'mignuti_geo_box' => [
        'path' => '/mignuti-geo/box',
        'target' => \Mignuti\Geo\Controller\AjaxController::class . '::boxAction',
        'methods' => ['POST'],
    ],
];

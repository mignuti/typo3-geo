<?php

declare(strict_types=1);

namespace Mignuti\Geo;

use Mignuti\Geo\License\License;

/**
 * Central switch for the functions of „Mignuti SEO + GEO Pro“ (epic WORD-166, licence WORD-167). Every Pro function
 * asks here, nowhere else; the answer comes from License (one key for SEO and GEO, checked offline). Without Pro the
 * functions are only switched off – data and settings stay. Free: AI crawler rules (robots.txt), llms.txt,
 * llms-full.txt, Markdown versions, structured data.
 */
final class Feature
{
    /** Detail pages of records (site setting mignutiRecordPages): check, llms.txt, llms-full.txt. Pro. */
    public static function recordPagesEnabled(): bool
    {
        return License::pro();
    }

    /** GEO traffic light: check per page (module list, page properties, page module, command). Pro. */
    public static function trafficLightEnabled(): bool
    {
        return License::pro();
    }

    /** Counting AI crawler visits and visits from AI assistants, and the statistics in the overview. Pro. */
    public static function statsEnabled(): bool
    {
        return License::pro();
    }
}

<?php

declare(strict_types=1);

namespace Mignuti\Geo\Domain;

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Simple HTML of a page assembled from its content element records (header, subheader, bodytext, image alt texts).
 * Used for llms-full.txt (no rendering of every page) and as fallback of the check when the frontend cannot be
 * fetched. $public = true: only what an anonymous visitor sees (published, no access restriction).
 */
final class RecordContent
{
    public static function html(Site $site, int $defaultPageId, int $languageId, bool $public): string
    {
        $now = $GLOBALS['EXEC_TIME'] ?? time();
        $qb = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable('tt_content');
        $qb->getRestrictions()->removeAll();
        $e = $qb->expr();
        $qb->select('*')->from('tt_content')->where(
            $e->eq('pid', $qb->createNamedParameter($defaultPageId, Connection::PARAM_INT)),
            $e->in('sys_language_uid', $qb->createNamedParameter([$languageId, -1], Connection::PARAM_INT_ARRAY)),
            $e->eq('deleted', 0),
            $e->eq('hidden', 0)
        )->orderBy('colPos')->addOrderBy('sorting');
        if ($public) {
            $qb->andWhere(
                $e->lte('starttime', $qb->createNamedParameter($now, Connection::PARAM_INT)),
                $e->or($e->eq('endtime', 0), $e->gt('endtime', $qb->createNamedParameter($now, Connection::PARAM_INT))),
                $e->or($e->eq('fe_group', $qb->createNamedParameter('')), $e->eq('fe_group', $qb->createNamedParameter('0')), $e->eq('fe_group', $qb->createNamedParameter('-1')), $e->isNull('fe_group'))
            );
        }
        if ($GLOBALS['TCA']['tt_content']['ctrl']['versioningWS'] ?? false) {
            $qb->andWhere($e->eq('t3ver_wsid', 0));
        }
        $html = '';
        foreach ($qb->executeQuery()->fetchAllAssociative() as $row) {
            $header = trim((string) ($row['header'] ?? ''));
            $layout = (int) ($row['header_layout'] ?? 0);
            if ($header !== '' && $layout !== 100) {
                $level = $layout >= 1 && $layout <= 6 ? $layout : 2;
                $html .= '<h' . $level . '>' . htmlspecialchars($header) . '</h' . $level . '>';
            }
            if (trim((string) ($row['subheader'] ?? '')) !== '') {
                $html .= '<p>' . htmlspecialchars((string) $row['subheader']) . '</p>';
            }
            $body = (string) ($row['bodytext'] ?? '');
            if ($body !== '' && !str_starts_with(ltrim($body), '<?xml')) {
                $body = self::links($site, $languageId, $body);
                $html .= str_contains($body, '<') ? $body : '<p>' . nl2br(htmlspecialchars($body)) . '</p>';
            }
        }

        return $html;
    }

    /** t3://page links → page URLs; other t3:// links (files, records) keep their text only. */
    private static function links(Site $site, int $languageId, string $html): string
    {
        $html = (string) preg_replace_callback('/href="t3:\/\/page\?uid=(\d+)[^"]*"/i', static function (array $m) use ($site, $languageId): string {
            try {
                return 'href="' . htmlspecialchars((string) $site->getRouter()->generateUri((int) $m[1], ['_language' => $languageId])) . '"';
            } catch (\Throwable) {
                return 'href="#"';
            }
        }, $html);

        return (string) preg_replace('/href="t3:\/\/[^"]*"/i', 'href="#"', $html);
    }
}

<?php

declare(strict_types=1);

namespace Mignuti\Geo\Domain;

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Publicly visible pages of a site for llms.txt / llms-full.txt and the Markdown versions. Visible for an anonymous
 * visitor only: not hidden, not deleted, published (start/end time), no access restriction (or "hide at login"), live
 * workspace. Below a page that is not public nothing is listed (stricter than TYPO3, never too much). Not listed, but
 * walked through: folders and other page types, pages with noindex or "leave out for AI".
 */
final class PageTree
{
    private const WALK_LIMIT = 5000;

    /**
     * @return list<array{uid: int, default: int, pid: int, level: int, top: int, title: string, description: string, navHide: bool, modified: int, author: string, article: bool}>
     */
    public function publicPages(Site $site, int $languageId, Settings $settings, int $limit = 0): array
    {
        $root = $site->getRootPageId();
        $doktypes = $settings->doktypes();
        $hasNoIndex = isset($GLOBALS['TCA']['pages']['columns']['no_index']);
        $fields = ['uid', 'pid', 'title', 'nav_title', 'description', 'doktype', 'nav_hide', 'lastUpdated', 'SYS_LASTCHANGED', 'tstamp', 'author', 'tx_mignutigeo_exclude', 'tx_mignutigeo_article'];
        if ($hasNoIndex) {
            $fields[] = 'no_index';
        }
        $now = $GLOBALS['EXEC_TIME'] ?? time();

        // Default language: structure of the tree.
        $tree = [];
        $queue = [[$root, 0, 0]];
        $first = true;
        $walked = 0;
        while ($queue !== [] && $walked < self::WALK_LIMIT) {
            $batch = \array_slice($queue, 0, 300);
            $queue = \array_slice($queue, 300);
            $meta = [];
            foreach ($batch as [$id, $level, $top]) {
                $meta[$id] = [$level, $top];
            }
            $qb = $this->query($now);
            $qb->select(...$fields)->from('pages')
                ->andWhere(
                    $qb->expr()->in($first ? 'uid' : 'pid', $qb->createNamedParameter(array_keys($meta), Connection::PARAM_INT_ARRAY)),
                    $qb->expr()->eq('sys_language_uid', 0)
                )->orderBy('pid')->addOrderBy('sorting');
            foreach ($qb->executeQuery()->fetchAllAssociative() as $row) {
                $walked++;
                $uid = (int) $row['uid'];
                [$parentLevel, $parentTop] = $first ? [-1, 0] : $meta[(int) $row['pid']];
                $level = $parentLevel + 1;
                $top = $level <= 1 ? $uid : $parentTop;
                $row['_level'] = $level;
                $row['_top'] = $top;
                $tree[$uid] = $row;
                if ((int) $row['doktype'] !== 255) {
                    $queue[] = [$uid, $level, $top];
                }
            }
            $first = false;
        }

        // Translations: only pages with a public translation are listed in that language.
        $translated = [];
        if ($languageId > 0 && $tree !== []) {
            foreach (array_chunk(array_keys($tree), 500) as $chunk) {
                $qb = $this->query($now);
                $qb->select(...array_merge($fields, ['l10n_parent']))->from('pages')->andWhere(
                    $qb->expr()->in('l10n_parent', $qb->createNamedParameter($chunk, Connection::PARAM_INT_ARRAY)),
                    $qb->expr()->eq('sys_language_uid', $qb->createNamedParameter($languageId, Connection::PARAM_INT))
                );
                foreach ($qb->executeQuery()->fetchAllAssociative() as $t) {
                    $translated[(int) $t['l10n_parent']] = $t;
                }
            }
        }

        $out = [];
        foreach ($tree as $uid => $row) {
            $rec = $languageId > 0 ? ($translated[$uid] ?? null) : $row;
            if ($rec === null || !\in_array((int) $row['doktype'], $doktypes, true)) {
                continue;
            }
            if ((int) $row['tx_mignutigeo_exclude'] === 1 || (int) $rec['tx_mignutigeo_exclude'] === 1
                || ($hasNoIndex && ((int) $row['no_index'] === 1 || (int) $rec['no_index'] === 1))) {
                continue;
            }
            $modified = (int) $rec['lastUpdated'] ?: ((int) $rec['SYS_LASTCHANGED'] ?: (int) $rec['tstamp']);
            $out[] = [
                'uid' => (int) $rec['uid'],
                'default' => $uid,
                'pid' => (int) $row['pid'],
                'level' => (int) $row['_level'],
                'top' => (int) $row['_top'],
                'title' => trim((string) $rec['title']) !== '' ? trim((string) $rec['title']) : trim((string) $rec['nav_title']),
                'description' => trim((string) $rec['description']),
                'navHide' => (int) $row['nav_hide'] === 1,
                'modified' => $modified,
                'author' => trim((string) $rec['author']),
                'article' => (int) $row['tx_mignutigeo_article'] === 1,
            ];
            if ($limit > 0 && \count($out) >= $limit) {
                break;
            }
        }

        return $out;
    }

    /** Is one page (default language uid) public and listed? Used for the Markdown version. */
    public function isListed(Site $site, int $defaultUid, int $languageId, Settings $settings): bool
    {
        foreach ($this->publicPages($site, $languageId, $settings) as $p) {
            if ($p['default'] === $defaultUid) {
                return true;
            }
        }

        return false;
    }

    private function query(int $now): QueryBuilder
    {
        $qb = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable('pages');
        $qb->getRestrictions()->removeAll();
        $e = $qb->expr();
        $qb->where(
            $e->eq('deleted', 0),
            $e->eq('hidden', 0),
            $e->lte('starttime', $qb->createNamedParameter($now, Connection::PARAM_INT)),
            $e->or($e->eq('endtime', 0), $e->gt('endtime', $qb->createNamedParameter($now, Connection::PARAM_INT))),
            $e->or(
                $e->eq('fe_group', $qb->createNamedParameter('')),
                $e->eq('fe_group', $qb->createNamedParameter('0')),
                $e->eq('fe_group', $qb->createNamedParameter('-1')),
                $e->isNull('fe_group')
            )
        );
        if ($GLOBALS['TCA']['pages']['ctrl']['versioningWS'] ?? false) {
            $qb->andWhere($e->eq('t3ver_wsid', 0));
        }

        return $qb;
    }
}

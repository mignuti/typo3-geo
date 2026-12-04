<?php

declare(strict_types=1);

namespace Mignuti\Geo\Domain;

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Daily totals of AI crawler visits (kind "bot") and of visitors that came from an AI assistant (kind "ref") per site
 * and path. Nothing about the visitor is stored. Rows older than the retention time are deleted when a new day starts.
 */
final class StatsRepository
{
    public const TABLE = 'tx_mignutigeo_stat';
    /** Paths that do not exist or redirect are counted together here, so random URLs do not fill the table. */
    public const OTHER = '(other)';

    public function count(string $site, string $kind, string $name, string $path, int $retentionDays): void
    {
        $day = (int) date('Ymd');
        $site = substr($site, 0, 64);
        $name = substr($name, 0, 64);
        $path = $path === self::OTHER ? self::OTHER : self::normalizePath($path);
        $conn = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable(self::TABLE);
        $where = ['site' => $site, 'day' => $day, 'kind' => $kind, 'name' => $name, 'path' => $path];
        $qb = $conn->createQueryBuilder();
        $affected = $qb->update(self::TABLE)
            ->set('hits', 'hits + 1', false)
            ->where(
                $qb->expr()->eq('site', $qb->createNamedParameter($site)),
                $qb->expr()->eq('day', $qb->createNamedParameter($day, Connection::PARAM_INT)),
                $qb->expr()->eq('kind', $qb->createNamedParameter($kind)),
                $qb->expr()->eq('name', $qb->createNamedParameter($name)),
                $qb->expr()->eq('path', $qb->createNamedParameter($path))
            )->executeStatement();
        if ($affected > 0) {
            return;
        }
        try {
            $conn->insert(self::TABLE, $where + ['hits' => 1]);
        } catch (\Throwable) {
            // Another request inserted the same row in the meantime (unique key): count once more.
            $conn->executeStatement(
                'UPDATE ' . $conn->quoteIdentifier(self::TABLE) . ' SET hits = hits + 1 WHERE site = ? AND day = ? AND kind = ? AND name = ? AND path = ?',
                [$site, $day, $kind, $name, $path]
            );

            return;
        }
        // First row of the day for this entry: from time to time remove what is older than the retention time.
        if (random_int(1, 50) === 1) {
            $this->purge($retentionDays);
        }
    }

    public function purge(int $retentionDays): int
    {
        $limit = (int) date('Ymd', time() - max(1, $retentionDays) * 86400);

        return GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable(self::TABLE)
            ->executeStatement('DELETE FROM ' . self::TABLE . ' WHERE day < ?', [$limit]);
    }

    /**
     * Totals per name of one kind over the last $days days.
     *
     * @return list<array{name: string, hits: int, days: int, last: int}>
     */
    public function byName(string $site, string $kind, int $days): array
    {
        $qb = $this->select($site, $kind, $days);
        $qb->select('name')->addSelectLiteral('SUM(hits) AS hits', 'COUNT(DISTINCT day) AS days', 'MAX(day) AS last')
            ->groupBy('name')->orderBy('hits', 'DESC');

        return array_map(static fn (array $r): array => ['name' => (string) $r['name'], 'hits' => (int) $r['hits'], 'days' => (int) $r['days'], 'last' => (int) $r['last']],
            $qb->executeQuery()->fetchAllAssociative());
    }

    /** @return list<array{path: string, hits: int}> */
    public function topPaths(string $site, string $kind, int $days, int $limit = 10): array
    {
        $qb = $this->select($site, $kind, $days);
        $qb->select('path')->addSelectLiteral('SUM(hits) AS hits')->groupBy('path')->orderBy('hits', 'DESC')->setMaxResults($limit);

        return array_map(static fn (array $r): array => ['path' => (string) $r['path'], 'hits' => (int) $r['hits']], $qb->executeQuery()->fetchAllAssociative());
    }

    /** @return array<int, int> day (Ymd) → hits */
    public function perDay(string $site, string $kind, int $days): array
    {
        $qb = $this->select($site, $kind, $days);
        $qb->select('day')->addSelectLiteral('SUM(hits) AS hits')->groupBy('day')->orderBy('day');
        $out = [];
        foreach ($qb->executeQuery()->fetchAllAssociative() as $r) {
            $out[(int) $r['day']] = (int) $r['hits'];
        }

        return $out;
    }

    /** @return array<string, array<string, int>> path → name → hits (for the page list) */
    public function perPath(string $site, int $days): array
    {
        $qb = $this->select($site, 'bot', $days);
        $qb->select('path', 'name')->addSelectLiteral('SUM(hits) AS hits')->groupBy('path', 'name');
        $out = [];
        foreach ($qb->executeQuery()->fetchAllAssociative() as $r) {
            $out[(string) $r['path']][(string) $r['name']] = (int) $r['hits'];
        }

        return $out;
    }

    public static function normalizePath(string $path): string
    {
        $path = '/' . ltrim(rawurldecode((string) parse_url($path, \PHP_URL_PATH)), '/');
        if (preg_match('/[\x00-\x1F\x7F]/', $path) || !mb_check_encoding($path, 'UTF-8')) {
            return self::OTHER;
        }

        return mb_substr($path, 0, 190);
    }

    private function select(string $site, string $kind, int $days): \TYPO3\CMS\Core\Database\Query\QueryBuilder
    {
        $qb = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable(self::TABLE);
        $qb->from(self::TABLE)->where(
            $qb->expr()->eq('site', $qb->createNamedParameter($site)),
            $qb->expr()->eq('kind', $qb->createNamedParameter($kind)),
            $qb->expr()->gte('day', $qb->createNamedParameter((int) date('Ymd', time() - max(1, $days - 1) * 86400), Connection::PARAM_INT))
        );

        return $qb;
    }
}

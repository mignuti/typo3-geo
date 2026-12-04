<?php

declare(strict_types=1);

namespace Mignuti\Geo\Analysis;

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Stored GEO traffic light per detail page of a record (one row per URL, key = RecordPages entry id), with title,
 * description and the Markdown of the content area (for llms.txt / llms-full.txt without fetching every page).
 */
final class RecordResultRepository
{
    private const TABLE = 'tx_mignutigeo_record';

    /**
     * @param array<string, mixed> $entry RecordPages entry
     * @param array<string, mixed> $result analyzer result ([] for a fetch error)
     * @param array{title?: string, description?: string, markdown?: string, noindex?: bool, fetchError?: string} $page
     */
    public function save(string $site, array $entry, array $result, string $source, string $state, array $page): void
    {
        $row = [
            'record_key' => (string) $entry['id'],
            'site' => $site,
            'record_source' => (string) $entry['source'],
            'record_table' => (string) $entry['table'],
            'record_uid' => (int) $entry['uid'],
            'detail_page' => (int) $entry['detailPage'],
            'sys_language_uid' => (int) $entry['language'],
            'url' => mb_substr((string) $entry['url'], 0, 2048),
            'title' => mb_substr((string) ($page['title'] ?? ''), 0, 255),
            'description' => (string) ($page['description'] ?? ''),
            'markdown' => (string) ($page['markdown'] ?? ''),
            'noindex' => !empty($page['noindex']) ? 1 : 0,
            'score' => (int) ($result['score'] ?? 0),
            'status' => (string) ($result['status'] ?? 'error'),
            'problems' => (int) ($result['stats']['problems'] ?? 0),
            'improvements' => (int) ($result['stats']['improvements'] ?? 0),
            'words' => (int) ($result['stats']['words'] ?? 0),
            'source' => $source,
            'state' => $state,
            'fetch_error' => mb_substr((string) ($page['fetchError'] ?? ''), 0, 32),
            'checks' => (string) json_encode(['checks' => $result['checks'] ?? [], 'stats' => $result['stats'] ?? []], \JSON_UNESCAPED_UNICODE),
            'analyzed' => time(),
        ];
        $conn = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable(self::TABLE);
        if ($conn->count('uid', self::TABLE, ['record_key' => $row['record_key']]) > 0) {
            $conn->update(self::TABLE, $row, ['record_key' => $row['record_key']]);
        } else {
            $conn->insert(self::TABLE, $row);
        }
    }

    /**
     * @param list<string> $ids
     * @param bool $withMarkdown false: leave the (large) Markdown out
     * @return array<string, array<string, mixed>> entry id → row
     */
    public function forIds(array $ids, bool $withMarkdown = false): array
    {
        $fields = ['uid', 'record_key', 'site', 'record_source', 'record_table', 'record_uid', 'sys_language_uid', 'url', 'title', 'description', 'noindex',
            'score', 'status', 'problems', 'improvements', 'words', 'source', 'state', 'fetch_error', 'checks', 'analyzed'];
        if ($withMarkdown) {
            $fields[] = 'markdown';
        }
        $out = [];
        foreach (array_chunk(array_values(array_unique($ids)), 500) as $chunk) {
            $qb = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable(self::TABLE);
            $rows = $qb->select(...$fields)->from(self::TABLE)
                ->where($qb->expr()->in('record_key', $qb->createNamedParameter($chunk, Connection::PARAM_STR_ARRAY)))
                ->executeQuery()->fetchAllAssociative();
            foreach ($rows as $row) {
                $out[(string) $row['record_key']] = self::decode($row);
            }
        }

        return $out;
    }

    /** Rows of entries that no longer exist (record deleted, URL gone from the sitemap). @param list<string> $keepIds */
    public function prune(string $site, string $source, array $keepIds): int
    {
        $qb = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable(self::TABLE);
        $qb->delete(self::TABLE)->where(
            $qb->expr()->eq('site', $qb->createNamedParameter($site)),
            $qb->expr()->eq('record_source', $qb->createNamedParameter($source))
        );
        if ($keepIds !== []) {
            $qb->andWhere($qb->expr()->notIn('record_key', $qb->createNamedParameter(array_values($keepIds), Connection::PARAM_STR_ARRAY)));
        }

        return (int) $qb->executeStatement();
    }

    /** Rows of sources that are no longer configured. @param list<string> $sourceKeys */
    public function pruneSources(string $site, array $sourceKeys): int
    {
        $qb = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable(self::TABLE);
        $qb->delete(self::TABLE)->where($qb->expr()->eq('site', $qb->createNamedParameter($site)));
        if ($sourceKeys !== []) {
            $qb->andWhere($qb->expr()->notIn('record_source', $qb->createNamedParameter(array_values($sourceKeys), Connection::PARAM_STR_ARRAY)));
        }

        return (int) $qb->executeStatement();
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function decode(array $row): array
    {
        $data = json_decode((string) ($row['checks'] ?? ''), true);
        $row['checks'] = \is_array($data['checks'] ?? null) ? $data['checks'] : [];
        $row['stats'] = \is_array($data['stats'] ?? null) ? $data['stats'] : [];

        return $row;
    }
}

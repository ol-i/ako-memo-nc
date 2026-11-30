<?php

declare(strict_types=1);

namespace OCA\Akomemo\Sync;

use OCP\IDBConnection;

class SyncEntityRepository
{
    private const TABLE = 'akomemo_sync_entities';
    public function __construct(
        private IDBConnection $db,
    ) {}
    /**
     * @return array<string, mixed>|null
     */
    public function findById(string $userId, string $entityId): ?array
    {
        $qb = $this->db->getQueryBuilder();
        $qb->select('*')
            ->from(self::TABLE)
            ->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
            ->andWhere($qb->expr()->eq('id', $qb->createNamedParameter($entityId)));
        $stmt = $qb->executeQuery();
        $row = $stmt->fetch();
        $stmt->closeCursor();
        return $row !== false ? $row : null;
    }
    /**
     * @return array<int, array<string, mixed>>
     */
    public function findSince(
        string $userId,
        int $since,
        ?string $afterId,
        int $limit,
    ): array {
        $qb = $this->db->getQueryBuilder();
        $qb->select('*')
            ->from(self::TABLE)
            ->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)));
        if ($afterId !== null) {
            $qb->andWhere(
                $qb->expr()->orX(
                    $qb->expr()->gt('server_timestamp', $qb->createNamedParameter($since)),
                    $qb->expr()->andX(
                        $qb->expr()->eq('server_timestamp', $qb->createNamedParameter($since)),
                        $qb->expr()->gt('id', $qb->createNamedParameter($afterId))
                    )
                )
            );
        } else {
            $qb->andWhere(
                $qb->expr()->gt('server_timestamp', $qb->createNamedParameter($since))
            );
        }
        $qb->orderBy('server_timestamp', 'ASC')
            ->addOrderBy('id', 'ASC')
            ->setMaxResults($limit);
        $stmt = $qb->executeQuery();
        $rows = $stmt->fetchAll();
        $stmt->closeCursor();
        return $rows;
    }
    /**
     * @param array<string, mixed> $data
     */
    public function insert(array $data): void
    {
        $qb = $this->db->getQueryBuilder();
        $qb->insert(self::TABLE)->values([
            'id' => $qb->createNamedParameter($data['id']),
            'user_id' => $qb->createNamedParameter($data['user_id']),
            'entity_type' => $qb->createNamedParameter($data['entity_type']),
            'data' => $qb->createNamedParameter($data['data']),
            'last_modified' => $qb->createNamedParameter($data['last_modified']),
            'last_modified_by' => $qb->createNamedParameter($data['last_modified_by']),
            'checksum' => $qb->createNamedParameter($data['checksum']),
            'deleted' => $qb->createNamedParameter($data['deleted']),
            'server_timestamp' => $qb->createNamedParameter($data['server_timestamp']),
        ]);
        $qb->executeStatement();
    }
    /**
     * @param array<string, mixed> $data
     */
    public function update(string $userId, string $entityId, array $data): void
    {
        $qb = $this->db->getQueryBuilder();
        $qb->update(self::TABLE)
            ->set('entity_type', $qb->createNamedParameter($data['entity_type']))
            ->set('data', $qb->createNamedParameter($data['data']))
            ->set('last_modified', $qb->createNamedParameter($data['last_modified']))
            ->set('last_modified_by', $qb->createNamedParameter($data['last_modified_by']))
            ->set('checksum', $qb->createNamedParameter($data['checksum']))
            ->set('deleted', $qb->createNamedParameter($data['deleted']))
            ->set('server_timestamp', $qb->createNamedParameter($data['server_timestamp']))
            ->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
            ->andWhere($qb->expr()->eq('id', $qb->createNamedParameter($entityId)));
        $qb->executeStatement();
    }
    public function getMaxServerTimestamp(string $userId): int
    {
        $qb = $this->db->getQueryBuilder();
        $qb->selectAlias($qb->createFunction('MAX(server_timestamp)'), 'max_ts')
            ->from(self::TABLE)
            ->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)));
        $stmt = $qb->executeQuery();
        $row = $stmt->fetch();
        $stmt->closeCursor();
        if ($row === false || !isset($row['max_ts'])) {
            return 0;
        }
        return (int) $row['max_ts'];
    }
}

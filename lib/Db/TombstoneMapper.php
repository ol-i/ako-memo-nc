<?php

declare(strict_types=1);

namespace OCA\Akomemo\Db;

use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @extends QBMapper<Tombstone>
 */
class TombstoneMapper extends QBMapper
{
    public function __construct(IDBConnection $db)
    {
        parent::__construct($db, 'akomemo_tombstones', Tombstone::class);
    }

    /** @return Tombstone[] */
    public function findModifiedSince(string $userId, string $since): array
    {
        $qb = $this->db->getQueryBuilder();
        $qb->select('*')
            ->from($this->getTableName())
            ->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId, IQueryBuilder::PARAM_STR)))
            ->andWhere($qb->expr()->gt('modified_at', $qb->createNamedParameter($since, IQueryBuilder::PARAM_STR)))
            ->orderBy('modified_at', 'ASC');
        return $this->findEntities($qb);
    }

    public function exists(string $userId, string $entityId, string $entityType): bool
    {
        $qb = $this->db->getQueryBuilder();
        $qb->selectAlias($qb->createFunction('COUNT(*)'), 'cnt')
            ->from($this->getTableName())
            ->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId, IQueryBuilder::PARAM_STR)))
            ->andWhere($qb->expr()->eq('entity_id', $qb->createNamedParameter($entityId, IQueryBuilder::PARAM_STR)))
            ->andWhere($qb->expr()->eq('entity_type', $qb->createNamedParameter($entityType, IQueryBuilder::PARAM_STR)));
        $stmt = $qb->executeQuery();
        $row = $stmt->fetch();
        $stmt->closeCursor();
        return ((int)($row['cnt'] ?? 0)) > 0;
    }

    public function create(string $userId, string $entityId, string $entityType, string $now): Tombstone
    {
        $tombstone = new Tombstone();
        $tombstone->setUserId($userId);
        $tombstone->setCreatedAt($now);
        $tombstone->setModifiedAt($now);
        $tombstone->setEntityId($entityId);
        $tombstone->setEntityType($entityType);
        return $this->insert($tombstone);
    }
}

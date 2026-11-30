<?php

declare(strict_types=1);

namespace OCA\Akomemo\Db;

use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @extends QBMapper<FsrsLog>
 */
class FsrsLogMapper extends QBMapper
{
    public function __construct(IDBConnection $db)
    {
        parent::__construct($db, 'akomemo_fsrs_logs', FsrsLog::class);
    }

    public function findByIdAndUser(string $id, string $userId): ?FsrsLog
    {
        $qb = $this->db->getQueryBuilder();
        $qb->select('*')
            ->from($this->getTableName())
            ->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_STR)))
            ->andWhere($qb->expr()->eq('user_id', $qb->createNamedParameter($userId, IQueryBuilder::PARAM_STR)));
        try {
            return $this->findEntity($qb);
        } catch (\OCP\AppFramework\Db\DoesNotExistException $e) {
            return null;
        }
    }

    /** @return FsrsLog[] */
    public function findByUser(string $userId): array
    {
        $qb = $this->db->getQueryBuilder();
        $qb->select('*')
            ->from($this->getTableName())
            ->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId, IQueryBuilder::PARAM_STR)))
            ->orderBy('modified_at', 'DESC');
        return $this->findEntities($qb);
    }

    /** @return FsrsLog[] */
    public function findByRecordAndUser(string $fsrsRecordId, string $userId): array
    {
        $qb = $this->db->getQueryBuilder();
        $qb->select('*')
            ->from($this->getTableName())
            ->where($qb->expr()->eq('fsrs_record_id', $qb->createNamedParameter($fsrsRecordId, IQueryBuilder::PARAM_STR)))
            ->andWhere($qb->expr()->eq('user_id', $qb->createNamedParameter($userId, IQueryBuilder::PARAM_STR)))
            ->orderBy('modified_at', 'DESC');
        return $this->findEntities($qb);
    }

    /** @return FsrsLog[] */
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
}

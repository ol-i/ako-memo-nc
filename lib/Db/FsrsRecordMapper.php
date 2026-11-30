<?php

declare(strict_types=1);

namespace OCA\Akomemo\Db;

use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @extends QBMapper<FsrsRecord>
 */
class FsrsRecordMapper extends QBMapper
{
    public function __construct(IDBConnection $db)
    {
        parent::__construct($db, 'akomemo_fsrs_records', FsrsRecord::class);
    }

    public function findByIdAndUser(string $id, string $userId): ?FsrsRecord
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

    /** @return FsrsRecord[] */
    public function findByUser(string $userId): array
    {
        $qb = $this->db->getQueryBuilder();
        $qb->select('*')
            ->from($this->getTableName())
            ->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId, IQueryBuilder::PARAM_STR)))
            ->orderBy('modified_at', 'DESC');
        return $this->findEntities($qb);
    }

    /** @return FsrsRecord[] */
    public function findByKnowledgeAndUser(string $knowledgeId, string $userId): array
    {
        $qb = $this->db->getQueryBuilder();
        $qb->select('*')
            ->from($this->getTableName())
            ->where($qb->expr()->eq('knowledge_id', $qb->createNamedParameter($knowledgeId, IQueryBuilder::PARAM_STR)))
            ->andWhere($qb->expr()->eq('user_id', $qb->createNamedParameter($userId, IQueryBuilder::PARAM_STR)));
        return $this->findEntities($qb);
    }

    /** @return FsrsRecord[] */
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

    // M:N: FsrsRecord <-> Training

    public function linkTraining(string $recordId, string $trainingId): void
    {
        $qb = $this->db->getQueryBuilder();
        $qb->insert('akomemo_fsrs_record_trainings')->values([
            'fsrs_record_id' => $qb->createNamedParameter($recordId, IQueryBuilder::PARAM_STR),
            'training_id' => $qb->createNamedParameter($trainingId, IQueryBuilder::PARAM_STR),
        ]);
        $qb->executeStatement();
    }

    public function unlinkTraining(string $recordId, string $trainingId): void
    {
        $qb = $this->db->getQueryBuilder();
        $qb->delete('akomemo_fsrs_record_trainings')
            ->where($qb->expr()->eq('fsrs_record_id', $qb->createNamedParameter($recordId, IQueryBuilder::PARAM_STR)))
            ->andWhere($qb->expr()->eq('training_id', $qb->createNamedParameter($trainingId, IQueryBuilder::PARAM_STR)));
        $qb->executeStatement();
    }

    public function unlinkAllTrainings(string $recordId): void
    {
        $qb = $this->db->getQueryBuilder();
        $qb->delete('akomemo_fsrs_record_trainings')
            ->where($qb->expr()->eq('fsrs_record_id', $qb->createNamedParameter($recordId, IQueryBuilder::PARAM_STR)));
        $qb->executeStatement();
    }

    /** @return string[] Training-IDs eines Records */
    public function getTrainingIds(string $recordId): array
    {
        $qb = $this->db->getQueryBuilder();
        $qb->select('training_id')
            ->from('akomemo_fsrs_record_trainings')
            ->where($qb->expr()->eq('fsrs_record_id', $qb->createNamedParameter($recordId, IQueryBuilder::PARAM_STR)));
        $stmt = $qb->executeQuery();
        $ids = array_map(fn(array $row): string => (string)$row['training_id'], $stmt->fetchAll());
        $stmt->closeCursor();
        return $ids;
    }
}

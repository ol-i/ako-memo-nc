<?php

declare(strict_types=1);

namespace OCA\Akomemo\Db;

use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @extends QBMapper<Training>
 */
class TrainingMapper extends QBMapper
{
    public function __construct(IDBConnection $db)
    {
        parent::__construct($db, 'akomemo_trainings', Training::class);
    }

    public function findByIdAndUser(string $id, string $userId): ?Training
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

    /** @return Training[] */
    public function findByUser(string $userId): array
    {
        $qb = $this->db->getQueryBuilder();
        $qb->select('*')
            ->from($this->getTableName())
            ->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId, IQueryBuilder::PARAM_STR)))
            ->orderBy('modified_at', 'DESC');
        return $this->findEntities($qb);
    }

    /** @return Training[] */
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

    // M:N: Training <-> Topic

    public function linkTopic(string $trainingId, string $topicId): void
    {
        $qb = $this->db->getQueryBuilder();
        $qb->insert('akomemo_training_topics')->values([
            'training_id' => $qb->createNamedParameter($trainingId, IQueryBuilder::PARAM_STR),
            'topic_id' => $qb->createNamedParameter($topicId, IQueryBuilder::PARAM_STR),
        ]);
        $qb->executeStatement();
    }

    public function unlinkTopic(string $trainingId, string $topicId): void
    {
        $qb = $this->db->getQueryBuilder();
        $qb->delete('akomemo_training_topics')
            ->where($qb->expr()->eq('training_id', $qb->createNamedParameter($trainingId, IQueryBuilder::PARAM_STR)))
            ->andWhere($qb->expr()->eq('topic_id', $qb->createNamedParameter($topicId, IQueryBuilder::PARAM_STR)));
        $qb->executeStatement();
    }

    public function unlinkAllTopics(string $trainingId): void
    {
        $qb = $this->db->getQueryBuilder();
        $qb->delete('akomemo_training_topics')
            ->where($qb->expr()->eq('training_id', $qb->createNamedParameter($trainingId, IQueryBuilder::PARAM_STR)));
        $qb->executeStatement();
    }

    /** @return string[] Topic-IDs eines Trainings */
    public function getTopicIds(string $trainingId): array
    {
        $qb = $this->db->getQueryBuilder();
        $qb->select('topic_id')
            ->from('akomemo_training_topics')
            ->where($qb->expr()->eq('training_id', $qb->createNamedParameter($trainingId, IQueryBuilder::PARAM_STR)));
        $stmt = $qb->executeQuery();
        $ids = array_map(fn(array $row): string => (string)$row['topic_id'], $stmt->fetchAll());
        $stmt->closeCursor();
        return $ids;
    }

    // M:N: Training <-> Tag

    public function linkTag(string $trainingId, string $tagId): void
    {
        $qb = $this->db->getQueryBuilder();
        $qb->insert('akomemo_training_tags')->values([
            'training_id' => $qb->createNamedParameter($trainingId, IQueryBuilder::PARAM_STR),
            'tag_id' => $qb->createNamedParameter($tagId, IQueryBuilder::PARAM_STR),
        ]);
        $qb->executeStatement();
    }

    public function unlinkTag(string $trainingId, string $tagId): void
    {
        $qb = $this->db->getQueryBuilder();
        $qb->delete('akomemo_training_tags')
            ->where($qb->expr()->eq('training_id', $qb->createNamedParameter($trainingId, IQueryBuilder::PARAM_STR)))
            ->andWhere($qb->expr()->eq('tag_id', $qb->createNamedParameter($tagId, IQueryBuilder::PARAM_STR)));
        $qb->executeStatement();
    }

    public function unlinkAllTags(string $trainingId): void
    {
        $qb = $this->db->getQueryBuilder();
        $qb->delete('akomemo_training_tags')
            ->where($qb->expr()->eq('training_id', $qb->createNamedParameter($trainingId, IQueryBuilder::PARAM_STR)));
        $qb->executeStatement();
    }

    /** @return string[] Tag-IDs eines Trainings */
    public function getTagIds(string $trainingId): array
    {
        $qb = $this->db->getQueryBuilder();
        $qb->select('tag_id')
            ->from('akomemo_training_tags')
            ->where($qb->expr()->eq('training_id', $qb->createNamedParameter($trainingId, IQueryBuilder::PARAM_STR)));
        $stmt = $qb->executeQuery();
        $ids = array_map(fn(array $row): string => (string)$row['tag_id'], $stmt->fetchAll());
        $stmt->closeCursor();
        return $ids;
    }
}

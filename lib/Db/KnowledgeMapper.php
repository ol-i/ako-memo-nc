<?php

declare(strict_types=1);

namespace OCA\Akomemo\Db;

use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @extends QBMapper<Knowledge>
 */
class KnowledgeMapper extends QBMapper
{
    public function __construct(IDBConnection $db)
    {
        parent::__construct($db, 'akomemo_knowledges', Knowledge::class);
    }

    public function findByIdAndUser(string $id, string $userId): ?Knowledge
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

    /** @return Knowledge[] */
    public function findByUser(string $userId): array
    {
        $qb = $this->db->getQueryBuilder();
        $qb->select('*')
            ->from($this->getTableName())
            ->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId, IQueryBuilder::PARAM_STR)))
            ->orderBy('modified_at', 'DESC');
        return $this->findEntities($qb);
    }

    /** @return Knowledge[] */
    public function findByUserAndTopic(string $userId, string $topicId): array
    {
        $qb = $this->db->getQueryBuilder();
        $qb->select('*')
            ->from($this->getTableName())
            ->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId, IQueryBuilder::PARAM_STR)))
            ->andWhere($qb->expr()->eq('topic_id', $qb->createNamedParameter($topicId, IQueryBuilder::PARAM_STR)))
            ->orderBy('modified_at', 'DESC');
        return $this->findEntities($qb);
    }

    /** @return Knowledge[] */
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

    // M:N: Knowledge <-> Tag

    public function linkTag(string $knowledgeId, string $tagId): void
    {
        $qb = $this->db->getQueryBuilder();
        $qb->insert('akomemo_knowledge_tags')->values([
            'knowledge_id' => $qb->createNamedParameter($knowledgeId, IQueryBuilder::PARAM_STR),
            'tag_id' => $qb->createNamedParameter($tagId, IQueryBuilder::PARAM_STR),
        ]);
        $qb->executeStatement();
    }

    public function unlinkTag(string $knowledgeId, string $tagId): void
    {
        $qb = $this->db->getQueryBuilder();
        $qb->delete('akomemo_knowledge_tags')
            ->where($qb->expr()->eq('knowledge_id', $qb->createNamedParameter($knowledgeId, IQueryBuilder::PARAM_STR)))
            ->andWhere($qb->expr()->eq('tag_id', $qb->createNamedParameter($tagId, IQueryBuilder::PARAM_STR)));
        $qb->executeStatement();
    }

    public function unlinkAllTags(string $knowledgeId): void
    {
        $qb = $this->db->getQueryBuilder();
        $qb->delete('akomemo_knowledge_tags')
            ->where($qb->expr()->eq('knowledge_id', $qb->createNamedParameter($knowledgeId, IQueryBuilder::PARAM_STR)));
        $qb->executeStatement();
    }

    /** @return string[] Tag IDs of a knowledge entry */
    public function getTagIds(string $knowledgeId): array
    {
        $qb = $this->db->getQueryBuilder();
        $qb->select('tag_id')
            ->from('akomemo_knowledge_tags')
            ->where($qb->expr()->eq('knowledge_id', $qb->createNamedParameter($knowledgeId, IQueryBuilder::PARAM_STR)));
        $stmt = $qb->executeQuery();
        $ids = array_map(fn(array $row): string => (string)$row['tag_id'], $stmt->fetchAll());
        $stmt->closeCursor();
        return $ids;
    }
}

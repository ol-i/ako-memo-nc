<?php

declare(strict_types=1);

namespace OCA\Akomemo\Service;

use OCA\Akomemo\Db\FsrsLog;
use OCA\Akomemo\Db\FsrsLogMapper;
use OCA\Akomemo\Db\FsrsRecord;
use OCA\Akomemo\Db\FsrsRecordMapper;
use OCA\Akomemo\Db\Knowledge;
use OCA\Akomemo\Db\KnowledgeMapper;
use OCA\Akomemo\Db\LeitnerLog;
use OCA\Akomemo\Db\LeitnerLogMapper;
use OCA\Akomemo\Db\LeitnerRecord;
use OCA\Akomemo\Db\LeitnerRecordMapper;
use OCA\Akomemo\Db\Sm2Log;
use OCA\Akomemo\Db\Sm2LogMapper;
use OCA\Akomemo\Db\Sm2Record;
use OCA\Akomemo\Db\Sm2RecordMapper;
use OCA\Akomemo\Db\Tag;
use OCA\Akomemo\Db\TagMapper;
use OCA\Akomemo\Db\Template;
use OCA\Akomemo\Db\TemplateMapper;
use OCA\Akomemo\Db\TombstoneMapper;
use OCA\Akomemo\Db\Topic;
use OCA\Akomemo\Db\TopicMapper;
use OCA\Akomemo\Db\Training;
use OCA\Akomemo\Db\TrainingMapper;
use OCP\AppFramework\Db\Entity;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Generic CRUD service for all Ako Memo entity types.
 *
 * Responsibilities:
 *  - Delegates CRUD operations to the responsible mapper
 *  - Paginated queries with cursor-based navigation
 *  - Filter parameters (topics, tags, search, exclude, training, due, knowledge_id)
 *  - Creates a tombstone on DELETE (deletion propagation)
 *  - Manages M:N relationships (link/unlink + sync from save payload)
 *  - Enriches knowledge entries with topic and tags
 *  - Embeds knowledge (incl. topic + tags) in record responses so that
 *    training sessions in the web client can display card content
 */
class EntityService
{
    public const ENTITY_TOPIC = 'topic';
    public const ENTITY_TAG = 'tag';
    public const ENTITY_TEMPLATE = 'template';
    public const ENTITY_KNOWLEDGE = 'knowledge';
    public const ENTITY_TRAINING = 'training';
    public const ENTITY_SM2_RECORD = 'sm2_record';
    public const ENTITY_SM2_LOG = 'sm2_log';
    public const ENTITY_FSRS_RECORD = 'fsrs_record';
    public const ENTITY_FSRS_LOG = 'fsrs_log';
    public const ENTITY_LEITNER_RECORD = 'leitner_record';
    public const ENTITY_LEITNER_LOG = 'leitner_log';

    /**
     * Record types with a knowledge relation.
     */
    private const RECORD_TYPES = [
        self::ENTITY_SM2_RECORD,
        self::ENTITY_FSRS_RECORD,
        self::ENTITY_LEITNER_RECORD,
    ];

    private const TABLE_MAP = [
        self::ENTITY_TOPIC => 'akomemo_topics',
        self::ENTITY_TAG => 'akomemo_tags',
        self::ENTITY_TEMPLATE => 'akomemo_templates',
        self::ENTITY_KNOWLEDGE => 'akomemo_knowledges',
        self::ENTITY_TRAINING => 'akomemo_trainings',
        self::ENTITY_SM2_RECORD => 'akomemo_sm2_records',
        self::ENTITY_SM2_LOG => 'akomemo_sm2_logs',
        self::ENTITY_FSRS_RECORD => 'akomemo_fsrs_records',
        self::ENTITY_FSRS_LOG => 'akomemo_fsrs_logs',
        self::ENTITY_LEITNER_RECORD => 'akomemo_leitner_records',
        self::ENTITY_LEITNER_LOG => 'akomemo_leitner_logs',
    ];

    private const RECORD_TRAINING_TABLE_MAP = [
        self::ENTITY_SM2_RECORD => 'akomemo_sm2_record_trainings',
        self::ENTITY_FSRS_RECORD => 'akomemo_fsrs_record_trainings',
        self::ENTITY_LEITNER_RECORD => 'akomemo_leitner_record_trainings',
    ];

    private const RECORD_TRAINING_COLUMN_MAP = [
        self::ENTITY_SM2_RECORD => 'sm2_record_id',
        self::ENTITY_FSRS_RECORD => 'fsrs_record_id',
        self::ENTITY_LEITNER_RECORD => 'leitner_record_id',
    ];

    private const RECORD_DUE_COLUMN_MAP = [
        self::ENTITY_SM2_RECORD => 'next_due',
        self::ENTITY_FSRS_RECORD => 'due',
        self::ENTITY_LEITNER_RECORD => 'next_due',
    ];

    private const DEFAULT_LIMIT = 50;
    private const MAX_LIMIT = 200;

    public function __construct(
        private TopicMapper $topicMapper,
        private TagMapper $tagMapper,
        private TemplateMapper $templateMapper,
        private KnowledgeMapper $knowledgeMapper,
        private TrainingMapper $trainingMapper,
        private Sm2RecordMapper $sm2RecordMapper,
        private Sm2LogMapper $sm2LogMapper,
        private FsrsRecordMapper $fsrsRecordMapper,
        private FsrsLogMapper $fsrsLogMapper,
        private LeitnerRecordMapper $leitnerRecordMapper,
        private LeitnerLogMapper $leitnerLogMapper,
        private TombstoneMapper $tombstoneMapper,
        private IDBConnection $db,
    ) {}

    private function validateType(string $entityType): void
    {
        if (!isset(self::TABLE_MAP[$entityType])) {
            throw new \InvalidArgumentException("Unknown entity type: $entityType");
        }
    }

    private function generateUuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

    private function extractId(mixed $rawId): ?string
    {
        if ($rawId === null) {
            return null;
        }
        if (is_int($rawId)) {
            return (string)$rawId;
        }
        if (is_string($rawId) && $rawId !== '') {
            return $rawId;
        }
        return null;
    }

    public function listPaginated(
        string $userId,
        string $entityType,
        array $filters = [],
        int $limit = self::DEFAULT_LIMIT,
        ?string $cursor = null,
    ): array {
        $this->validateType($entityType);
        $limit = max(1, min($limit, self::MAX_LIMIT));
        $fetchLimit = $limit + 1;
        $table = self::TABLE_MAP[$entityType];

        $qb = $this->db->getQueryBuilder();
        $qb->select('t.*')
            ->from($table, 't')
            ->where($qb->expr()->eq('t.user_id', $qb->createNamedParameter($userId)))
            ->orderBy('t.modified_at', 'DESC')
            ->addOrderBy('t.id', 'ASC')
            ->setMaxResults($fetchLimit);

        if ($cursor !== null) {
            $parts = explode('|', $cursor, 2);
            if (count($parts) === 2) {
                [$cursorModifiedAt, $cursorId] = $parts;
                $qb->andWhere(
                    $qb->expr()->orX(
                        $qb->expr()->lt('t.modified_at', $qb->createNamedParameter($cursorModifiedAt)),
                        $qb->expr()->andX(
                            $qb->expr()->eq('t.modified_at', $qb->createNamedParameter($cursorModifiedAt)),
                            $qb->expr()->gt('t.id', $qb->createNamedParameter($cursorId))
                        )
                    )
                );
            }
        }

        if ($entityType === self::ENTITY_KNOWLEDGE) {
            $this->applyKnowledgeFilters($qb, $filters);
        } elseif (isset(self::RECORD_TRAINING_TABLE_MAP[$entityType])) {
            $this->applyRecordFilters($qb, $entityType, $filters);
        }

        $stmt = $qb->executeQuery();
        $rows = $stmt->fetchAll();
        $stmt->closeCursor();

        $hasMore = count($rows) > $limit;
        if ($hasMore) {
            array_pop($rows);
        }

        $entities = $this->enrichEntities($userId, $entityType, $rows);

        $nextCursor = null;
        if ($hasMore && count($rows) > 0) {
            $lastRow = $rows[count($rows) - 1];
            $nextCursor = ($lastRow['modified_at'] ?? '') . '|' . ($lastRow['id'] ?? '');
        }

        return [
            'entities' => $entities,
            'has_more' => $hasMore,
            'next_cursor' => $nextCursor,
        ];
    }

    private function enrichEntities(string $userId, string $entityType, array $rows): array
    {
        if (empty($rows)) {
            return [];
        }

        if ($entityType === self::ENTITY_KNOWLEDGE) {
            $map = $this->enrichKnowledgeRows($userId, $rows);
            return array_map(fn(array $row): array => $map[(string)$row['id']], $rows);
        }

        if (in_array($entityType, self::RECORD_TYPES, true)) {
            $knowledgeRows = $this->fetchKnowledgeRowsForRecords($userId, $rows);
            $knowledgeMap = $knowledgeRows === []
                ? []
                : $this->enrichKnowledgeRows($userId, $knowledgeRows);

            return array_map(function (array $row) use ($entityType, $knowledgeMap): array {
                $entity = $this->rowToEntity($entityType, $row)->jsonSerialize();
                $entity['knowledge'] = $knowledgeMap[(string)($row['knowledge_id'] ?? '')] ?? null;
                return $entity;
            }, $rows);
        }

        return array_map(
            fn(array $row): array => $this->rowToEntity($entityType, $row)->jsonSerialize(),
            $rows
        );
    }

    private function enrichKnowledgeRows(string $userId, array $rows): array
    {
        $knowledgeIds = array_map(fn(array $r): string => (string)$r['id'], $rows);
        $topicIds = array_unique(array_filter(
            array_map(fn(array $r): string => (string)($r['topic_id'] ?? ''), $rows)
        ));

        $topicsMap = [];
        if (!empty($topicIds)) {
            $qb = $this->db->getQueryBuilder();
            $qb->select('*')
                ->from('akomemo_topics', 'tp')
                ->where($qb->expr()->in('tp.id', $qb->createNamedParameter($topicIds, IQueryBuilder::PARAM_STR_ARRAY)));
            $stmt = $qb->executeQuery();
            foreach ($stmt->fetchAll() as $topicRow) {
                $topicsMap[(string)$topicRow['id']] = $topicRow;
            }
            $stmt->closeCursor();
        }

        $tagsByKnowledge = [];
        if (!empty($knowledgeIds)) {
            $qb = $this->db->getQueryBuilder();
            $qb->select('kt.knowledge_id', 'tg.id', 'tg.label', 'tg.attributes')
                ->from('akomemo_knowledge_tags', 'kt')
                ->innerJoin('kt', 'akomemo_tags', 'tg', $qb->expr()->eq('kt.tag_id', 'tg.id'))
                ->where($qb->expr()->in('kt.knowledge_id', $qb->createNamedParameter($knowledgeIds, IQueryBuilder::PARAM_STR_ARRAY)));
            $stmt = $qb->executeQuery();
            foreach ($stmt->fetchAll() as $tagRow) {
                $kid = (string)$tagRow['knowledge_id'];
                $tagsByKnowledge[$kid][] = [
                    'id' => (string)$tagRow['id'],
                    'label' => (string)$tagRow['label'],
                    'attributes' => (string)$tagRow['attributes'],
                ];
            }
            $stmt->closeCursor();
        }

        $map = [];
        foreach ($rows as $row) {
            $entity = $this->rowToEntity(self::ENTITY_KNOWLEDGE, $row)->jsonSerialize();
            $kid = (string)$row['id'];
            $topicId = (string)($row['topic_id'] ?? '');

            if (isset($topicsMap[$topicId])) {
                $entity['topic'] = [
                    'id' => (string)$topicsMap[$topicId]['id'],
                    'label' => (string)$topicsMap[$topicId]['label'],
                    'attributes' => (string)$topicsMap[$topicId]['attributes'],
                ];
            } else {
                $entity['topic'] = ['id' => $topicId, 'label' => '', 'attributes' => '{}'];
            }

            $entity['tags'] = $tagsByKnowledge[$kid] ?? [];
            $map[$kid] = $entity;
        }

        return $map;
    }

    private function fetchKnowledgeRowsForRecords(string $userId, array $rows): array
    {
        $knowledgeIds = array_unique(array_filter(
            array_map(fn(array $r): string => (string)($r['knowledge_id'] ?? ''), $rows)
        ));

        if ($knowledgeIds === []) {
            return [];
        }

        $qb = $this->db->getQueryBuilder();
        $qb->select('*')
            ->from('akomemo_knowledges', 'k')
            ->where($qb->expr()->eq('k.user_id', $qb->createNamedParameter($userId)))
            ->andWhere($qb->expr()->in('k.id', $qb->createNamedParameter($knowledgeIds, IQueryBuilder::PARAM_STR_ARRAY)));
        $stmt = $qb->executeQuery();
        $knowledgeRows = $stmt->fetchAll();
        $stmt->closeCursor();

        return $knowledgeRows;
    }

    private function applyKnowledgeFilters(IQueryBuilder $qb, array $filters): void
    {
        if (!empty($filters['topics'])) {
            $topicIds = $this->parseIdList($filters['topics']);
            if (!empty($topicIds)) {
                $qb->andWhere(
                    $qb->expr()->in('t.topic_id', $qb->createNamedParameter($topicIds, IQueryBuilder::PARAM_STR_ARRAY))
                );
            }
        }

        if (!empty($filters['tags'])) {
            $tagIds = $this->parseIdList($filters['tags']);
            if (!empty($tagIds)) {
                $qb->innerJoin(
                    't',
                    'akomemo_knowledge_tags',
                    'kt',
                    $qb->expr()->eq('t.id', 'kt.knowledge_id')
                );
                $qb->andWhere(
                    $qb->expr()->in('kt.tag_id', $qb->createNamedParameter($tagIds, IQueryBuilder::PARAM_STR_ARRAY))
                );
                $qb->groupBy('t.id');
            }
        }

        if (!empty($filters['exclude'])) {
            $excludeIds = $this->parseIdList($filters['exclude']);
            if (!empty($excludeIds)) {
                $qb->andWhere(
                    $qb->expr()->notIn('t.id', $qb->createNamedParameter($excludeIds, IQueryBuilder::PARAM_STR_ARRAY))
                );
            }
        }

        if (!empty($filters['search'])) {
            $search = '%' . trim((string)$filters['search']) . '%';
            $qb->andWhere(
                $qb->expr()->orX(
                    $qb->expr()->iLike('t.title', $qb->createNamedParameter($search)),
                    $qb->expr()->iLike('t.side_a', $qb->createNamedParameter($search)),
                    $qb->expr()->iLike('t.side_b', $qb->createNamedParameter($search))
                )
            );
        }

        if (!empty($filters['training'])) {
            $trainingId = (string)$filters['training'];
            $linkedKnowledgeIds = $this->getLinkedKnowledgeIds($trainingId);
            if (!empty($linkedKnowledgeIds)) {
                $qb->andWhere(
                    $qb->expr()->notIn('t.id', $qb->createNamedParameter($linkedKnowledgeIds, IQueryBuilder::PARAM_STR_ARRAY))
                );
            }
        }
    }

    private function getLinkedKnowledgeIds(string $trainingId): array
    {
        $knowledgeIds = [];

        foreach (self::RECORD_TRAINING_TABLE_MAP as $recordType => $junctionTable) {
            $recordColumn = self::RECORD_TRAINING_COLUMN_MAP[$recordType];
            $recordTable = self::TABLE_MAP[$recordType];

            $qb = $this->db->getQueryBuilder();
            $qb->select('r.knowledge_id')
                ->from($recordTable, 'r')
                ->innerJoin('r', $junctionTable, 'rt', $qb->expr()->eq('r.id', "rt.$recordColumn"))
                ->where($qb->expr()->eq('rt.training_id', $qb->createNamedParameter($trainingId)));
            $stmt = $qb->executeQuery();
            foreach ($stmt->fetchAll() as $row) {
                $knowledgeIds[] = (string)$row['knowledge_id'];
            }
            $stmt->closeCursor();
        }

        return array_unique($knowledgeIds);
    }

    private function applyRecordFilters(IQueryBuilder $qb, string $entityType, array $filters): void
    {
        if (!empty($filters['training_id'])) {
            $junctionTable = self::RECORD_TRAINING_TABLE_MAP[$entityType] ?? null;
            $recordColumn = self::RECORD_TRAINING_COLUMN_MAP[$entityType] ?? null;

            if ($junctionTable && $recordColumn) {
                $qb->innerJoin('t', $junctionTable, 'rt', $qb->expr()->eq('t.id', "rt.$recordColumn"));
                $qb->andWhere(
                    $qb->expr()->eq('rt.training_id', $qb->createNamedParameter((string)$filters['training_id']))
                );
            }
        }

        if (!empty($filters['due'])) {
            $dueColumn = self::RECORD_DUE_COLUMN_MAP[$entityType] ?? null;
            if ($dueColumn) {
                $qb->andWhere(
                    $qb->expr()->lte("t.$dueColumn", $qb->createNamedParameter((string)$filters['due']))
                );
            }
        }

        if (!empty($filters['knowledge_id'])) {
            $qb->andWhere(
                $qb->expr()->eq('t.knowledge_id', $qb->createNamedParameter((string)$filters['knowledge_id']))
            );
        }

        if (isset($filters['mode'])) {
            $qb->andWhere(
                $qb->expr()->eq('t.mode', $qb->createNamedParameter((int)$filters['mode'], IQueryBuilder::PARAM_INT))
            );
        }

        if ($entityType === self::ENTITY_LEITNER_RECORD && !empty($filters['boxes'])) {
            $boxes = $this->parseIntList($filters['boxes']);
            if (!empty($boxes)) {
                $qb->andWhere(
                    $qb->expr()->in('t.box_no', $qb->createNamedParameter($boxes, IQueryBuilder::PARAM_INT_ARRAY))
                );
            }
        }
    }

    private function parseIdList(mixed $value): array
    {
        if (is_array($value)) {
            return array_filter(array_map('trim', $value));
        }
        if (!is_string($value)) {
            return [];
        }
        return array_filter(array_map('trim', explode(',', $value)));
    }

    private function parseIntList(mixed $value): array
    {
        $items = is_array($value) ? $value : explode(',', (string)$value);
        return array_values(array_filter(array_map('intval', $items), fn($v) => $v > 0));
    }

    private function rowToEntity(string $entityType, array $row): Entity
    {
        return match ($entityType) {
            self::ENTITY_TOPIC => Topic::fromRow($row),
            self::ENTITY_TAG => Tag::fromRow($row),
            self::ENTITY_TEMPLATE => Template::fromRow($row),
            self::ENTITY_KNOWLEDGE => Knowledge::fromRow($row),
            self::ENTITY_TRAINING => Training::fromRow($row),
            self::ENTITY_SM2_RECORD => Sm2Record::fromRow($row),
            self::ENTITY_SM2_LOG => Sm2Log::fromRow($row),
            self::ENTITY_FSRS_RECORD => FsrsRecord::fromRow($row),
            self::ENTITY_FSRS_LOG => FsrsLog::fromRow($row),
            self::ENTITY_LEITNER_RECORD => LeitnerRecord::fromRow($row),
            self::ENTITY_LEITNER_LOG => LeitnerLog::fromRow($row),
            default => throw new \InvalidArgumentException("Unknown entity type: $entityType"),
        };
    }

    public function list(string $userId, string $entityType): array
    {
        return match ($entityType) {
            self::ENTITY_TOPIC => $this->topicMapper->findByUser($userId),
            self::ENTITY_TAG => $this->tagMapper->findByUser($userId),
            self::ENTITY_TEMPLATE => $this->templateMapper->findByUser($userId),
            self::ENTITY_KNOWLEDGE => $this->knowledgeMapper->findByUser($userId),
            self::ENTITY_TRAINING => $this->trainingMapper->findByUser($userId),
            self::ENTITY_SM2_RECORD => $this->sm2RecordMapper->findByUser($userId),
            self::ENTITY_SM2_LOG => $this->sm2LogMapper->findByUser($userId),
            self::ENTITY_FSRS_RECORD => $this->fsrsRecordMapper->findByUser($userId),
            self::ENTITY_FSRS_LOG => $this->fsrsLogMapper->findByUser($userId),
            self::ENTITY_LEITNER_RECORD => $this->leitnerRecordMapper->findByUser($userId),
            self::ENTITY_LEITNER_LOG => $this->leitnerLogMapper->findByUser($userId),
            default => throw new \InvalidArgumentException("Unknown entity type: $entityType"),
        };
    }

    public function get(string $userId, string $entityType, string $id): ?Entity
    {
        $this->validateType($entityType);
        return match ($entityType) {
            self::ENTITY_TOPIC => $this->topicMapper->findByIdAndUser($id, $userId),
            self::ENTITY_TAG => $this->tagMapper->findByIdAndUser($id, $userId),
            self::ENTITY_TEMPLATE => $this->templateMapper->findByIdAndUser($id, $userId),
            self::ENTITY_KNOWLEDGE => $this->knowledgeMapper->findByIdAndUser($id, $userId),
            self::ENTITY_TRAINING => $this->trainingMapper->findByIdAndUser($id, $userId),
            self::ENTITY_SM2_RECORD => $this->sm2RecordMapper->findByIdAndUser($id, $userId),
            self::ENTITY_SM2_LOG => $this->sm2LogMapper->findByIdAndUser($id, $userId),
            self::ENTITY_FSRS_RECORD => $this->fsrsRecordMapper->findByIdAndUser($id, $userId),
            self::ENTITY_FSRS_LOG => $this->fsrsLogMapper->findByIdAndUser($id, $userId),
            self::ENTITY_LEITNER_RECORD => $this->leitnerRecordMapper->findByIdAndUser($id, $userId),
            self::ENTITY_LEITNER_LOG => $this->leitnerLogMapper->findByIdAndUser($id, $userId),
            default => throw new \InvalidArgumentException("Unknown entity type: $entityType"),
        };
    }

    public function getEnriched(string $userId, string $entityType, string $id): ?array
    {
        $this->validateType($entityType);
        $entity = $this->get($userId, $entityType, $id);
        if ($entity === null) {
            return null;
        }

        $data = $entity->jsonSerialize();

        if ($entityType === self::ENTITY_KNOWLEDGE) {
            $data['topic'] = $this->embedTopic($userId, (string)($data['topic_id'] ?? ''));
            $data['tags'] = $this->embedTags($userId, $this->knowledgeMapper->getTagIds($id));
        } elseif ($entityType === self::ENTITY_TRAINING) {
            $topics = [];
            foreach ($this->trainingMapper->getTopicIds($id) as $topicId) {
                $topics[] = $this->embedTopic($userId, $topicId);
            }
            $data['topics'] = $topics;
            $data['tags'] = $this->embedTags($userId, $this->trainingMapper->getTagIds($id));
            $data['sm2Records'] = $this->embedRecords($userId, $id, self::ENTITY_SM2_RECORD);
            $data['fsrsRecords'] = $this->embedRecords($userId, $id, self::ENTITY_FSRS_RECORD);
            $data['leitnerRecords'] = $this->embedRecords($userId, $id, self::ENTITY_LEITNER_RECORD);
        } elseif (in_array($entityType, self::RECORD_TYPES, true)) {
            $data['knowledge'] = $this->embedKnowledge($userId, (string)($data['knowledge_id'] ?? ''));
        }

        return $data;
    }

    private function embedTopic(string $userId, string $topicId): array
    {
        if ($topicId === '') {
            return ['id' => '', 'label' => '', 'attributes' => '{}'];
        }
        $topic = $this->topicMapper->findByIdAndUser($topicId, $userId);
        if ($topic === null) {
            return ['id' => $topicId, 'label' => '', 'attributes' => '{}'];
        }
        return [
            'id' => (string)$topic->getId(),
            'label' => (string)$topic->getLabel(),
            'attributes' => (string)$topic->getAttributes(),
        ];
    }

    private function embedTags(string $userId, array $tagIds): array
    {
        $tags = [];
        foreach ($tagIds as $tagId) {
            $tag = $this->tagMapper->findByIdAndUser($tagId, $userId);
            if ($tag === null) {
                continue;
            }
            $tags[] = [
                'id' => (string)$tag->getId(),
                'label' => (string)$tag->getLabel(),
                'attributes' => (string)$tag->getAttributes(),
            ];
        }
        return $tags;
    }

    private function embedKnowledge(string $userId, string $knowledgeId): ?array
    {
        if ($knowledgeId === '') {
            return null;
        }
        $knowledge = $this->knowledgeMapper->findByIdAndUser($knowledgeId, $userId);
        if ($knowledge === null) {
            return null;
        }

        $data = $knowledge->jsonSerialize();
        $data['topic'] = $this->embedTopic($userId, (string)($data['topic_id'] ?? ''));
        $data['tags'] = $this->embedTags($userId, $this->knowledgeMapper->getTagIds($knowledgeId));
        return $data;
    }

    private function embedRecords(string $userId, string $trainingId, string $recordType): array
    {
        [$junction, $column] = match ($recordType) {
            self::ENTITY_SM2_RECORD => ['akomemo_sm2_record_trainings', 'sm2_record_id'],
            self::ENTITY_FSRS_RECORD => ['akomemo_fsrs_record_trainings', 'fsrs_record_id'],
            self::ENTITY_LEITNER_RECORD => ['akomemo_leitner_record_trainings', 'leitner_record_id'],
            default => throw new \InvalidArgumentException("Unknown record type: $recordType"),
        };

        $qb = $this->db->getQueryBuilder();
        $qb->select($column)
            ->from($junction)
            ->where($qb->expr()->eq('training_id', $qb->createNamedParameter($trainingId, IQueryBuilder::PARAM_STR)));
        $stmt = $qb->executeQuery();
        $recordIds = array_map(fn(array $row): string => (string)$row[$column], $stmt->fetchAll());
        $stmt->closeCursor();

        $records = [];
        foreach ($recordIds as $recordId) {
            $record = match ($recordType) {
                self::ENTITY_SM2_RECORD => $this->sm2RecordMapper->findByIdAndUser($recordId, $userId),
                self::ENTITY_FSRS_RECORD => $this->fsrsRecordMapper->findByIdAndUser($recordId, $userId),
                self::ENTITY_LEITNER_RECORD => $this->leitnerRecordMapper->findByIdAndUser($recordId, $userId),
                default => null,
            };
            if ($record === null) {
                continue;
            }
            $data = $record->jsonSerialize();
            $data['knowledge'] = $this->embedKnowledge($userId, (string)($data['knowledge_id'] ?? ''));
            $records[] = $data;
        }

        return $records;
    }

    /**
     * Create or update an entity (upsert semantics).
     *
     * @param array<string, mixed> $data Fields to set
     */
    public function save(string $userId, string $entityType, array $data): Entity
    {
        $this->validateType($entityType);
        $now = (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM);

        $id = $this->extractId($data['id'] ?? null);
        $entity = ($id !== null)
            ? $this->get($userId, $entityType, $id)
            : null;

        $isNew = ($entity === null);

        if ($isNew) {
            $entity = $this->createEntity($entityType);
            $entity->setId($id ?? $this->generateUuid());
            $entity->setCreatedAt($now);
        }

        $this->hydrateEntity($entity, $data);
        $entity->setUserId($userId);
        $entity->setModifiedAt($now);

        $saved = $isNew
            ? $this->insert($entityType, $entity)
            : $this->update($entityType, $entity);

        $savedId = (string)$saved->getId();

        if ($entityType === self::ENTITY_KNOWLEDGE && array_key_exists('tagIds', $data)) {
            $this->syncKnowledgeTags($savedId, $data['tagIds']);
        }

        if (
            $entityType === self::ENTITY_TRAINING
            && (array_key_exists('topicIds', $data) || array_key_exists('tagIds', $data))
        ) {
            $this->syncTrainingRelations($savedId, $data['topicIds'] ?? [], $data['tagIds'] ?? []);
        }

        if (isset(self::RECORD_TRAINING_TABLE_MAP[$entityType]) && array_key_exists('trainingIds', $data)) {
            $this->syncRecordTrainings($entityType, $savedId, $data['trainingIds']);
        }

        return $saved;
    }

    /**
     * Create or update an entity from sync data.
     *
     * Unlike save(), modified_at is taken from the sync data
     * (not set to now) so that sync detection works correctly.
     *
     * @param array<string, mixed> $data Sync data with optional modified_at
     */
    public function saveFromSync(string $userId, string $entityType, array $data): Entity
    {
        $this->validateType($entityType);

        $id = $this->extractId($data['id'] ?? null);
        if ($id === null) {
            throw new \InvalidArgumentException('Sync entity must have an id');
        }

        $entity = $this->get($userId, $entityType, $id);
        $isNew = ($entity === null);

        if ($isNew) {
            $entity = $this->createEntity($entityType);
            $entity->setId($id);
            $createdAt = $data['createdAt'] ?? $data['created_at'] ?? (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM);
            $entity->setCreatedAt($createdAt);
        }

        $this->hydrateEntity($entity, $data);
        $entity->setUserId($userId);

        // Take over modified_at from sync data (for sync detection)
        $modifiedAt = $data['modifiedAt'] ?? $data['modified_at'] ?? (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM);
        $entity->setModifiedAt($modifiedAt);

        $saved = $isNew
            ? $this->insert($entityType, $entity)
            : $this->update($entityType, $entity);

        $savedId = (string)$saved->getId();

        // Synchronize M:N relations
        if ($entityType === self::ENTITY_KNOWLEDGE && array_key_exists('tagIds', $data)) {
            $this->syncKnowledgeTags($savedId, $data['tagIds']);
        }

        if (
            $entityType === self::ENTITY_TRAINING
            && (array_key_exists('topicIds', $data) || array_key_exists('tagIds', $data))
        ) {
            $this->syncTrainingRelations($savedId, $data['topicIds'] ?? [], $data['tagIds'] ?? []);
        }

        if (isset(self::RECORD_TRAINING_TABLE_MAP[$entityType]) && array_key_exists('trainingIds', $data)) {
            $this->syncRecordTrainings($entityType, $savedId, $data['trainingIds']);
        }

        return $saved;
    }

    private function syncKnowledgeTags(string $knowledgeId, mixed $tagIds): void
    {
        $this->knowledgeMapper->unlinkAllTags($knowledgeId);
        foreach ($this->parseIdList($tagIds) as $tagId) {
            $this->knowledgeMapper->linkTag($knowledgeId, (string)$tagId);
        }
    }

    private function syncTrainingRelations(string $trainingId, mixed $topicIds, mixed $tagIds): void
    {
        $this->trainingMapper->unlinkAllTopics($trainingId);
        foreach ($this->parseIdList($topicIds) as $topicId) {
            $this->trainingMapper->linkTopic($trainingId, (string)$topicId);
        }

        $this->trainingMapper->unlinkAllTags($trainingId);
        foreach ($this->parseIdList($tagIds) as $tagId) {
            $this->trainingMapper->linkTag($trainingId, (string)$tagId);
        }
    }

    private function syncRecordTrainings(string $entityType, string $recordId, mixed $trainingIds): void
    {
        match ($entityType) {
            self::ENTITY_SM2_RECORD => $this->sm2RecordMapper->unlinkAllTrainings($recordId),
            self::ENTITY_FSRS_RECORD => $this->fsrsRecordMapper->unlinkAllTrainings($recordId),
            self::ENTITY_LEITNER_RECORD => $this->leitnerRecordMapper->unlinkAllTrainings($recordId),
            default => null,
        };

        foreach ($this->parseIdList($trainingIds) as $trainingId) {
            match ($entityType) {
                self::ENTITY_SM2_RECORD => $this->sm2RecordMapper->linkTraining($recordId, (string)$trainingId),
                self::ENTITY_FSRS_RECORD => $this->fsrsRecordMapper->linkTraining($recordId, (string)$trainingId),
                self::ENTITY_LEITNER_RECORD => $this->leitnerRecordMapper->linkTraining($recordId, (string)$trainingId),
                default => null,
            };
        }
    }

    public function delete(string $userId, string $entityType, string $id): void
    {
        $this->validateType($entityType);
        $entity = $this->get($userId, $entityType, $id);
        if ($entity === null) {
            return;
        }

        $this->deleteEntity($entityType, $entity);
        $this->tombstoneMapper->create($userId, $id, $entityType, (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM));
    }

    public function link(string $userId, string $entityType, string $id, string $relatedType, string $relatedId): void
    {
        $entity = $this->get($userId, $entityType, $id);
        if ($entity === null) {
            throw new \RuntimeException("Entity not found: $entityType/$id");
        }

        match (true) {
            $entityType === self::ENTITY_KNOWLEDGE && $relatedType === self::ENTITY_TAG
            => $this->knowledgeMapper->linkTag($id, $relatedId),
            $entityType === self::ENTITY_TRAINING && $relatedType === self::ENTITY_TOPIC
            => $this->trainingMapper->linkTopic($id, $relatedId),
            $entityType === self::ENTITY_TRAINING && $relatedType === self::ENTITY_TAG
            => $this->trainingMapper->linkTag($id, $relatedId),
            $entityType === self::ENTITY_SM2_RECORD && $relatedType === self::ENTITY_TRAINING
            => $this->sm2RecordMapper->linkTraining($id, $relatedId),
            $entityType === self::ENTITY_FSRS_RECORD && $relatedType === self::ENTITY_TRAINING
            => $this->fsrsRecordMapper->linkTraining($id, $relatedId),
            $entityType === self::ENTITY_LEITNER_RECORD && $relatedType === self::ENTITY_TRAINING
            => $this->leitnerRecordMapper->linkTraining($id, $relatedId),
            default => throw new \InvalidArgumentException("Unsupported link: $entityType -> $relatedType"),
        };
    }

    public function unlink(string $userId, string $entityType, string $id, string $relatedType, string $relatedId): void
    {
        $entity = $this->get($userId, $entityType, $id);
        if ($entity === null) {
            throw new \RuntimeException("Entity not found: $entityType/$id");
        }

        match (true) {
            $entityType === self::ENTITY_KNOWLEDGE && $relatedType === self::ENTITY_TAG
            => $this->knowledgeMapper->unlinkTag($id, $relatedId),
            $entityType === self::ENTITY_TRAINING && $relatedType === self::ENTITY_TOPIC
            => $this->trainingMapper->unlinkTopic($id, $relatedId),
            $entityType === self::ENTITY_TRAINING && $relatedType === self::ENTITY_TAG
            => $this->trainingMapper->unlinkTag($id, $relatedId),
            $entityType === self::ENTITY_SM2_RECORD && $relatedType === self::ENTITY_TRAINING
            => $this->sm2RecordMapper->unlinkTraining($id, $relatedId),
            $entityType === self::ENTITY_FSRS_RECORD && $relatedType === self::ENTITY_TRAINING
            => $this->fsrsRecordMapper->unlinkTraining($id, $relatedId),
            $entityType === self::ENTITY_LEITNER_RECORD && $relatedType === self::ENTITY_TRAINING
            => $this->leitnerRecordMapper->unlinkTraining($id, $relatedId),
            default => throw new \InvalidArgumentException("Unsupported unlink: $entityType -> $relatedType"),
        };
    }

    public function unlinkAll(string $userId, string $entityType, string $id): void
    {
        match ($entityType) {
            self::ENTITY_KNOWLEDGE => $this->knowledgeMapper->unlinkAllTags($id),
            self::ENTITY_TRAINING => (function () use ($id): void {
                $this->trainingMapper->unlinkAllTopics($id);
                $this->trainingMapper->unlinkAllTags($id);
            })(),
            self::ENTITY_SM2_RECORD => $this->sm2RecordMapper->unlinkAllTrainings($id),
            self::ENTITY_FSRS_RECORD => $this->fsrsRecordMapper->unlinkAllTrainings($id),
            self::ENTITY_LEITNER_RECORD => $this->leitnerRecordMapper->unlinkAllTrainings($id),
            default => null,
        };
    }

    private function createEntity(string $entityType): Entity
    {
        return match ($entityType) {
            self::ENTITY_TOPIC => new Topic(),
            self::ENTITY_TAG => new Tag(),
            self::ENTITY_TEMPLATE => new Template(),
            self::ENTITY_KNOWLEDGE => new Knowledge(),
            self::ENTITY_TRAINING => new Training(),
            self::ENTITY_SM2_RECORD => new Sm2Record(),
            self::ENTITY_SM2_LOG => new Sm2Log(),
            self::ENTITY_FSRS_RECORD => new FsrsRecord(),
            self::ENTITY_FSRS_LOG => new FsrsLog(),
            self::ENTITY_LEITNER_RECORD => new LeitnerRecord(),
            self::ENTITY_LEITNER_LOG => new LeitnerLog(),
            default => throw new \InvalidArgumentException("Unknown entity type: $entityType"),
        };
    }

    private function insert(string $entityType, Entity $entity): Entity
    {
        return match ($entityType) {
            self::ENTITY_TOPIC => $this->topicMapper->insert($entity),
            self::ENTITY_TAG => $this->tagMapper->insert($entity),
            self::ENTITY_TEMPLATE => $this->templateMapper->insert($entity),
            self::ENTITY_KNOWLEDGE => $this->knowledgeMapper->insert($entity),
            self::ENTITY_TRAINING => $this->trainingMapper->insert($entity),
            self::ENTITY_SM2_RECORD => $this->sm2RecordMapper->insert($entity),
            self::ENTITY_SM2_LOG => $this->sm2LogMapper->insert($entity),
            self::ENTITY_FSRS_RECORD => $this->fsrsRecordMapper->insert($entity),
            self::ENTITY_FSRS_LOG => $this->fsrsLogMapper->insert($entity),
            self::ENTITY_LEITNER_RECORD => $this->leitnerRecordMapper->insert($entity),
            self::ENTITY_LEITNER_LOG => $this->leitnerLogMapper->insert($entity),
            default => throw new \InvalidArgumentException("Unknown entity type: $entityType"),
        };
    }

    private function update(string $entityType, Entity $entity): Entity
    {
        return match ($entityType) {
            self::ENTITY_TOPIC => $this->topicMapper->update($entity),
            self::ENTITY_TAG => $this->tagMapper->update($entity),
            self::ENTITY_TEMPLATE => $this->templateMapper->update($entity),
            self::ENTITY_KNOWLEDGE => $this->knowledgeMapper->update($entity),
            self::ENTITY_TRAINING => $this->trainingMapper->update($entity),
            self::ENTITY_SM2_RECORD => $this->sm2RecordMapper->update($entity),
            self::ENTITY_SM2_LOG => $this->sm2LogMapper->update($entity),
            self::ENTITY_FSRS_RECORD => $this->fsrsRecordMapper->update($entity),
            self::ENTITY_FSRS_LOG => $this->fsrsLogMapper->update($entity),
            self::ENTITY_LEITNER_RECORD => $this->leitnerRecordMapper->update($entity),
            self::ENTITY_LEITNER_LOG => $this->leitnerLogMapper->update($entity),
            default => throw new \InvalidArgumentException("Unknown entity type: $entityType"),
        };
    }

    private function deleteEntity(string $entityType, Entity $entity): void
    {
        $this->unlinkAll($entity->getUserId(), $entityType, (string)$entity->getId());

        match ($entityType) {
            self::ENTITY_TOPIC => $this->topicMapper->delete($entity),
            self::ENTITY_TAG => $this->tagMapper->delete($entity),
            self::ENTITY_TEMPLATE => $this->templateMapper->delete($entity),
            self::ENTITY_KNOWLEDGE => $this->knowledgeMapper->delete($entity),
            self::ENTITY_TRAINING => $this->trainingMapper->delete($entity),
            self::ENTITY_SM2_RECORD => $this->sm2RecordMapper->delete($entity),
            self::ENTITY_SM2_LOG => $this->sm2LogMapper->delete($entity),
            self::ENTITY_FSRS_RECORD => $this->fsrsRecordMapper->delete($entity),
            self::ENTITY_FSRS_LOG => $this->fsrsLogMapper->delete($entity),
            self::ENTITY_LEITNER_RECORD => $this->leitnerRecordMapper->delete($entity),
            self::ENTITY_LEITNER_LOG => $this->leitnerLogMapper->delete($entity),
            default => throw new \InvalidArgumentException("Unknown entity type: $entityType"),
        };
    }

    /**
     * Applies the given data to the entity (known fields only).
     *
     * Supports both camelCase (client payload) and snake_case (sync data).
     * If modified_at/modifiedAt is present, it is taken over.
     *
     * @param array<string, mixed> $data
     */
    public function hydrateEntity(Entity $entity, array $data): void
    {
        // Take over modified_at from sync data (if present)
        if (array_key_exists('modifiedAt', $data) || array_key_exists('modified_at', $data)) {
            $modifiedAt = $data['modifiedAt'] ?? $data['modified_at'];
            if (is_string($modifiedAt) && $modifiedAt !== '') {
                $entity->setModifiedAt($modifiedAt);
            }
        }

        if ($entity instanceof Topic) {
            if (isset($data['label'])) {
                $entity->setLabel((string)$data['label']);
            }
            if (isset($data['attributes'])) {
                $entity->setAttributes((string)$data['attributes']);
            }
        } elseif ($entity instanceof Tag) {
            if (isset($data['label'])) {
                $entity->setLabel((string)$data['label']);
            }
            if (isset($data['attributes'])) {
                $entity->setAttributes((string)$data['attributes']);
            }
        } elseif ($entity instanceof Template) {
            if (array_key_exists('title', $data)) {
                $entity->setTitle((string)($data['title'] ?? ''));
            }
            if (array_key_exists('body', $data)) {
                $entity->setBody((string)($data['body'] ?? ''));
            }
            if (array_key_exists('typeCode', $data) || array_key_exists('type_code', $data)) {
                $entity->setTypeCode((int)($data['typeCode'] ?? $data['type_code'] ?? 0));
            }
        } elseif ($entity instanceof Knowledge) {
            if (isset($data['topicId']) || isset($data['topic_id'])) {
                $entity->setTopicId((string)($data['topicId'] ?? $data['topic_id']));
            }
            if (isset($data['title'])) {
                $entity->setTitle((string)$data['title']);
            }
            if (isset($data['sideA']) || isset($data['side_a'])) {
                $entity->setSideA((string)($data['sideA'] ?? $data['side_a']));
            }
            if (isset($data['sideB']) || isset($data['side_b'])) {
                $entity->setSideB((string)($data['sideB'] ?? $data['side_b']));
            }
            if (array_key_exists('templateAId', $data) || array_key_exists('template_a_id', $data)) {
                $val = $data['templateAId'] ?? $data['template_a_id'];
                $entity->setTemplateAId($val !== null ? (string)$val : null);
            }
            if (array_key_exists('templateBId', $data) || array_key_exists('template_b_id', $data)) {
                $val = $data['templateBId'] ?? $data['template_b_id'];
                $entity->setTemplateBId($val !== null ? (string)$val : null);
            }
            if (isset($data['typeCode']) || isset($data['type_code'])) {
                $entity->setTypeCode((int)($data['typeCode'] ?? $data['type_code'] ?? 0));
            }
            if (isset($data['statusCode']) || isset($data['status_code'])) {
                $entity->setStatusCode((int)($data['statusCode'] ?? $data['status_code'] ?? 0));
            }
        } elseif ($entity instanceof Training) {
            if (isset($data['title'])) {
                $entity->setTitle((string)$data['title']);
            }
            if (array_key_exists('algorithmOptions', $data) || array_key_exists('algorithm_options', $data)) {
                $val = $data['algorithmOptions'] ?? $data['algorithm_options'];
                $entity->setAlgorithmOptions($val !== null ? (string)$val : null);
            }
            if (isset($data['statusCode']) || isset($data['status_code'])) {
                $entity->setStatusCode((int)($data['statusCode'] ?? $data['status_code'] ?? 0));
            }
        } elseif ($entity instanceof Sm2Record) {
            if (isset($data['knowledgeId']) || isset($data['knowledge_id'])) {
                $entity->setKnowledgeId((string)($data['knowledgeId'] ?? $data['knowledge_id']));
            }
            if (isset($data['mode'])) {
                $entity->setMode((int)$data['mode']);
            }
            if (isset($data['interval'])) {
                $entity->setInterval((int)$data['interval']);
            }
            if (isset($data['repetition'])) {
                $entity->setRepetition((int)$data['repetition']);
            }
            if (isset($data['factor'])) {
                $entity->setFactor((float)$data['factor']);
            }
            if (array_key_exists('lastReview', $data) || array_key_exists('last_review', $data)) {
                $val = $data['lastReview'] ?? $data['last_review'];
                $entity->setLastReview($val !== null ? (string)$val : null);
            }
            if (isset($data['nextDue']) || isset($data['next_due'])) {
                $entity->setNextDue((string)($data['nextDue'] ?? $data['next_due']));
            }
        } elseif ($entity instanceof FsrsRecord) {
            if (isset($data['knowledgeId']) || isset($data['knowledge_id'])) {
                $entity->setKnowledgeId((string)($data['knowledgeId'] ?? $data['knowledge_id']));
            }
            if (isset($data['mode'])) {
                $entity->setMode((int)$data['mode']);
            }
            if (isset($data['due'])) {
                $entity->setDue((string)$data['due']);
            }
            if (isset($data['stability'])) {
                $entity->setStability((float)$data['stability']);
            }
            if (isset($data['difficulty'])) {
                $entity->setDifficulty((float)$data['difficulty']);
            }
            if (isset($data['elapsedDays']) || isset($data['elapsed_days'])) {
                $entity->setElapsedDays((int)($data['elapsedDays'] ?? $data['elapsed_days']));
            }
            if (isset($data['scheduledDays']) || isset($data['scheduled_days'])) {
                $entity->setScheduledDays((int)($data['scheduledDays'] ?? $data['scheduled_days']));
            }
            if (isset($data['learningSteps']) || isset($data['learning_steps'])) {
                $entity->setLearningSteps((int)($data['learningSteps'] ?? $data['learning_steps']));
            }
            if (isset($data['repetition'])) {
                $entity->setRepetition((int)$data['repetition']);
            }
            if (isset($data['lapses'])) {
                $entity->setLapses((int)$data['lapses']);
            }
            if (isset($data['statusCode']) || isset($data['status_code'])) {
                $entity->setStatusCode((int)($data['statusCode'] ?? $data['status_code'] ?? 0));
            }
            if (array_key_exists('lastReview', $data) || array_key_exists('last_review', $data)) {
                $val = $data['lastReview'] ?? $data['last_review'];
                $entity->setLastReview($val !== null ? (string)$val : null);
            }
            if (isset($data['suspended'])) {
                $entity->setSuspended((bool)$data['suspended']);
            }
        } elseif ($entity instanceof LeitnerRecord) {
            if (isset($data['knowledgeId']) || isset($data['knowledge_id'])) {
                $entity->setKnowledgeId((string)($data['knowledgeId'] ?? $data['knowledge_id']));
            }
            if (isset($data['mode'])) {
                $entity->setMode((int)$data['mode']);
            }
            if (isset($data['boxNo']) || isset($data['box_no'])) {
                $entity->setBoxNo((int)($data['boxNo'] ?? $data['box_no']));
            }
            if (array_key_exists('lastReviewed', $data) || array_key_exists('last_reviewed', $data)) {
                $val = $data['lastReviewed'] ?? $data['last_reviewed'];
                $entity->setLastReviewed($val !== null ? (string)$val : null);
            }
            if (array_key_exists('nextDue', $data) || array_key_exists('next_due', $data)) {
                $val = $data['nextDue'] ?? $data['next_due'];
                $entity->setNextDue($val !== null ? (string)$val : null);
            }
        } elseif ($entity instanceof Sm2Log) {
            if (isset($data['sm2RecordId']) || isset($data['sm2_record_id'])) {
                $entity->setSm2RecordId((string)($data['sm2RecordId'] ?? $data['sm2_record_id']));
            }
            if (isset($data['grade'])) {
                $entity->setGrade((int)$data['grade']);
            }
            if (isset($data['startTime']) || isset($data['start_time'])) {
                $entity->setStartTime((string)($data['startTime'] ?? $data['start_time']));
            }
            if (isset($data['stopTime']) || isset($data['stop_time'])) {
                $entity->setStopTime((string)($data['stopTime'] ?? $data['stop_time']));
            }
        } elseif ($entity instanceof FsrsLog) {
            if (isset($data['fsrsRecordId']) || isset($data['fsrs_record_id'])) {
                $entity->setFsrsRecordId((string)($data['fsrsRecordId'] ?? $data['fsrs_record_id']));
            }
            if (isset($data['rating'])) {
                $entity->setRating((int)$data['rating']);
            }
            if (isset($data['statusCode']) || isset($data['status_code'])) {
                $entity->setStatusCode((int)($data['statusCode'] ?? $data['status_code']));
            }
            if (isset($data['due'])) {
                $entity->setDue((string)$data['due']);
            }
            if (isset($data['stability'])) {
                $entity->setStability((float)$data['stability']);
            }
            if (isset($data['difficulty'])) {
                $entity->setDifficulty((float)$data['difficulty']);
            }
            if (isset($data['elapsedDays']) || isset($data['elapsed_days'])) {
                $entity->setElapsedDays((int)($data['elapsedDays'] ?? $data['elapsed_days']));
            }
            if (isset($data['lastElapsedDays']) || isset($data['last_elapsed_days'])) {
                $entity->setLastElapsedDays((int)($data['lastElapsedDays'] ?? $data['last_elapsed_days']));
            }
            if (isset($data['scheduledDays']) || isset($data['scheduled_days'])) {
                $entity->setScheduledDays((int)($data['scheduledDays'] ?? $data['scheduled_days']));
            }
            if (isset($data['learningSteps']) || isset($data['learning_steps'])) {
                $entity->setLearningSteps((int)($data['learningSteps'] ?? $data['learning_steps']));
            }
            if (isset($data['review'])) {
                $entity->setReview((string)$data['review']);
            }
            if (isset($data['duration'])) {
                $entity->setDuration((int)$data['duration']);
            }
            if (isset($data['startTime']) || isset($data['start_time'])) {
                $entity->setStartTime((string)($data['startTime'] ?? $data['start_time']));
            }
            if (isset($data['stopTime']) || isset($data['stop_time'])) {
                $entity->setStopTime((string)($data['stopTime'] ?? $data['stop_time']));
            }
        } elseif ($entity instanceof LeitnerLog) {
            if (isset($data['leitnerRecordId']) || isset($data['leitner_record_id'])) {
                $entity->setLeitnerRecordId((string)($data['leitnerRecordId'] ?? $data['leitner_record_id']));
            }
            if (isset($data['knew'])) {
                $entity->setKnew((int)$data['knew']);
            }
            if (isset($data['startTime']) || isset($data['start_time'])) {
                $entity->setStartTime((string)($data['startTime'] ?? $data['start_time']));
            }
            if (isset($data['stopTime']) || isset($data['stop_time'])) {
                $entity->setStopTime((string)($data['stopTime'] ?? $data['stop_time']));
            }
        }
    }
}

<?php

declare(strict_types=1);

namespace OCA\Akomemo\Sync;

use OCA\Akomemo\Db\FsrsLogMapper;
use OCA\Akomemo\Db\FsrsRecordMapper;
use OCA\Akomemo\Db\KnowledgeMapper;
use OCA\Akomemo\Db\LeitnerLogMapper;
use OCA\Akomemo\Db\LeitnerRecordMapper;
use OCA\Akomemo\Db\Sm2LogMapper;
use OCA\Akomemo\Db\Sm2RecordMapper;
use OCA\Akomemo\Db\TagMapper;
use OCA\Akomemo\Db\TemplateMapper;
use OCA\Akomemo\Db\TombstoneMapper;
use OCA\Akomemo\Db\TopicMapper;
use OCA\Akomemo\Db\TrainingMapper;
use OCA\Akomemo\Service\EntityService;
use OCP\IDBConnection;

class SyncService
{

    /**
     * Maximum page size for pull requests.
     * Corresponds to MAX_BULK_SIZE in the sync-protocol package.
     */
    public const MAX_PULL_LIMIT = 1000;

    /**
     * Maximum number of entities per bulk push.
     */
    public const MAX_BULK_PUSH_SIZE = 1000;

    /**
     * Sync entity types in dependency order (parents before children).
     */
    private const ENTITY_TYPE_ORDER = [
        'topic',
        'tag',
        'template',
        'training',
        'knowledge',
        'sm2_record',
        'fsrs_record',
        'leitner_record',
        'sm2_log',
        'fsrs_log',
        'leitner_log',
    ];

    public function __construct(
        private IDBConnection $db,
        private SyncEntityRepository $entityRepo,
        private SyncDeviceRepository $deviceRepo,
        private SyncSessionRepository $sessionRepo,
        private EntityService $entityService,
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
    ) {}

    // ===========================================================
    // Status & device registration
    // ===========================================================

    /**
     * @return array{status: string, server_time: int, devices: array<int, array<string, mixed>>, last_server_timestamp: int}
     */
    public function getStatus(string $userId): array
    {
        $nowMs = $this->nowMs();
        $devices = [];
        try {
            $devices = $this->deviceRepo->findAllByUser($userId);
        } catch (\Throwable) {
        }
        $lastServerTs = 0;
        try {
            $lastServerTs = $this->entityRepo->getMaxServerTimestamp($userId);
        } catch (\Throwable) {
        }
        return [
            'status' => 'ok',
            'server_time' => $nowMs,
            'devices' => $devices,
            'last_server_timestamp' => $lastServerTs,
        ];
    }

    public function registerDevice(
        string $userId,
        string $deviceId,
        string $deviceName,
        string $platform,
        string $appVersion,
    ): int {
        $nowMs = $this->nowMs();
        $this->deviceRepo->upsert($userId, $deviceId, $deviceName, $platform, $appVersion, $nowMs);
        return $nowMs;
    }

    // ===========================================================
    // Session Management
    // ===========================================================

    /**
     * Creates a new sync session.
     *
     * @return array{session_id: string, status: string, created_at: int}
     */
    public function createSession(string $userId, string $deviceId): array
    {
        $nowMs = $this->nowMs();
        $sessionId = $this->generateUuid();
        $session = $this->sessionRepo->create($sessionId, $userId, $deviceId, $nowMs);
        return [
            'session_id' => $session['session_id'],
            'status' => $session['status'],
            'created_at' => $session['created_at'],
        ];
    }

    /**
     * Closes a sync session.
     *
     * @param array{pushed_count?: int, pulled_count?: int, applied_upserts?: int, applied_deletes?: int, applied_skipped?: int, conflicts?: int, error?: string} $diagnostics
     */
    public function completeSession(
        string $userId,
        string $sessionId,
        string $status,
        array $diagnostics = [],
    ): void {
        $nowMs = $this->nowMs();
        $this->sessionRepo->complete($sessionId, $userId, $status, $nowMs, $diagnostics);
    }

    /**
     * Loads the most recent sync sessions.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getRecentSessions(string $userId, int $limit = 20): array
    {
        return $this->sessionRepo->findRecent($userId, $limit);
    }

    // ===========================================================
    // Pull (with bulk support)
    // ===========================================================

    /**
     * Pull entities changed since a server timestamp.
     *
     * @param string[]|null $entityTypes Optional: only specific entity types
     * @return array{entities: array<int, array<string, mixed>>, count: int, has_more: bool, timestamp: int}
     */
    public function pullEntities(
        string $userId,
        int $since,
        ?string $afterId,
        int $limit,
        ?array $entityTypes = null,
    ): array {
        $limit = max(1, min($limit, self::MAX_PULL_LIMIT));
        $rows = $this->entityRepo->findSince($userId, $since, $afterId, $limit);

        $entities = array_map(static fn(array $row): array => [
            'id' => $row['id'],
            'entity_type' => $row['entity_type'],
            'data' => json_decode((string) $row['data'], true),
            'last_modified' => (int) $row['last_modified'],
            'last_modified_by' => (string) $row['last_modified_by'],
            'checksum' => (string) $row['checksum'],
            'deleted' => (bool) $row['deleted'],
            'server_timestamp' => (int) $row['server_timestamp'],
        ], $rows);

        // Optional: apply entity type filter
        if ($entityTypes !== null && count($entityTypes) > 0) {
            $typeSet = array_flip($entityTypes);
            $entities = array_values(array_filter(
                $entities,
                static fn(array $e): bool => isset($typeSet[$e['entity_type']]),
            ));
        }

        return [
            'entities' => $entities,
            'count' => count($entities),
            'has_more' => count($rows) === $limit,
            'timestamp' => $this->nowMs(),
        ];
    }

    // ===========================================================
    // Push (bulk-capable)
    // ===========================================================

    /**
     * Bulk push of entities.
     *
     * Processes all entities atomically in a single transaction.
     * LMW conflicts are marked as 'conflict' per entity.
     *
     * @param array<int, array<string, mixed>> $entities
     * @return array{accepted: int, conflicts: int, rejected: int, results: array<int, array<string, mixed>>, timestamp: int}
     */
    public function pushEntitiesBulk(
        string $userId,
        string $deviceId,
        array $entities,
        ?string $sessionId = null,
    ): array {
        if (count($entities) > self::MAX_BULK_PUSH_SIZE) {
            throw new \InvalidArgumentException(
                'Bulk size exceeds maximum of ' . self::MAX_BULK_PUSH_SIZE . ' entities',
            );
        }

        $accepted = 0;
        $conflicts = 0;
        $rejected = 0;
        $results = [];
        $nowMs = $this->nowMs();

        // Update session status
        if ($sessionId !== null) {
            $this->sessionRepo->updateStatus($sessionId, $userId, 'pushing', $nowMs);
        }

        $this->db->beginTransaction();
        try {
            foreach ($entities as $entity) {
                $entityId = (string) ($entity['id'] ?? '');
                $entityType = (string) ($entity['entity_type'] ?? '');

                // Validation
                if ($entityId === '' || $entityType === '') {
                    $rejected++;
                    $results[] = [
                        'id' => $entityId,
                        'entity_type' => $entityType,
                        'accepted' => false,
                        'conflict' => false,
                        'error' => 'Missing id or entity_type',
                    ];
                    continue;
                }

                $res = $this->upsertEntity($userId, $entity, $nowMs);
                if ($res['accepted']) {
                    $accepted++;
                } elseif ($res['conflict']) {
                    $conflicts++;
                } else {
                    $rejected++;
                }
                $results[] = [
                    'id' => $entityId,
                    'entity_type' => $entityType,
                    'accepted' => $res['accepted'],
                    'conflict' => $res['conflict'],
                    'server_timestamp' => $res['server_timestamp'],
                ];
            }
            $this->db->commit();
        } catch (\Throwable $t) {
            $this->db->rollBack();
            throw $t;
        }

        try {
            $this->deviceRepo->touch($userId, $deviceId, $nowMs);
        } catch (\Throwable) {
        }

        return [
            'accepted' => $accepted,
            'conflicts' => $conflicts,
            'rejected' => $rejected,
            'results' => $results,
            'timestamp' => $nowMs,
        ];
    }

    /**
     * Compatibility wrapper for the legacy push endpoint.
     *
     * @param array<int, array<string, mixed>> $entities
     * @return array{accepted: int, conflicts: int, results: array<int, array<string, mixed>>, timestamp: int}
     */
    public function pushEntities(string $userId, string $deviceId, array $entities): array
    {
        $result = $this->pushEntitiesBulk($userId, $deviceId, $entities);
        return [
            'accepted' => $result['accepted'],
            'conflicts' => $result['conflicts'],
            'results' => $result['results'],
            'timestamp' => $result['timestamp'],
        ];
    }

    // ===========================================================
    // Serverseitiger Sync (Web-Client: syncNow)
    // ===========================================================

    /**
     * Server-side sync for the web client.
     *
     * 1. Create session
     * 2. Collect: changed entities from the relational tables
     * 3. Push: write to sync table
     * 4. Pull: load changes from other clients
     * 5. Apply: apply to relational tables
     * 6. Close the session
     *
     * @return array{session_id: string, pushed: int, pulled: int, applied: array{upserts: int, deletes: int, skipped: int}, conflicts: int, timestamp: int}
     */
    public function syncNow(string $userId): array
    {
        $nowMs = $this->nowMs();
        $sessionId = $this->generateUuid();
        $this->sessionRepo->create($sessionId, $userId, 'web-client', $nowMs);

        try {
            $lastSyncMs = $this->getLastSyncForUser($userId);

            // Phase 1: Push
            $this->sessionRepo->updateStatus($sessionId, $userId, 'pushing', $this->nowMs());
            $pushed = $this->collectAndPush($userId, $lastSyncMs, $this->nowMs());

            // Phase 2: Pull + Apply
            $this->sessionRepo->updateStatus($sessionId, $userId, 'pulling', $this->nowMs());
            $pullResult = $this->pullAndApply($userId, $lastSyncMs);

            // Close the session
            $this->sessionRepo->complete($sessionId, $userId, 'completed', $this->nowMs(), [
                'pushed_count' => $pushed,
                'pulled_count' => $pullResult['pulled'],
                'applied_upserts' => $pullResult['applied']['upserts'],
                'applied_deletes' => $pullResult['applied']['deletes'],
                'applied_skipped' => $pullResult['applied']['skipped'],
                'conflicts' => 0,
            ]);

            $this->deviceRepo->touch($userId, 'web-client', $this->nowMs());

            return [
                'session_id' => $sessionId,
                'pushed' => $pushed,
                'pulled' => $pullResult['pulled'],
                'applied' => $pullResult['applied'],
                'conflicts' => 0,
                'timestamp' => $this->nowMs(),
            ];
        } catch (\Throwable $e) {
            $this->sessionRepo->complete($sessionId, $userId, 'failed', $this->nowMs(), [
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    // ===========================================================
    // Internal methods
    // ===========================================================

    private function getLastSyncForUser(string $userId): int
    {
        return $this->entityRepo->getMaxServerTimestamp($userId);
    }

    private function collectAndPush(string $userId, int $sinceMs, int $nowMs): int
    {
        $pushed = 0;
        $sinceIso = date(\DateTimeInterface::ATOM, (int)($sinceMs / 1000));

        $this->db->beginTransaction();
        try {
            foreach (self::ENTITY_TYPE_ORDER as $entityType) {
                $modified = $this->collectModifiedEntities($userId, $entityType, $sinceIso);
                foreach ($modified as $entityData) {
                    $this->upsertEntity($userId, $entityData, $nowMs);
                    $pushed++;
                }
            }

            $tombstones = $this->tombstoneMapper->findModifiedSince($userId, $sinceIso);
            foreach ($tombstones as $tombstone) {
                $entityData = [
                    'id' => $tombstone->getEntityId(),
                    'entity_type' => $tombstone->getEntityType(),
                    'data' => null,
                    'last_modified' => strtotime($tombstone->getModifiedAt()) * 1000,
                    'last_modified_by' => 'web-client',
                    'deleted' => true,
                ];
                $this->upsertEntity($userId, $entityData, $nowMs);
                $pushed++;
            }

            $this->db->commit();
        } catch (\Throwable $t) {
            $this->db->rollBack();
            throw $t;
        }

        return $pushed;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function collectModifiedEntities(string $userId, string $entityType, string $sinceIso): array
    {
        $entities = [];

        $items = match ($entityType) {
            'topic' => $this->topicMapper->findModifiedSince($userId, $sinceIso),
            'tag' => $this->tagMapper->findModifiedSince($userId, $sinceIso),
            'template' => $this->templateMapper->findModifiedSince($userId, $sinceIso),
            'knowledge' => $this->knowledgeMapper->findModifiedSince($userId, $sinceIso),
            'training' => $this->trainingMapper->findModifiedSince($userId, $sinceIso),
            'sm2_record' => $this->sm2RecordMapper->findModifiedSince($userId, $sinceIso),
            'fsrs_record' => $this->fsrsRecordMapper->findModifiedSince($userId, $sinceIso),
            'leitner_record' => $this->leitnerRecordMapper->findModifiedSince($userId, $sinceIso),
            'sm2_log' => $this->sm2LogMapper->findModifiedSince($userId, $sinceIso),
            'fsrs_log' => $this->fsrsLogMapper->findModifiedSince($userId, $sinceIso),
            'leitner_log' => $this->leitnerLogMapper->findModifiedSince($userId, $sinceIso),
            default => [],
        };

        foreach ($items as $item) {
            $entities[] = [
                'id' => $item->getId(),
                'entity_type' => $entityType,
                'data' => $this->serializeEntity($entityType, $item),
                'last_modified' => strtotime($item->getModifiedAt()) * 1000,
                'last_modified_by' => 'web-client',
                'deleted' => false,
            ];
        }

        return $entities;
    }

    private function serializeEntity(string $entityType, $entity): array
    {
        return match ($entityType) {
            'topic' => [
                'label' => $entity->getLabel(),
                'attributes' => $entity->getAttributes(),
            ],
            'tag' => [
                'label' => $entity->getLabel(),
                'attributes' => $entity->getAttributes(),
            ],
            'template' => [
                'title' => $entity->getTitle(),
                'body' => $entity->getBody(),
                'typeCode' => $entity->getTypeCode(),
            ],
            'knowledge' => [
                'title' => $entity->getTitle(),
                'sideA' => $entity->getSideA(),
                'sideB' => $entity->getSideB(),
                'topicId' => $entity->getTopicId(),
                'templateAId' => $entity->getTemplateAId(),
                'templateBId' => $entity->getTemplateBId(),
                'typeCode' => $entity->getTypeCode(),
                'statusCode' => $entity->getStatusCode(),
                'tagIds' => $this->knowledgeMapper->getTagIds($entity->getId()),
            ],
            'training' => [
                'title' => $entity->getTitle(),
                'algorithmOptions' => $entity->getAlgorithmOptions(),
                'statusCode' => $entity->getStatusCode(),
                'topicIds' => $this->trainingMapper->getTopicIds($entity->getId()),
                'tagIds' => $this->trainingMapper->getTagIds($entity->getId()),
            ],
            'sm2_record' => [
                'mode' => $entity->getMode(),
                'interval' => $entity->getInterval(),
                'repetition' => $entity->getRepetition(),
                'factor' => $entity->getFactor(),
                'lastReview' => $entity->getLastReview(),
                'nextDue' => $entity->getNextDue(),
                'knowledgeId' => $entity->getKnowledgeId(),
                'trainingIds' => $this->sm2RecordMapper->getTrainingIds($entity->getId()),
            ],
            'fsrs_record' => [
                'mode' => $entity->getMode(),
                'due' => $entity->getDue(),
                'stability' => $entity->getStability(),
                'difficulty' => $entity->getDifficulty(),
                'elapsed_days' => $entity->getElapsedDays(),
                'scheduled_days' => $entity->getScheduledDays(),
                'learning_steps' => $entity->getLearningSteps(),
                'reps' => $entity->getRepetition(),
                'lapses' => $entity->getLapses(),
                'state' => $entity->getStatusCode(),
                'last_review' => $entity->getLastReview(),
                'suspended' => $entity->getSuspended(),
                'knowledgeId' => $entity->getKnowledgeId(),
                'trainingIds' => $this->fsrsRecordMapper->getTrainingIds($entity->getId()),
            ],
            'leitner_record' => [
                'mode' => $entity->getMode(),
                'boxNo' => $entity->getBoxNo(),
                'lastReviewed' => $entity->getLastReviewed(),
                'nextDue' => $entity->getNextDue(),
                'knowledgeId' => $entity->getKnowledgeId(),
                'trainingIds' => $this->leitnerRecordMapper->getTrainingIds($entity->getId()),
            ],
            'sm2_log' => [
                'sm2RecordId' => $entity->getSm2RecordId(),
                'grade' => $entity->getGrade(),
                'startTime' => $entity->getStartTime(),
                'stopTime' => $entity->getStopTime(),
            ],
            'fsrs_log' => [
                'fsrsRecordId' => $entity->getFsrsRecordId(),
                'rating' => $entity->getRating(),
                'statusCode' => $entity->getStatusCode(),
                'due' => $entity->getDue(),
                'stability' => $entity->getStability(),
                'difficulty' => $entity->getDifficulty(),
                'elapsed_days' => $entity->getElapsedDays(),
                'last_elapsed_days' => $entity->getLastElapsedDays(),
                'scheduled_days' => $entity->getScheduledDays(),
                'learning_steps' => $entity->getLearningSteps(),
                'review' => $entity->getReview(),
                'duration' => $entity->getDuration(),
                'startTime' => $entity->getStartTime(),
                'stopTime' => $entity->getStopTime(),
            ],
            'leitner_log' => [
                'leitnerRecordId' => $entity->getLeitnerRecordId(),
                'knew' => $entity->getKnew(),
                'startTime' => $entity->getStartTime(),
                'stopTime' => $entity->getStopTime(),
            ],
            default => [],
        };
    }

    /**
     * @return array{pulled: int, applied: array{upserts: int, deletes: int, skipped: int}}
     */
    private function pullAndApply(string $userId, int $sinceMs): array
    {
        $pulled = 0;
        $applied = ['upserts' => 0, 'deletes' => 0, 'skipped' => 0];
        $maxServerTimestamp = $sinceMs;

        do {
            $result = $this->pullEntities($userId, $sinceMs, null, self::MAX_PULL_LIMIT);
            $entities = $result['entities'];
            $pulled += count($entities);

            foreach ($entities as $entity) {
                $serverTs = (int)($entity['server_timestamp'] ?? 0);
                if ($serverTs > $maxServerTimestamp) {
                    $maxServerTimestamp = $serverTs;
                }
            }

            foreach ($entities as $entity) {
                if ($entity['last_modified_by'] === 'web-client') {
                    $applied['skipped']++;
                    continue;
                }

                try {
                    if ($entity['deleted']) {
                        $this->applyDelete($userId, $entity);
                        $applied['deletes']++;
                    } else {
                        $this->applyUpsert($userId, $entity);
                        $applied['upserts']++;
                    }
                } catch (\Throwable) {
                    $applied['skipped']++;
                }
            }

            $sinceMs = $maxServerTimestamp;
            $hasMore = $result['has_more'];
        } while ($hasMore);

        return ['pulled' => $pulled, 'applied' => $applied];
    }

    private function applyUpsert(string $userId, array $entity): void
    {
        $entityType = $entity['entity_type'];
        $data = $entity['data'] ?? [];
        $data['id'] = $entity['id'];

        $lastModifiedMs = (int)($entity['last_modified'] ?? 0);
        $data['modifiedAt'] = date('c', (int)($lastModifiedMs / 1000));

        $mappedData = $this->mapSyncDataToEntityFormat($entityType, $data);
        $this->entityService->saveFromSync($userId, $entityType, $mappedData);
    }

    private function mapSyncDataToEntityFormat(string $entityType, array $data): array
    {
        if ($entityType === 'fsrs_record') {
            if (isset($data['elapsed_days']) && !isset($data['elapsedDays'])) {
                $data['elapsedDays'] = $data['elapsed_days'];
            }
            if (isset($data['scheduled_days']) && !isset($data['scheduledDays'])) {
                $data['scheduledDays'] = $data['scheduled_days'];
            }
            if (isset($data['learning_steps']) && !isset($data['learningSteps'])) {
                $data['learningSteps'] = $data['learning_steps'];
            }
            if (isset($data['reps']) && !isset($data['repetition'])) {
                $data['repetition'] = $data['reps'];
            }
            if (isset($data['state']) && !isset($data['statusCode'])) {
                $data['statusCode'] = $data['state'];
            }
            if (isset($data['last_review']) && !isset($data['lastReview'])) {
                $data['lastReview'] = $data['last_review'];
            }
        }

        if ($entityType === 'sm2_log') {
            if (isset($data['sm2RecordId']) && !isset($data['sm2_record_id'])) {
                $data['sm2_record_id'] = $data['sm2RecordId'];
            }
            if (isset($data['startTime']) && !isset($data['start_time'])) {
                $data['start_time'] = $data['startTime'];
            }
            if (isset($data['stopTime']) && !isset($data['stop_time'])) {
                $data['stop_time'] = $data['stopTime'];
            }
        }

        if ($entityType === 'fsrs_log') {
            if (isset($data['fsrsRecordId']) && !isset($data['fsrs_record_id'])) {
                $data['fsrs_record_id'] = $data['fsrsRecordId'];
            }
            if (isset($data['statusCode']) && !isset($data['status_code'])) {
                $data['status_code'] = $data['statusCode'];
            }
            if (isset($data['startTime']) && !isset($data['start_time'])) {
                $data['start_time'] = $data['startTime'];
            }
            if (isset($data['stopTime']) && !isset($data['stop_time'])) {
                $data['stop_time'] = $data['stopTime'];
            }
        }

        if ($entityType === 'leitner_log') {
            if (isset($data['leitnerRecordId']) && !isset($data['leitner_record_id'])) {
                $data['leitner_record_id'] = $data['leitnerRecordId'];
            }
            if (isset($data['startTime']) && !isset($data['start_time'])) {
                $data['start_time'] = $data['startTime'];
            }
            if (isset($data['stopTime']) && !isset($data['stop_time'])) {
                $data['stop_time'] = $data['stopTime'];
            }
        }

        return $data;
    }

    private function applyDelete(string $userId, array $entity): void
    {
        $this->entityService->delete($userId, $entity['entity_type'], $entity['id']);
    }

    /**
     * @param array<string, mixed> $entity
     * @return array{accepted: bool, conflict: bool, server_timestamp: int}
     */
    private function upsertEntity(string $userId, array $entity, int $nowMs): array
    {
        $id = (string) ($entity['id'] ?? '');
        if ($id === '') {
            return ['accepted' => false, 'conflict' => false, 'server_timestamp' => $nowMs];
        }

        $incomingTs = (int) ($entity['last_modified'] ?? 0);
        $incomingChecksum = (string) ($entity['checksum'] ?? '');
        $incomingDeleted = (bool) ($entity['deleted'] ?? false);

        $existing = $this->entityRepo->findById($userId, $id);

        if ($existing !== null) {
            $existingTs = (int) $existing['last_modified'];

            if ($incomingTs < $existingTs) {
                return ['accepted' => false, 'conflict' => true, 'server_timestamp' => (int) $existing['server_timestamp']];
            }

            if ($incomingTs === $existingTs) {
                $existingChecksum = (string) $existing['checksum'];
                $existingDeleted = (bool) $existing['deleted'];
                if ($incomingChecksum === $existingChecksum && $incomingDeleted === $existingDeleted) {
                    return ['accepted' => false, 'conflict' => false, 'server_timestamp' => (int) $existing['server_timestamp']];
                }
            }

            $this->entityRepo->update($userId, $id, [
                'entity_type' => (string) $entity['entity_type'],
                'data' => json_encode($entity['data'] ?? []),
                'last_modified' => $incomingTs,
                'last_modified_by' => (string) ($entity['last_modified_by'] ?? ''),
                'checksum' => $incomingChecksum,
                'deleted' => $incomingDeleted,
                'server_timestamp' => $nowMs,
            ]);

            return ['accepted' => true, 'conflict' => true, 'server_timestamp' => $nowMs];
        }

        $this->entityRepo->insert([
            'id' => $id,
            'user_id' => $userId,
            'entity_type' => (string) $entity['entity_type'],
            'data' => json_encode($entity['data'] ?? []),
            'last_modified' => $incomingTs,
            'last_modified_by' => (string) ($entity['last_modified_by'] ?? ''),
            'checksum' => $incomingChecksum,
            'deleted' => $incomingDeleted,
            'server_timestamp' => $nowMs,
        ]);

        return ['accepted' => true, 'conflict' => false, 'server_timestamp' => $nowMs];
    }

    private function nowMs(): int
    {
        return (int) floor(microtime(true) * 1000);
    }

    private function generateUuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}

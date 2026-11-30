<?php

declare(strict_types=1);

namespace OCA\Akomemo\Sync;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Repository for sync sessions.
 *
 * Manages the lifecycle of sync sessions:
 * - Creation at sync start
 * - Status updates during push/pull
 * - Completion with diagnostics
 */
class SyncSessionRepository
{

    private const TABLE = 'akomemo_sync_sessions';

    public function __construct(
        private IDBConnection $db,
    ) {}

    /**
     * Creates a new sync session.
     *
     * @return array<string, mixed> The created session
     */
    public function create(
        string $sessionId,
        string $userId,
        string $deviceId,
        int $nowMs,
    ): array {
        $qb = $this->db->getQueryBuilder();
        $qb->insert(self::TABLE)->values([
            'id' => $qb->createNamedParameter($sessionId, IQueryBuilder::PARAM_STR),
            'user_id' => $qb->createNamedParameter($userId, IQueryBuilder::PARAM_STR),
            'device_id' => $qb->createNamedParameter($deviceId, IQueryBuilder::PARAM_STR),
            'status' => $qb->createNamedParameter('created', IQueryBuilder::PARAM_STR),
            'created_at' => $qb->createNamedParameter($nowMs, IQueryBuilder::PARAM_INT),
            'updated_at' => $qb->createNamedParameter($nowMs, IQueryBuilder::PARAM_INT),
            'pushed_count' => $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT),
            'pulled_count' => $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT),
            'applied_upserts' => $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT),
            'applied_deletes' => $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT),
            'applied_skipped' => $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT),
            'conflicts' => $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT),
        ]);
        $qb->executeStatement();

        return [
            'session_id' => $sessionId,
            'user_id' => $userId,
            'device_id' => $deviceId,
            'status' => 'created',
            'created_at' => $nowMs,
            'updated_at' => $nowMs,
            'pushed_count' => 0,
            'pulled_count' => 0,
            'applied_upserts' => 0,
            'applied_deletes' => 0,
            'applied_skipped' => 0,
            'conflicts' => 0,
        ];
    }

    /**
     * Updates the status of a session.
     */
    public function updateStatus(
        string $sessionId,
        string $userId,
        string $status,
        int $nowMs,
    ): void {
        $qb = $this->db->getQueryBuilder();
        $qb->update(self::TABLE)
            ->set('status', $qb->createNamedParameter($status, IQueryBuilder::PARAM_STR))
            ->set('updated_at', $qb->createNamedParameter($nowMs, IQueryBuilder::PARAM_INT))
            ->where($qb->expr()->eq('id', $qb->createNamedParameter($sessionId, IQueryBuilder::PARAM_STR)))
            ->andWhere($qb->expr()->eq('user_id', $qb->createNamedParameter($userId, IQueryBuilder::PARAM_STR)));
        $qb->executeStatement();
    }

    /**
     * Closes a session with diagnostics.
     *
     * @param array{pushed_count?: int, pulled_count?: int, applied_upserts?: int, applied_deletes?: int, applied_skipped?: int, conflicts?: int, error?: string} $diagnostics
     */
    public function complete(
        string $sessionId,
        string $userId,
        string $status,
        int $nowMs,
        array $diagnostics = [],
    ): void {
        $qb = $this->db->getQueryBuilder();
        $qb->update(self::TABLE)
            ->set('status', $qb->createNamedParameter($status, IQueryBuilder::PARAM_STR))
            ->set('updated_at', $qb->createNamedParameter($nowMs, IQueryBuilder::PARAM_INT))
            ->set('completed_at', $qb->createNamedParameter($nowMs, IQueryBuilder::PARAM_INT))
            ->set('pushed_count', $qb->createNamedParameter($diagnostics['pushed_count'] ?? 0, IQueryBuilder::PARAM_INT))
            ->set('pulled_count', $qb->createNamedParameter($diagnostics['pulled_count'] ?? 0, IQueryBuilder::PARAM_INT))
            ->set('applied_upserts', $qb->createNamedParameter($diagnostics['applied_upserts'] ?? 0, IQueryBuilder::PARAM_INT))
            ->set('applied_deletes', $qb->createNamedParameter($diagnostics['applied_deletes'] ?? 0, IQueryBuilder::PARAM_INT))
            ->set('applied_skipped', $qb->createNamedParameter($diagnostics['applied_skipped'] ?? 0, IQueryBuilder::PARAM_INT))
            ->set('conflicts', $qb->createNamedParameter($diagnostics['conflicts'] ?? 0, IQueryBuilder::PARAM_INT))
            ->where($qb->expr()->eq('id', $qb->createNamedParameter($sessionId, IQueryBuilder::PARAM_STR)))
            ->andWhere($qb->expr()->eq('user_id', $qb->createNamedParameter($userId, IQueryBuilder::PARAM_STR)));

        if (isset($diagnostics['error'])) {
            $qb->set('error', $qb->createNamedParameter($diagnostics['error'], IQueryBuilder::PARAM_STR));
        }

        $qb->executeStatement();
    }

    /**
     * Loads a session by ID.
     *
     * @return array<string, mixed>|null
     */
    public function findById(string $sessionId, string $userId): ?array
    {
        $qb = $this->db->getQueryBuilder();
        $qb->select('*')
            ->from(self::TABLE)
            ->where($qb->expr()->eq('id', $qb->createNamedParameter($sessionId, IQueryBuilder::PARAM_STR)))
            ->andWhere($qb->expr()->eq('user_id', $qb->createNamedParameter($userId, IQueryBuilder::PARAM_STR)));

        $stmt = $qb->executeQuery();
        $row = $stmt->fetch();
        $stmt->closeCursor();

        if ($row === false) {
            return null;
        }

        return $this->mapRow($row);
    }

    /**
     * Loads the most recent sessions of a user.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findRecent(string $userId, int $limit = 20): array
    {
        $qb = $this->db->getQueryBuilder();
        $qb->select('*')
            ->from(self::TABLE)
            ->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId, IQueryBuilder::PARAM_STR)))
            ->orderBy('created_at', 'DESC')
            ->setMaxResults($limit);

        $stmt = $qb->executeQuery();
        $rows = $stmt->fetchAll();
        $stmt->closeCursor();

        return array_map(fn(array $row): array => $this->mapRow($row), $rows);
    }

    /**
     * Deletes old sessions (retention policy).
     */
    public function pruneOld(string $userId, int $olderThanMs): int
    {
        $qb = $this->db->getQueryBuilder();
        $qb->delete(self::TABLE)
            ->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId, IQueryBuilder::PARAM_STR)))
            ->andWhere($qb->expr()->lt('created_at', $qb->createNamedParameter($olderThanMs, IQueryBuilder::PARAM_INT)));

        return $qb->executeStatement();
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function mapRow(array $row): array
    {
        return [
            'session_id' => (string)$row['id'],
            'user_id' => (string)$row['user_id'],
            'device_id' => (string)$row['device_id'],
            'status' => (string)$row['status'],
            'created_at' => (int)$row['created_at'],
            'updated_at' => (int)$row['updated_at'],
            'completed_at' => $row['completed_at'] !== null ? (int)$row['completed_at'] : null,
            'error' => $row['error'],
            'pushed_count' => (int)$row['pushed_count'],
            'pulled_count' => (int)$row['pulled_count'],
            'applied_upserts' => (int)$row['applied_upserts'],
            'applied_deletes' => (int)$row['applied_deletes'],
            'applied_skipped' => (int)$row['applied_skipped'],
            'conflicts' => (int)$row['conflicts'],
        ];
    }
}

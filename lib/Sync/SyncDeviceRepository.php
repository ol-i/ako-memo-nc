<?php

declare(strict_types=1);

namespace OCA\Akomemo\Sync;

use OCP\IDBConnection;

class SyncDeviceRepository
{
    private const TABLE = 'akomemo_sync_devices';

    public function __construct(
        private IDBConnection $db,
    ) {}

    /**
     * @return array<int, array<string, mixed>>
     */
    public function findAllByUser(string $userId): array
    {
        $qb = $this->db->getQueryBuilder();
        $qb->select('device_id', 'device_name', 'platform', 'app_version', 'first_seen', 'last_seen', 'last_sync')
            ->from(self::TABLE)
            ->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
            ->orderBy('last_seen', 'DESC');
        $stmt = $qb->executeQuery();
        $rows = $stmt->fetchAll();
        $stmt->closeCursor();
        return $rows;
    }

    public function upsert(
        string $userId,
        string $deviceId,
        string $deviceName,
        string $platform,
        string $appVersion,
        int $nowMs,
    ): bool {
        $qb = $this->db->getQueryBuilder();
        $qb->update(self::TABLE)
            ->set('device_name', $qb->createNamedParameter($deviceName))
            ->set('platform', $qb->createNamedParameter($platform))
            ->set('app_version', $qb->createNamedParameter($appVersion))
            ->set('last_seen', $qb->createNamedParameter($nowMs))
            ->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
            ->andWhere($qb->expr()->eq('device_id', $qb->createNamedParameter($deviceId)));
        $affected = $qb->executeStatement();
        if ($affected > 0) {
            return true;
        }
        $qb = $this->db->getQueryBuilder();
        $qb->insert(self::TABLE)->values([
            'user_id' => $qb->createNamedParameter($userId),
            'device_id' => $qb->createNamedParameter($deviceId),
            'device_name' => $qb->createNamedParameter($deviceName),
            'platform' => $qb->createNamedParameter($platform),
            'app_version' => $qb->createNamedParameter($appVersion),
            'first_seen' => $qb->createNamedParameter($nowMs),
            'last_seen' => $qb->createNamedParameter($nowMs),
            'last_sync' => $qb->createNamedParameter(0),
        ]);
        $qb->executeStatement();
        return false;
    }

    public function touch(string $userId, string $deviceId, int $nowMs): void
    {
        $qb = $this->db->getQueryBuilder();
        $qb->update(self::TABLE)
            ->set('last_seen', $qb->createNamedParameter($nowMs))
            ->set('last_sync', $qb->createNamedParameter($nowMs))
            ->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
            ->andWhere($qb->expr()->eq('device_id', $qb->createNamedParameter($deviceId)));
        $qb->executeStatement();
    }
}

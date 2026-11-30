<?php

declare(strict_types=1);

namespace OCA\Akomemo\Db;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Mapper for the sync device table.
 * Not a QBMapper, since the composite PK has no autoincrement.
 */
class SyncDeviceMapper
{
    public function __construct(
        private IDBConnection $db,
    ) {}

    /** @return SyncDevice[] */
    public function findByUser(string $userId): array
    {
        $qb = $this->db->getQueryBuilder();
        $qb->select('*')
            ->from('akomemo_sync_devices')
            ->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId, IQueryBuilder::PARAM_STR)))
            ->orderBy('last_seen', 'DESC');
        $stmt = $qb->executeQuery();
        $devices = array_map(fn(array $row): SyncDevice => new SyncDevice(
            (string)$row['user_id'],
            (string)$row['device_id'],
            (string)$row['device_name'],
            (string)$row['platform'],
            (string)$row['app_version'],
            (int)$row['first_seen'],
            (int)$row['last_seen'],
            (int)$row['last_sync'],
        ), $stmt->fetchAll());
        $stmt->closeCursor();
        return $devices;
    }

    public function upsert(SyncDevice $device): void
    {
        $qb = $this->db->getQueryBuilder();
        $qb->update('akomemo_sync_devices')
            ->set('device_name', $qb->createNamedParameter($device->deviceName, IQueryBuilder::PARAM_STR))
            ->set('platform', $qb->createNamedParameter($device->platform, IQueryBuilder::PARAM_STR))
            ->set('app_version', $qb->createNamedParameter($device->appVersion, IQueryBuilder::PARAM_STR))
            ->set('last_seen', $qb->createNamedParameter($device->lastSeen, IQueryBuilder::PARAM_INT))
            ->set('last_sync', $qb->createNamedParameter($device->lastSync, IQueryBuilder::PARAM_INT))
            ->where($qb->expr()->eq('user_id', $qb->createNamedParameter($device->userId, IQueryBuilder::PARAM_STR)))
            ->andWhere($qb->expr()->eq('device_id', $qb->createNamedParameter($device->deviceId, IQueryBuilder::PARAM_STR)));
        $affected = $qb->executeStatement();

        if ($affected === 0) {
            $qb = $this->db->getQueryBuilder();
            $qb->insert('akomemo_sync_devices')->values([
                'user_id' => $qb->createNamedParameter($device->userId, IQueryBuilder::PARAM_STR),
                'device_id' => $qb->createNamedParameter($device->deviceId, IQueryBuilder::PARAM_STR),
                'device_name' => $qb->createNamedParameter($device->deviceName, IQueryBuilder::PARAM_STR),
                'platform' => $qb->createNamedParameter($device->platform, IQueryBuilder::PARAM_STR),
                'app_version' => $qb->createNamedParameter($device->appVersion, IQueryBuilder::PARAM_STR),
                'first_seen' => $qb->createNamedParameter($device->firstSeen, IQueryBuilder::PARAM_INT),
                'last_seen' => $qb->createNamedParameter($device->lastSeen, IQueryBuilder::PARAM_INT),
                'last_sync' => $qb->createNamedParameter($device->lastSync, IQueryBuilder::PARAM_INT),
            ]);
            $qb->executeStatement();
        }
    }

    public function touch(string $userId, string $deviceId, int $nowMs): void
    {
        $qb = $this->db->getQueryBuilder();
        $qb->update('akomemo_sync_devices')
            ->set('last_seen', $qb->createNamedParameter($nowMs, IQueryBuilder::PARAM_INT))
            ->set('last_sync', $qb->createNamedParameter($nowMs, IQueryBuilder::PARAM_INT))
            ->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId, IQueryBuilder::PARAM_STR)))
            ->andWhere($qb->expr()->eq('device_id', $qb->createNamedParameter($deviceId, IQueryBuilder::PARAM_STR)));
        $qb->executeStatement();
    }
}

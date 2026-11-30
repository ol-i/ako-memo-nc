<?php

declare(strict_types=1);

namespace OCA\Akomemo\Db;

/**
 * SyncDevice - no autoincrement PK, but a composite PK (user_id, device_id).
 * Therefore not an Entity class, but a simple DTO.
 */
class SyncDevice implements \JsonSerializable
{
    public function __construct(
        public string $userId,
        public string $deviceId,
        public string $deviceName = '',
        public string $platform = '',
        public string $appVersion = '',
        public int $firstSeen = 0,
        public int $lastSeen = 0,
        public int $lastSync = 0,
    ) {}

    public function jsonSerialize(): array
    {
        return [
            'user_id' => $this->userId,
            'device_id' => $this->deviceId,
            'device_name' => $this->deviceName,
            'platform' => $this->platform,
            'app_version' => $this->appVersion,
            'first_seen' => $this->firstSeen,
            'last_seen' => $this->lastSeen,
            'last_sync' => $this->lastSync,
        ];
    }
}

<?php

declare(strict_types=1);

namespace OCA\Akomemo\Tests\Sync;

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
use OCA\Akomemo\Sync\SyncDeviceRepository;
use OCA\Akomemo\Sync\SyncEntityRepository;
use OCA\Akomemo\Sync\SyncService;
use OCA\Akomemo\Sync\SyncSessionRepository;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;

class SyncServiceTest extends TestCase
{
    private SyncService $service;
    private IDBConnection $db;
    private string $userId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->db = \OC::$server->get(IDBConnection::class);
        $this->userId = 'phpunit-sync-' . uniqid();

        // The SyncService constructor expects 17 dependencies. All of them can
        // be resolved via autowiring from the Nextcloud container (same
        // Same approach as in EntityServiceTest).
        $this->service = new SyncService(
            $this->db,
            \OC::$server->get(SyncEntityRepository::class),
            \OC::$server->get(SyncDeviceRepository::class),
            \OC::$server->get(SyncSessionRepository::class),
            \OC::$server->get(EntityService::class),
            \OC::$server->get(TopicMapper::class),
            \OC::$server->get(TagMapper::class),
            \OC::$server->get(TemplateMapper::class),
            \OC::$server->get(KnowledgeMapper::class),
            \OC::$server->get(TrainingMapper::class),
            \OC::$server->get(Sm2RecordMapper::class),
            \OC::$server->get(Sm2LogMapper::class),
            \OC::$server->get(FsrsRecordMapper::class),
            \OC::$server->get(FsrsLogMapper::class),
            \OC::$server->get(LeitnerRecordMapper::class),
            \OC::$server->get(LeitnerLogMapper::class),
            \OC::$server->get(TombstoneMapper::class),
        );
    }

    protected function tearDown(): void
    {
        try {
            $this->cleanupTestData();
        } catch (\Throwable) {
            // Ignorieren
        }
        parent::tearDown();
    }

    private function cleanupTestData(): void
    {
        $tables = [
            'akomemo_sync_entities',
            'akomemo_sync_devices',
            'akomemo_sync_sessions',
        ];
        foreach ($tables as $table) {
            try {
                $qb = $this->db->getQueryBuilder();
                $qb->delete($table)
                    ->where($qb->expr()->eq('user_id', $qb->createNamedParameter($this->userId)));
                $qb->executeStatement();
            } catch (\Throwable) {
                // Table may not exist
            }
        }
    }

    public function testGetStatusReturnsOk(): void
    {
        $status = $this->service->getStatus($this->userId);

        $this->assertEquals('ok', $status['status']);
        $this->assertIsInt($status['server_time']);
        $this->assertIsArray($status['devices']);
        $this->assertIsInt($status['last_server_timestamp']);
    }

    public function testPushEntitiesAcceptsNewEntity(): void
    {
        $nowMs = (int)(microtime(true) * 1000);

        $result = $this->service->pushEntities($this->userId, 'test-device', [
            [
                'id' => 'test-entity-1',
                'entity_type' => 'topic',
                'data' => ['label' => 'Test Topic'],
                'last_modified' => $nowMs,
                'deleted' => false,
            ],
        ]);

        $this->assertEquals(1, $result['accepted']);
        $this->assertEquals(0, $result['conflicts']);
        $this->assertCount(1, $result['results']);
        $this->assertTrue($result['results'][0]['accepted']);
    }

    public function testPushEntitiesLastModifiedWins(): void
    {
        $nowMs = (int)(microtime(true) * 1000);

        // Erste Version pushen
        $this->service->pushEntities($this->userId, 'device-1', [
            [
                'id' => 'entity-1',
                'entity_type' => 'topic',
                'data' => ['label' => 'Version 1'],
                'last_modified' => $nowMs - 1000,
                'deleted' => false,
            ],
        ]);

        // Push a newer version (should be accepted)
        $result2 = $this->service->pushEntities($this->userId, 'device-2', [
            [
                'id' => 'entity-1',
                'entity_type' => 'topic',
                'data' => ['label' => 'Version 2'],
                'last_modified' => $nowMs,
                'deleted' => false,
            ],
        ]);
        $this->assertEquals(1, $result2['accepted']);

        // Push an older version (should be rejected as conflict)
        $result3 = $this->service->pushEntities($this->userId, 'device-3', [
            [
                'id' => 'entity-1',
                'entity_type' => 'topic',
                'data' => ['label' => 'Old Version'],
                'last_modified' => $nowMs - 2000,
                'deleted' => false,
            ],
        ]);
        $this->assertEquals(0, $result3['accepted']);
        $this->assertEquals(1, $result3['conflicts']);
    }

    public function testPushEntitiesIdenticalIsIgnored(): void
    {
        $nowMs = (int)(microtime(true) * 1000);

        $entity = [
            'id' => 'entity-1',
            'entity_type' => 'topic',
            'data' => ['label' => 'Same'],
            'last_modified' => $nowMs,
            'checksum' => 'same-checksum',
            'deleted' => false,
        ];

        $result1 = $this->service->pushEntities($this->userId, 'device-1', [$entity]);
        $this->assertEquals(1, $result1['accepted']);

        // Push the same entity again (should be ignored)
        $result2 = $this->service->pushEntities($this->userId, 'device-1', [$entity]);
        $this->assertEquals(0, $result2['accepted']);
        $this->assertEquals(0, $result2['conflicts']);
    }

    public function testPushTombstone(): void
    {
        $nowMs = (int)(microtime(true) * 1000);

        // Create entity
        $this->service->pushEntities($this->userId, 'device-1', [
            [
                'id' => 'entity-1',
                'entity_type' => 'topic',
                'data' => ['label' => 'To Delete'],
                'last_modified' => $nowMs - 1000,
                'deleted' => false,
            ],
        ]);

        // Tombstone pushen
        $result = $this->service->pushEntities($this->userId, 'device-1', [
            [
                'id' => 'entity-1',
                'entity_type' => 'topic',
                'data' => null,
                'last_modified' => $nowMs,
                'deleted' => true,
            ],
        ]);

        $this->assertEquals(1, $result['accepted']);
    }

    public function testPullEntitiesWithPagination(): void
    {
        $nowMs = (int)(microtime(true) * 1000);

        // Push multiple entities
        for ($i = 0; $i < 5; $i++) {
            $this->service->pushEntities($this->userId, 'device-1', [
                [
                    'id' => "entity-$i",
                    'entity_type' => 'topic',
                    'data' => ['label' => "Topic $i"],
                    'last_modified' => $nowMs + $i,
                    'deleted' => false,
                ],
            ]);
        }

        // Mit kleinem Limit pullen
        $result = $this->service->pullEntities($this->userId, 0, null, 3);
        $this->assertCount(3, $result['entities']);
        $this->assertEquals(3, $result['count']);
        $this->assertTrue($result['has_more']);

        // Pull the rest (cursor-based)
        $lastEntity = $result['entities'][count($result['entities']) - 1];
        $result2 = $this->service->pullEntities(
            $this->userId,
            $lastEntity['server_timestamp'],
            $lastEntity['id'],
            3,
        );
        $this->assertCount(2, $result2['entities']);
        $this->assertFalse($result2['has_more']);
    }

    public function testPullEntitiesRespectsSince(): void
    {
        // Push the first entity and capture its server-assigned cursor
        $result1 = $this->service->pushEntities($this->userId, 'device-1', [
            [
                'id' => 'entity-1',
                'entity_type' => 'topic',
                'data' => ['label' => 'Old'],
                'last_modified' => 1000,
                'deleted' => false,
            ],
        ]);

        $serverTs1 = $result1['results'][0]['server_timestamp'];

        // Push the second entity
        $this->service->pushEntities($this->userId, 'device-1', [
            [
                'id' => 'entity-2',
                'entity_type' => 'topic',
                'data' => ['label' => 'New'],
                'last_modified' => 2000,
                'deleted' => false,
            ],
        ]);

        // Pull entities strictly after the first entity's server_timestamp
        $result = $this->service->pullEntities($this->userId, $serverTs1, null, 10);

        // Now it should correctly return only the second entity
        $this->assertCount(1, $result['entities']);
        $this->assertEquals('entity-2', $result['entities'][0]['id']);
    }

    public function testRegisterDevice(): void
    {
        $timestamp = $this->service->registerDevice(
            $this->userId,
            'test-device',
            'Test Device',
            'linux',
            '1.0.0',
        );

        $this->assertIsInt($timestamp);
        $this->assertGreaterThan(0, $timestamp);

        // Check status -> device must appear
        $status = $this->service->getStatus($this->userId);
        $this->assertCount(1, $status['devices']);
        $this->assertEquals('test-device', $status['devices'][0]['device_id']);
    }

    public function testSyncNowWithEmptyState(): void
    {
        $result = $this->service->syncNow($this->userId);

        $this->assertArrayHasKey('pushed', $result);
        $this->assertArrayHasKey('pulled', $result);
        $this->assertArrayHasKey('applied', $result);
        $this->assertArrayHasKey('timestamp', $result);
        $this->assertEquals(0, $result['pushed']);
        $this->assertEquals(0, $result['pulled']);
    }

    public function testPullEntitiesEmptyResult(): void
    {
        $result = $this->service->pullEntities($this->userId, 0, null, 10);

        $this->assertCount(0, $result['entities']);
        $this->assertEquals(0, $result['count']);
        $this->assertFalse($result['has_more']);
    }
}

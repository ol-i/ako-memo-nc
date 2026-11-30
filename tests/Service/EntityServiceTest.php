<?php

declare(strict_types=1);

namespace OCA\Akomemo\Tests\Service;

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
use PHPUnit\Framework\TestCase;

class EntityServiceTest extends TestCase
{
    private EntityService $service;
    private IDBConnection $db;
    private string $userId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->db = \OC::$server->get(IDBConnection::class);
        $this->userId = 'phpunit-' . uniqid();

        $this->service = new EntityService(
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
            $this->db,
        );
    }

    protected function tearDown(): void
    {
        // Clean up test data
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
            'akomemo_knowledge_tags',
            'akomemo_training_topics',
            'akomemo_training_tags',
            'akomemo_sm2_record_trainings',
            'akomemo_fsrs_record_trainings',
            'akomemo_leitner_record_trainings',
            'akomemo_sm2_logs',
            'akomemo_fsrs_logs',
            'akomemo_leitner_logs',
            'akomemo_sm2_records',
            'akomemo_fsrs_records',
            'akomemo_leitner_records',
            'akomemo_knowledges',
            'akomemo_trainings',
            'akomemo_templates',
            'akomemo_topics',
            'akomemo_tags',
            'akomemo_tombstones',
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

    public function testSaveAndListTopics(): void
    {
        // Topic erstellen
        $topic = $this->service->save($this->userId, 'topic', [
            'label' => 'Test Topic',
        ]);

        $this->assertNotNull($topic->getId());
        $this->assertEquals('Test Topic', $topic->getLabel());
        $this->assertEquals($this->userId, $topic->getUserId());

        // Topic abrufen
        $fetched = $this->service->get($this->userId, 'topic', (string)$topic->getId());
        $this->assertNotNull($fetched);
        $this->assertEquals('Test Topic', $fetched->getLabel());

        // Fetch list
        $list = $this->service->list($this->userId, 'topic');
        $this->assertCount(1, $list);
        $this->assertEquals('Test Topic', $list[0]->getLabel());
    }

    public function testSaveAndListTags(): void
    {
        $tag = $this->service->save($this->userId, 'tag', [
            'label' => 'Test Tag',
        ]);

        $this->assertNotNull($tag->getId());
        $this->assertEquals('Test Tag', $tag->getLabel());

        $list = $this->service->list($this->userId, 'tag');
        $this->assertCount(1, $list);
    }

    public function testSaveAndListTemplates(): void
    {
        $template = $this->service->save($this->userId, 'template', [
            'title' => 'Test Template',
            'body' => '<p>Hello</p>',
            'typeCode' => 'html',
        ]);

        $this->assertNotNull($template->getId());
        $this->assertEquals('Test Template', $template->getTitle());

        $list = $this->service->list($this->userId, 'template');
        $this->assertCount(1, $list);
    }

    public function testSaveAndListKnowledges(): void
    {
        // Zuerst Topic erstellen
        $topic = $this->service->save($this->userId, 'topic', [
            'label' => 'Knowledge Topic',
        ]);

        // Knowledge erstellen
        $knowledge = $this->service->save($this->userId, 'knowledge', [
            'topicId' => (string)$topic->getId(),
            'title' => 'Test Card',
            'sideA' => 'Front',
            'sideB' => 'Back',
        ]);

        $this->assertNotNull($knowledge->getId());
        $this->assertEquals('Test Card', $knowledge->getTitle());
        $this->assertEquals((string)$topic->getId(), $knowledge->getTopicId());

        $list = $this->service->list($this->userId, 'knowledge');
        $this->assertCount(1, $list);
    }

    public function testSaveAndListTrainings(): void
    {
        $training = $this->service->save($this->userId, 'training', [
            'title' => 'Test Training',
            'algorithmOptions' => '{"type":"fsrs6"}',
        ]);

        $this->assertNotNull($training->getId());
        $this->assertEquals('Test Training', $training->getTitle());

        $list = $this->service->list($this->userId, 'training');
        $this->assertCount(1, $list);
    }

    public function testDeleteCreatesTombstone(): void
    {
        $topic = $this->service->save($this->userId, 'topic', [
            'label' => 'To Delete',
        ]);
        $topicId = (string)$topic->getId();

        $this->service->delete($this->userId, 'topic', $topicId);

        // Topic should no longer be findable
        $fetched = $this->service->get($this->userId, 'topic', $topicId);
        $this->assertNull($fetched);

        // Tombstone sollte existieren
        $tombstoneMapper = \OC::$server->get(TombstoneMapper::class);
        $this->assertTrue($tombstoneMapper->exists($this->userId, $topicId, 'topic'));
    }

    public function testLinkKnowledgeToTag(): void
    {
        $topic = $this->service->save($this->userId, 'topic', ['label' => 'T']);
        $tag = $this->service->save($this->userId, 'tag', ['label' => 'Tag']);
        $knowledge = $this->service->save($this->userId, 'knowledge', [
            'topicId' => (string)$topic->getId(),
            'title' => 'Card',
            'sideA' => 'A',
            'sideB' => 'B',
        ]);

        $this->service->link($this->userId, 'knowledge', (string)$knowledge->getId(), 'tag', (string)$tag->getId());

        // Check the link
        $knowledgeMapper = \OC::$server->get(KnowledgeMapper::class);
        $tagIds = $knowledgeMapper->getTagIds((string)$knowledge->getId());
        $this->assertContains((string)$tag->getId(), $tagIds);

        // Unlink
        $this->service->unlink($this->userId, 'knowledge', (string)$knowledge->getId(), 'tag', (string)$tag->getId());
        $tagIds = $knowledgeMapper->getTagIds((string)$knowledge->getId());
        $this->assertEmpty($tagIds);
    }

    public function testLinkTrainingToTopic(): void
    {
        $topic = $this->service->save($this->userId, 'topic', ['label' => 'T']);
        $training = $this->service->save($this->userId, 'training', ['title' => 'Tr']);

        $this->service->link($this->userId, 'training', (string)$training->getId(), 'topic', (string)$topic->getId());

        $trainingMapper = \OC::$server->get(TrainingMapper::class);
        $topicIds = $trainingMapper->getTopicIds((string)$training->getId());
        $this->assertContains((string)$topic->getId(), $topicIds);
    }

    public function testListPaginatedTopics(): void
    {
        // Mehrere Topics erstellen
        for ($i = 0; $i < 5; $i++) {
            $this->service->save($this->userId, 'topic', ['label' => "Topic $i"]);
        }

        $result = $this->service->listPaginated($this->userId, 'topic', [], 3);

        $this->assertCount(3, $result['entities']);
        $this->assertTrue($result['has_more']);
        $this->assertNotNull($result['next_cursor']);

        // Next page
        $result2 = $this->service->listPaginated($this->userId, 'topic', [], 3, $result['next_cursor']);
        $this->assertCount(2, $result2['entities']);
        $this->assertFalse($result2['has_more']);
        $this->assertNull($result2['next_cursor']);
    }

    public function testListPaginatedWithTopicFilter(): void
    {
        $topic1 = $this->service->save($this->userId, 'topic', ['label' => 'Topic A']);
        $topic2 = $this->service->save($this->userId, 'topic', ['label' => 'Topic B']);

        $this->service->save($this->userId, 'knowledge', [
            'topicId' => (string)$topic1->getId(),
            'title' => 'Card in A',
            'sideA' => 'A',
            'sideB' => 'B',
        ]);
        $this->service->save($this->userId, 'knowledge', [
            'topicId' => (string)$topic2->getId(),
            'title' => 'Card in B',
            'sideA' => 'A',
            'sideB' => 'B',
        ]);

        $result = $this->service->listPaginated($this->userId, 'knowledge', [
            'topics' => [(string)$topic1->getId()],
        ]);

        $this->assertCount(1, $result['entities']);
        $this->assertEquals('Card in A', $result['entities'][0]['title']);
    }

    public function testListPaginatedWithSearchFilter(): void
    {
        $topic = $this->service->save($this->userId, 'topic', ['label' => 'T']);

        $this->service->save($this->userId, 'knowledge', [
            'topicId' => (string)$topic->getId(),
            'title' => 'JavaScript Basics',
            'sideA' => 'What is JS?',
            'sideB' => 'A language',
        ]);
        $this->service->save($this->userId, 'knowledge', [
            'topicId' => (string)$topic->getId(),
            'title' => 'Python Basics',
            'sideA' => 'What is Python?',
            'sideB' => 'A language',
        ]);

        $result = $this->service->listPaginated($this->userId, 'knowledge', [
            'search' => 'JavaScript',
        ]);

        $this->assertCount(1, $result['entities']);
        $this->assertEquals('JavaScript Basics', $result['entities'][0]['title']);
    }

    public function testUnknownEntityTypeThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->service->list($this->userId, 'invalid_type');
    }

    public function testUpdateExistingEntity(): void
    {
        $topic = $this->service->save($this->userId, 'topic', ['label' => 'Original']);
        $topicId = (string)$topic->getId();

        // Update
        $updated = $this->service->save($this->userId, 'topic', [
            'id' => $topicId,
            'label' => 'Updated',
        ]);

        $this->assertEquals($topicId, (string)$updated->getId());
        $this->assertEquals('Updated', $updated->getLabel());

        // Check that only one topic exists
        $list = $this->service->list($this->userId, 'topic');
        $this->assertCount(1, $list);
        $this->assertEquals('Updated', $list[0]->getLabel());
    }
}

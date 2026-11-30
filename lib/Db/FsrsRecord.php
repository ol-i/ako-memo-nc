<?php

declare(strict_types=1);

namespace OCA\Akomemo\Db;

use OCP\AppFramework\Db\Entity;

/**
 * @method string getUserId()
 * @method void setUserId(string $userId)
 * @method string getCreatedAt()
 * @method void setCreatedAt(string $createdAt)
 * @method string getModifiedAt()
 * @method void setModifiedAt(string $modifiedAt)
 * @method string getKnowledgeId()
 * @method void setKnowledgeId(string $knowledgeId)
 * @method int getMode()
 * @method void setMode(int $mode)
 * @method string getDue()
 * @method void setDue(string $due)
 * @method float getStability()
 * @method void setStability(float $stability)
 * @method float getDifficulty()
 * @method void setDifficulty(float $difficulty)
 * @method int getElapsedDays()
 * @method void setElapsedDays(int $elapsedDays)
 * @method int getScheduledDays()
 * @method void setScheduledDays(int $scheduledDays)
 * @method int getLearningSteps()
 * @method void setLearningSteps(int $learningSteps)
 * @method int getRepetition()
 * @method void setRepetition(int $repetition)
 * @method int getLapses()
 * @method void setLapses(int $lapses)
 * @method int getStatusCode()
 * @method void setStatusCode(int $statusCode)
 * @method string|null getLastReview()
 * @method void setLastReview(?string $lastReview)
 * @method bool getSuspended()
 * @method void setSuspended(bool $suspended)
 */
class FsrsRecord extends Entity implements \JsonSerializable
{
    protected string $userId = '';
    protected string $createdAt = '';
    protected string $modifiedAt = '';
    protected string $knowledgeId = '';
    protected int $mode = 0;
    protected string $due = '';
    protected float $stability = 0.0;
    protected float $difficulty = 0.0;
    protected int $elapsedDays = 0;
    protected int $scheduledDays = 0;
    protected int $learningSteps = 0;
    protected int $repetition = 0;
    protected int $lapses = 0;
    protected int $statusCode = 0;
    protected ?string $lastReview = null;
    protected bool $suspended = false;

    public function __construct()
    {
        $this->addType('id', 'string');
        $this->addType('userId', 'string');
        $this->addType('createdAt', 'string');
        $this->addType('modifiedAt', 'string');
        $this->addType('knowledgeId', 'string');
        $this->addType('mode', 'integer');
        $this->addType('due', 'string');
        $this->addType('stability', 'float');
        $this->addType('difficulty', 'float');
        $this->addType('elapsedDays', 'integer');
        $this->addType('scheduledDays', 'integer');
        $this->addType('learningSteps', 'integer');
        $this->addType('repetition', 'integer');
        $this->addType('lapses', 'integer');
        $this->addType('statusCode', 'integer');
        $this->addType('lastReview', 'string');
        $this->addType('suspended', 'boolean');
    }

    public function jsonSerialize(): array
    {
        return [
            'id' => (string)$this->getId(),
            'user_id' => $this->getUserId(),
            'created_at' => $this->getCreatedAt(),
            'modified_at' => $this->getModifiedAt(),
            'knowledge_id' => $this->getKnowledgeId(),
            'mode' => $this->getMode(),
            'due' => $this->getDue(),
            'stability' => $this->getStability(),
            'difficulty' => $this->getDifficulty(),
            'elapsed_days' => $this->getElapsedDays(),
            'scheduled_days' => $this->getScheduledDays(),
            'learning_steps' => $this->getLearningSteps(),
            'repetition' => $this->getRepetition(),
            'lapses' => $this->getLapses(),
            'status_code' => $this->getStatusCode(),
            'last_review' => $this->getLastReview(),
            'suspended' => $this->getSuspended(),
        ];
    }
}

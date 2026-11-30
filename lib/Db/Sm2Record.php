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
 * @method int getInterval()
 * @method void setInterval(int $interval)
 * @method int getRepetition()
 * @method void setRepetition(int $repetition)
 * @method float getFactor()
 * @method void setFactor(float $factor)
 * @method string|null getLastReview()
 * @method void setLastReview(?string $lastReview)
 * @method string getNextDue()
 * @method void setNextDue(string $nextDue)
 */
class Sm2Record extends Entity implements \JsonSerializable
{
    protected string $userId = '';
    protected string $createdAt = '';
    protected string $modifiedAt = '';
    protected string $knowledgeId = '';
    protected int $mode = 0;
    protected int $interval = 1;
    protected int $repetition = 0;
    protected float $factor = 2.5;
    protected ?string $lastReview = null;
    protected string $nextDue = '';

    public function __construct()
    {
        $this->addType('id', 'string');
        $this->addType('userId', 'string');
        $this->addType('createdAt', 'string');
        $this->addType('modifiedAt', 'string');
        $this->addType('knowledgeId', 'string');
        $this->addType('mode', 'integer');
        $this->addType('interval', 'integer');
        $this->addType('repetition', 'integer');
        $this->addType('factor', 'float');
        $this->addType('lastReview', 'string');
        $this->addType('nextDue', 'string');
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
            'interval' => $this->getInterval(),
            'repetition' => $this->getRepetition(),
            'factor' => $this->getFactor(),
            'last_review' => $this->getLastReview(),
            'next_due' => $this->getNextDue(),
        ];
    }
}

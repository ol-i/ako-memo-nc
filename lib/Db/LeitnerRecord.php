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
 * @method int getBoxNo()
 * @method void setBoxNo(int $boxNo)
 * @method string|null getLastReviewed()
 * @method void setLastReviewed(?string $lastReviewed)
 * @method string|null getNextDue()
 * @method void setNextDue(?string $nextDue)
 */
class LeitnerRecord extends Entity implements \JsonSerializable
{
    protected string $userId = '';
    protected string $createdAt = '';
    protected string $modifiedAt = '';
    protected string $knowledgeId = '';
    protected int $mode = 0;
    protected int $boxNo = 0;
    protected ?string $lastReviewed = null;
    protected ?string $nextDue = null;

    public function __construct()
    {
        $this->addType('id', 'string');
        $this->addType('userId', 'string');
        $this->addType('createdAt', 'string');
        $this->addType('modifiedAt', 'string');
        $this->addType('knowledgeId', 'string');
        $this->addType('mode', 'integer');
        $this->addType('boxNo', 'integer');
        $this->addType('lastReviewed', 'string');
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
            'box_no' => $this->getBoxNo(),
            'last_reviewed' => $this->getLastReviewed(),
            'next_due' => $this->getNextDue(),
        ];
    }
}

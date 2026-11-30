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
 * @method string getLeitnerRecordId()
 * @method void setLeitnerRecordId(string $leitnerRecordId)
 * @method int getKnew()
 * @method void setKnew(int $knew)
 * @method string getStartTime()
 * @method void setStartTime(string $startTime)
 * @method string getStopTime()
 * @method void setStopTime(string $stopTime)
 */
class LeitnerLog extends Entity implements \JsonSerializable
{
    protected string $userId = '';
    protected string $createdAt = '';
    protected string $modifiedAt = '';
    protected string $leitnerRecordId = '';
    protected int $knew = 0;
    protected string $startTime = '';
    protected string $stopTime = '';

    public function __construct()
    {
        $this->addType('id', 'string');
        $this->addType('userId', 'string');
        $this->addType('createdAt', 'string');
        $this->addType('modifiedAt', 'string');
        $this->addType('leitnerRecordId', 'string');
        $this->addType('knew', 'integer');
        $this->addType('startTime', 'string');
        $this->addType('stopTime', 'string');
    }

    public function jsonSerialize(): array
    {
        return [
            'id' => (string)$this->getId(),
            'user_id' => $this->getUserId(),
            'created_at' => $this->getCreatedAt(),
            'modified_at' => $this->getModifiedAt(),
            'leitner_record_id' => $this->getLeitnerRecordId(),
            'knew' => $this->getKnew(),
            'start_time' => $this->getStartTime(),
            'stop_time' => $this->getStopTime(),
        ];
    }
}

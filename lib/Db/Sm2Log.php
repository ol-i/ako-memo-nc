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
 * @method string getSm2RecordId()
 * @method void setSm2RecordId(string $sm2RecordId)
 * @method int getGrade()
 * @method void setGrade(int $grade)
 * @method string getStartTime()
 * @method void setStartTime(string $startTime)
 * @method string getStopTime()
 * @method void setStopTime(string $stopTime)
 */
class Sm2Log extends Entity implements \JsonSerializable
{
    protected string $userId = '';
    protected string $createdAt = '';
    protected string $modifiedAt = '';
    protected string $sm2RecordId = '';
    protected int $grade = 0;
    protected string $startTime = '';
    protected string $stopTime = '';

    public function __construct()
    {
        $this->addType('id', 'string');
        $this->addType('userId', 'string');
        $this->addType('createdAt', 'string');
        $this->addType('modifiedAt', 'string');
        $this->addType('sm2RecordId', 'string');
        $this->addType('grade', 'integer');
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
            'sm2_record_id' => $this->getSm2RecordId(),
            'grade' => $this->getGrade(),
            'start_time' => $this->getStartTime(),
            'stop_time' => $this->getStopTime(),
        ];
    }
}

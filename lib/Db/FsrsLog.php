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
 * @method string getFsrsRecordId()
 * @method void setFsrsRecordId(string $fsrsRecordId)
 * @method int getRating()
 * @method void setRating(int $rating)
 * @method int getStatusCode()
 * @method void setStatusCode(int $statusCode)
 * @method string getDue()
 * @method void setDue(string $due)
 * @method float getStability()
 * @method void setStability(float $stability)
 * @method float getDifficulty()
 * @method void setDifficulty(float $difficulty)
 * @method int getElapsedDays()
 * @method void setElapsedDays(int $elapsedDays)
 * @method int getLastElapsedDays()
 * @method void setLastElapsedDays(int $lastElapsedDays)
 * @method int getScheduledDays()
 * @method void setScheduledDays(int $scheduledDays)
 * @method int getLearningSteps()
 * @method void setLearningSteps(int $learningSteps)
 * @method string getReview()
 * @method void setReview(string $review)
 * @method int getDuration()
 * @method void setDuration(int $duration)
 * @method string getStartTime()
 * @method void setStartTime(string $startTime)
 * @method string getStopTime()
 * @method void setStopTime(string $stopTime)
 */
class FsrsLog extends Entity implements \JsonSerializable
{
    protected string $userId = '';
    protected string $createdAt = '';
    protected string $modifiedAt = '';
    protected string $fsrsRecordId = '';
    protected int $rating = 0;
    protected int $statusCode = 0;
    protected string $due = '';
    protected float $stability = 0.0;
    protected float $difficulty = 0.0;
    protected int $elapsedDays = 0;
    protected int $lastElapsedDays = 0;
    protected int $scheduledDays = 0;
    protected int $learningSteps = 0;
    protected string $review = '';
    protected int $duration = 0;
    protected string $startTime = '';
    protected string $stopTime = '';

    public function __construct()
    {
        $this->addType('id', 'string');
        $this->addType('userId', 'string');
        $this->addType('createdAt', 'string');
        $this->addType('modifiedAt', 'string');
        $this->addType('fsrsRecordId', 'string');
        $this->addType('rating', 'integer');
        $this->addType('statusCode', 'integer');
        $this->addType('due', 'string');
        $this->addType('stability', 'float');
        $this->addType('difficulty', 'float');
        $this->addType('elapsedDays', 'integer');
        $this->addType('lastElapsedDays', 'integer');
        $this->addType('scheduledDays', 'integer');
        $this->addType('learningSteps', 'integer');
        $this->addType('review', 'string');
        $this->addType('duration', 'integer');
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
            'fsrs_record_id' => $this->getFsrsRecordId(),
            'rating' => $this->getRating(),
            'status_code' => $this->getStatusCode(),
            'due' => $this->getDue(),
            'stability' => $this->getStability(),
            'difficulty' => $this->getDifficulty(),
            'elapsed_days' => $this->getElapsedDays(),
            'last_elapsed_days' => $this->getLastElapsedDays(),
            'scheduled_days' => $this->getScheduledDays(),
            'learning_steps' => $this->getLearningSteps(),
            'review' => $this->getReview(),
            'duration' => $this->getDuration(),
            'start_time' => $this->getStartTime(),
            'stop_time' => $this->getStopTime(),
        ];
    }
}

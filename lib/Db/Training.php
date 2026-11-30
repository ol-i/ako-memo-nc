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
 * @method string getTitle()
 * @method void setTitle(string $title)
 * @method string|null getAlgorithmOptions()
 * @method void setAlgorithmOptions(?string $algorithmOptions)
 * @method int getStatusCode()
 * @method void setStatusCode(int $statusCode)
 */
class Training extends Entity implements \JsonSerializable
{
    protected string $userId = '';
    protected string $createdAt = '';
    protected string $modifiedAt = '';
    protected string $title = '';
    /**
     * The DB column `algorithm_options` is nullable (TEXT NOT NULL = false).
     * QBMapper::insert() only writes explicitly set fields; a new
     * A training without algorithmOptions leaves the column NULL. When reading
     * via fromRow() the property must be able to hold null, otherwise:
     * "Cannot assign null to property of type string".
     */
    protected ?string $algorithmOptions = null;
    protected int $statusCode = 0;

    public function __construct()
    {
        $this->addType('id', 'string');
        $this->addType('userId', 'string');
        $this->addType('createdAt', 'string');
        $this->addType('modifiedAt', 'string');
        $this->addType('title', 'string');
        $this->addType('algorithmOptions', 'string');
        $this->addType('statusCode', 'integer');
    }

    public function jsonSerialize(): array
    {
        return [
            'id' => (string)$this->getId(),
            'user_id' => $this->getUserId(),
            'created_at' => $this->getCreatedAt(),
            'modified_at' => $this->getModifiedAt(),
            'title' => $this->getTitle(),
            'algorithm_options' => $this->getAlgorithmOptions(),
            'status_code' => $this->getStatusCode(),
        ];
    }
}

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
 * @method string getEntityId()
 * @method void setEntityId(string $entityId)
 * @method string getEntityType()
 * @method void setEntityType(string $entityType)
 */
class Tombstone extends Entity implements \JsonSerializable
{
    /**
     * Default values are required: Nextcloud's Entity::setter() reads the
     * property before assignment. Without a default, PHP throws
     * "must not be accessed before initialization" (see all other
     * entities of this app, which also set defaults).
     */
    protected string $userId = '';
    protected string $createdAt = '';
    protected string $modifiedAt = '';
    protected string $entityId = '';
    protected string $entityType = '';

    public function __construct()
    {
        $this->addType('userId', 'string');
        $this->addType('createdAt', 'string');
        $this->addType('modifiedAt', 'string');
        $this->addType('entityId', 'string');
        $this->addType('entityType', 'string');
    }

    public function jsonSerialize(): array
    {
        return [
            'id' => (string)$this->getId(),
            'user_id' => $this->getUserId(),
            'created_at' => $this->getCreatedAt(),
            'modified_at' => $this->getModifiedAt(),
            'entity_id' => $this->getEntityId(),
            'entity_type' => $this->getEntityType(),
        ];
    }
}

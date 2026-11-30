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
 * @method string getBody()
 * @method void setBody(string $body)
 * @method int getTypeCode()
 * @method void setTypeCode(int $typeCode)
 */
class Template extends Entity implements \JsonSerializable
{
    protected string $userId = '';
    protected string $createdAt = '';
    protected string $modifiedAt = '';
    protected string $title = '';
    protected string $body = '';
    protected int $typeCode = 0;

    public function __construct()
    {
        $this->addType('id', 'string');
        $this->addType('userId', 'string');
        $this->addType('createdAt', 'string');
        $this->addType('modifiedAt', 'string');
        $this->addType('title', 'string');
        $this->addType('body', 'string');
        $this->addType('typeCode', 'integer');
    }

    public function jsonSerialize(): array
    {
        return [
            'id' => (string)$this->getId(),
            'user_id' => $this->getUserId(),
            'created_at' => $this->getCreatedAt(),
            'modified_at' => $this->getModifiedAt(),
            'title' => $this->getTitle(),
            'body' => $this->getBody(),
            'type_code' => $this->getTypeCode(),
        ];
    }
}

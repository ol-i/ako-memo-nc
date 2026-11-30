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
 * @method string getTopicId()
 * @method void setTopicId(string $topicId)
 * @method string getTitle()
 * @method void setTitle(string $title)
 * @method string getSideA()
 * @method void setSideA(string $sideA)
 * @method string getSideB()
 * @method void setSideB(string $sideB)
 * @method string|null getTemplateAId()
 * @method void setTemplateAId(?string $templateAId)
 * @method string|null getTemplateBId()
 * @method void setTemplateBId(?string $templateBId)
 * @method int getTypeCode()
 * @method void setTypeCode(int $typeCode)
 * @method int getStatusCode()
 * @method void setStatusCode(int $statusCode)
 */
class Knowledge extends Entity implements \JsonSerializable
{
    protected string $userId = '';
    protected string $createdAt = '';
    protected string $modifiedAt = '';
    protected string $topicId = '';
    protected string $title = '';
    protected string $sideA = '';
    protected string $sideB = '';
    protected ?string $templateAId = null;
    protected ?string $templateBId = null;
    protected int $typeCode = 0;
    protected int $statusCode = 0;

    public function __construct()
    {
        $this->addType('id', 'string');
        $this->addType('userId', 'string');
        $this->addType('createdAt', 'string');
        $this->addType('modifiedAt', 'string');
        $this->addType('topicId', 'string');
        $this->addType('title', 'string');
        $this->addType('sideA', 'string');
        $this->addType('sideB', 'string');
        $this->addType('templateAId', 'string');
        $this->addType('templateBId', 'string');
        $this->addType('typeCode', 'integer');
        $this->addType('statusCode', 'integer');
    }

    public function jsonSerialize(): array
    {
        return [
            'id' => (string)$this->getId(),
            'user_id' => $this->getUserId(),
            'created_at' => $this->getCreatedAt(),
            'modified_at' => $this->getModifiedAt(),
            'topic_id' => $this->getTopicId(),
            'title' => $this->getTitle(),
            'side_a' => $this->getSideA(),
            'side_b' => $this->getSideB(),
            'template_a_id' => $this->getTemplateAId(),
            'template_b_id' => $this->getTemplateBId(),
            'type_code' => $this->getTypeCode(),
            'status_code' => $this->getStatusCode(),
        ];
    }
}

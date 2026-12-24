<?php

/*
 * This file is part of the Austral Seo Bundle package.
 *
 * (c) Austral <support@austral.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Austral\SeoBundle\Entity;

use Austral\EntityBundle\Entity\Entity;
use Austral\SeoBundle\Entity\Interfaces\JsonLdMappingInterface;
use Austral\SeoBundle\Entity\Interfaces\JsonLdMappingObjectInterface;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\Uuid;

/**
 * Austral Json Ld Mapping Object.
 *
 * A page chosen for a mapping (the identifier of an object of its class). The entity of the application extends it
 * (src/Skeleton/Entity/JsonLdMappingObject.php). A copy is a new page chosen, for the copy of its mapping.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends Entity<object>
 */
#[ORM\MappedSuperclass]
abstract class JsonLdMappingObject extends Entity implements JsonLdMappingObjectInterface
{
  /**
   * @var string
   */
  #[ORM\Column(name: 'id', type: Types::STRING, length: 40)]
  #[ORM\Id]
  protected string $id;

  /**
   * @var JsonLdMappingInterface|null
   */
  #[ORM\ManyToOne(targetEntity: JsonLdMappingInterface::class, inversedBy: 'objects')]
  #[ORM\JoinColumn(name: 'mapping_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
  protected ?JsonLdMappingInterface $mapping = null;

  /**
   * @var string
   */
  #[ORM\Column(name: 'object_id', type: Types::STRING, length: 64, nullable: false)]
  protected string $objectId = '';

  /**
   * JsonLdMappingObject constructor
   */
  public function __construct()
  {
    parent::__construct();
    $this->id = Uuid::uuid4()->toString();
  }

  /**
   * A copy is a new page chosen, with an identifier of its own.
   *
   * @return void
   */
  public function __clone()
  {
    $this->id = Uuid::uuid4()->toString();
  }

  /**
   * {@inheritDoc}
   */
  public function __toString(): string
  {
    return $this->objectId;
  }

  /**
   * {@inheritDoc}
   */
  public function getMapping(): ?JsonLdMappingInterface
  {
    return $this->mapping;
  }

  /**
   * {@inheritDoc}
   */
  public function setMapping(?JsonLdMappingInterface $mapping): static
  {
    $this->mapping = $mapping;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getObjectId(): string
  {
    return $this->objectId;
  }

  /**
   * {@inheritDoc}
   */
  public function setObjectId(string $objectId): static
  {
    $this->objectId = $objectId;

    return $this;
  }
}

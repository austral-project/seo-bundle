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

use Austral\Contracts\Translate\TranslateChildInterface;
use Austral\EntityBundle\Entity\Entity;
use Austral\EntityBundle\Entity\Traits\EntityTimestampableTrait;
use Austral\EntityTranslateBundle\Entity\Traits\EntityTranslateMasterTrait;
use Austral\SeoBundle\Entity\Interfaces\JsonLdMappingInterface;
use Austral\SeoBundle\Entity\Interfaces\JsonLdMappingObjectInterface;
use Austral\SeoBundle\Entity\Interfaces\JsonLdMappingTranslateInterface;
use Austral\SeoBundle\Entity\Interfaces\UrlParameterInterface;
use Austral\SeoBundle\Enum\JsonLdMappingTarget;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\Uuid;

/**
 * Austral Json Ld Mapping.
 *
 * The entity of the application extends it (src/Skeleton/Entity/JsonLdMapping.php) and gives the class of its
 * translations (getTranslateClassname()). Its target (target, saved: set when the mapping is created, then fixed): the
 * site (no class, no URL), a class (objectClass: every page of the class, or only the pages chosen, its objects: all
 * their languages and URLs) or a URL (its page, the class and its only object, set when the mapping is created; then
 * urlParameter, a URL of this page, which also sets objectClass to the class of its object). The sub-type and
 * the fixed values that are not texts are kept in the values (key "@type", "value"), the texts in the translations. A
 * copy (duplicate) has a copy of each page chosen.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends Entity<object>
 */
#[ORM\MappedSuperclass]
abstract class JsonLdMapping extends Entity implements JsonLdMappingInterface
{
  /** @use EntityTranslateMasterTrait<object> */
  use EntityTranslateMasterTrait;
  use EntityTimestampableTrait;

  /**
   * @var string
   */
  #[ORM\Column(name: 'id', type: Types::STRING, length: 40)]
  #[ORM\Id]
  protected string $id;

  /**
   * @var Collection<int, TranslateChildInterface<object>>
   */
  #[ORM\OneToMany(targetEntity: JsonLdMappingTranslateInterface::class, mappedBy: 'master', cascade: ['persist', 'remove'])]
  protected Collection $translates;

  /**
   * @var JsonLdMappingTarget
   */
  #[ORM\Column(name: 'target', type: Types::STRING, length: 16, nullable: false, enumType: JsonLdMappingTarget::class, options: ['default' => 'class'])]
  protected JsonLdMappingTarget $target = JsonLdMappingTarget::ObjectClass;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'object_class', type: Types::STRING, length: 255, nullable: true)]
  protected ?string $objectClass = null;

  /**
   * @var Collection<int, JsonLdMappingObjectInterface>
   */
  #[ORM\OneToMany(targetEntity: JsonLdMappingObjectInterface::class, mappedBy: 'mapping', cascade: ['persist', 'remove'], orphanRemoval: true)]
  protected Collection $objects;

  /**
   * @var UrlParameterInterface<object>|null
   */
  #[ORM\ManyToOne(targetEntity: UrlParameterInterface::class)]
  #[ORM\JoinColumn(name: 'url_parameter_id', referencedColumnName: 'id', nullable: true, onDelete: 'CASCADE')]
  protected ?UrlParameterInterface $urlParameter = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'domain_id', type: Types::STRING, length: 40, nullable: true)]
  protected ?string $domainId = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'type_key', type: Types::STRING, length: 100)]
  protected ?string $typeKey = null;

  /**
   * @var array<array-key, mixed>
   */
  #[ORM\Column(name: 'property_values', type: Types::JSON)]
  protected array $propertyValues = [];

  /**
   * @var array<array-key, mixed>|null
   */
  #[ORM\Column(name: 'list_source', type: Types::JSON, nullable: true)]
  protected ?array $listSource = null;

  /**
   * @var bool
   */
  #[ORM\Column(name: 'is_enabled', type: Types::BOOLEAN, nullable: false, options: ['default' => true])]
  protected bool $isEnabled = true;

  /**
   * @var int
   */
  #[ORM\Column(name: 'position', type: Types::INTEGER, nullable: false, options: ['default' => 0])]
  protected int $position = 0;

  /**
   * JsonLdMapping constructor
   */
  public function __construct()
  {
    parent::__construct();
    $this->id = Uuid::uuid4()->toString();
    $this->translates = new ArrayCollection();
    $this->objects = new ArrayCollection();
  }

  /**
   * A copy has a copy of each page chosen (never the pages of its source shared by reference).
   *
   * @return void
   */
  public function __clone()
  {
    $objects = $this->objects->toArray();
    $this->objects = new ArrayCollection();
    foreach ($objects as $object)
    {
      $this->addObject(clone $object);
    }
  }

  /**
   * {@inheritDoc}
   */
  public function __toString(): string
  {
    return $this->typeKey ?? '';
  }

  /**
   * createNewTranslateByLanguage
   * A new translation (class of getTranslateClassname()) in the current language, the referent when it is the
   * first one.
   *
   * @return TranslateChildInterface<object>
   */
  public function createNewTranslateByLanguage(): TranslateChildInterface
  {
    $class = $this->getTranslateClassname();
    $translate = new $class();
    $translate->setMaster($this);
    $translate->setIsReferent(0 === \count($this->getTranslatesByLanguage()));
    $translate->setLanguage($this->getLanguageCurrent());
    $this->setTranslateCurrent($translate);

    return $translate;
  }

  /**
   * {@inheritDoc}
   */
  public function getObjectClass(): ?string
  {
    return $this->objectClass;
  }

  /**
   * {@inheritDoc}
   */
  public function setObjectClass(?string $objectClass): static
  {
    $this->objectClass = null !== $objectClass && '' !== $objectClass ? ltrim($objectClass, '\\') : null;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getObjects(): Collection
  {
    return $this->objects;
  }

  /**
   * {@inheritDoc}
   */
  public function addObject(JsonLdMappingObjectInterface $object): static
  {
    if (!$this->objects->contains($object))
    {
      $this->objects->add($object);
      $object->setMapping($this);
    }

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function removeObject(JsonLdMappingObjectInterface $object): static
  {
    if ($this->objects->removeElement($object) && $object->getMapping() === $this)
    {
      $object->setMapping(null);
    }

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getObjectIds(): array
  {
    $ids = [];
    foreach ($this->objects as $object)
    {
      $ids[$object->getObjectId()] = true;
    }

    return array_map(strval(...), array_keys($ids));
  }

  /**
   * {@inheritDoc}
   */
  public function getUrlParameter(): ?UrlParameterInterface
  {
    return $this->urlParameter;
  }

  /**
   * {@inheritDoc}
   */
  public function setUrlParameter(?UrlParameterInterface $urlParameter): static
  {
    $this->urlParameter = $urlParameter;
    if (null !== $urlParameter)
    {
      $this->setObjectClass($urlParameter->getObjectClass());
    }

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getTarget(): JsonLdMappingTarget
  {
    return $this->target;
  }

  /**
   * {@inheritDoc}
   */
  public function setTarget(JsonLdMappingTarget $target): static
  {
    $this->target = $target;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getDomainId(): ?string
  {
    return $this->domainId;
  }

  /**
   * {@inheritDoc}
   */
  public function setDomainId(?string $domainId): static
  {
    $this->domainId = null !== $domainId && '' !== $domainId ? $domainId : null;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getTypeKey(): ?string
  {
    return $this->typeKey;
  }

  /**
   * {@inheritDoc}
   */
  public function setTypeKey(?string $typeKey): static
  {
    $this->typeKey = $typeKey;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getSubType(): ?string
  {
    $subType = $this->propertyValues[self::SUB_TYPE_KEY] ?? null;

    return \is_string($subType) && '' !== $subType ? $subType : null;
  }

  /**
   * {@inheritDoc}
   */
  public function setSubType(?string $subType): static
  {
    if (null === $subType || '' === $subType)
    {
      unset($this->propertyValues[self::SUB_TYPE_KEY]);
    }
    else
    {
      $this->propertyValues[self::SUB_TYPE_KEY] = $subType;
    }

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getPropertyValues(): array
  {
    $values = [];
    foreach ($this->propertyValues as $name => $value)
    {
      if (\is_string($name) && self::SUB_TYPE_KEY !== $name && \is_array($value))
      {
        $values[$name] = $value;
      }
    }

    return $values;
  }

  /**
   * {@inheritDoc}
   */
  public function setPropertyValues(array $propertyValues): static
  {
    $subType = $this->getSubType();
    $this->propertyValues = $propertyValues;
    $this->setSubType($subType);

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getPropertyValue(string $name): ?array
  {
    return $this->getPropertyValues()[$name] ?? null;
  }

  /**
   * {@inheritDoc}
   */
  public function setPropertyValue(string $name, ?array $value): static
  {
    if (self::SUB_TYPE_KEY === $name)
    {
      return $this;
    }
    if (null === $value)
    {
      unset($this->propertyValues[$name]);
    }
    else
    {
      $this->propertyValues[$name] = $value;
    }

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getListSource(): ?array
  {
    return $this->listSource;
  }

  /**
   * {@inheritDoc}
   */
  public function setListSource(?array $listSource): static
  {
    $this->listSource = [] !== $listSource ? $listSource : null;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getIsEnabled(): bool
  {
    return $this->isEnabled;
  }

  /**
   * {@inheritDoc}
   */
  public function setIsEnabled(bool $isEnabled): static
  {
    $this->isEnabled = $isEnabled;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getPosition(): int
  {
    return $this->position;
  }

  /**
   * {@inheritDoc}
   */
  public function setPosition(int $position): static
  {
    $this->position = $position;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getText(string $path): ?string
  {
    return $this->currentTranslate()?->getText($path);
  }

  /**
   * {@inheritDoc}
   */
  public function setText(string $path, ?string $text): static
  {
    $translate = $this->currentTranslate();
    if (null === $translate)
    {
      if (null === $text || '' === $text)
      {
        return $this;
      }
      $translate = $this->createNewTranslateByLanguage();
    }
    if ($translate instanceof JsonLdMappingTranslateInterface)
    {
      $translate->setText($path, $text);
    }

    return $this;
  }

  /**
   * currentTranslate
   * The translation of the current language, never the one of another language (a text of a language is never
   * written on a page of another language): null when the current language has no translation yet. Without current
   * language, the current translation of entity-translate.
   *
   * @return JsonLdMappingTranslateInterface|null
   */
  private function currentTranslate(): ?JsonLdMappingTranslateInterface
  {
    $language = $this->getLanguageCurrent();
    $translate = null !== $language && '' !== $language ? $this->getTranslateByLanguage($language) : $this->getTranslateCurrent();

    return $translate instanceof JsonLdMappingTranslateInterface ? $translate : null;
  }
}

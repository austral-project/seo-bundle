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

use Austral\Contracts\Enum\PublicationStatus;
use Austral\Contracts\File\CropperInterface;
use Austral\Contracts\File\FileInterface;
use Austral\EntityBundle\Attribute\AustralEntitySanitize;
use Austral\EntityBundle\Entity\Entity;
use Austral\EntityBundle\Entity\Traits\EntityTimestampableTrait;
use Austral\EntityFileBundle\Attribute as AustralFile;
use Austral\EntityFileBundle\Entity\Traits\EntityFileCropperTrait;
use Austral\EntityFileBundle\Entity\Traits\EntityFileTrait;
use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Entity\Interfaces\PasswordListInterface;
use Austral\SeoBundle\Entity\Interfaces\UrlParameterInterface;
use Austral\SeoBundle\Enum\UrlAccess;
use Austral\ToolsBundle\AustralTools;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\Uuid;

/**
 * Austral UrlParameter Entity.
 *
 * One row by object, by domain and by language. The indexes are declared on the entity of the application
 * (skeleton): unique (domain_id, language, object_class, object_id) and (domain_id, language, path).
 *
 * @template T of object
 *
 * @extends Entity<T>
 *
 * @implements UrlParameterInterface<T>
 * @implements FileInterface<T>
 * @implements CropperInterface<T>
 *
 * @use EntityFileTrait<T>
 * @use EntityFileCropperTrait<T>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @abstract
 */
#[ORM\MappedSuperclass]
abstract class UrlParameter extends Entity implements UrlParameterInterface, FileInterface, CropperInterface
{
  /** @use EntityFileTrait<T> */
  use EntityFileTrait;

  /** @use EntityFileCropperTrait<T> */
  use EntityFileCropperTrait;

  use EntityTimestampableTrait;

  /**
   * @var string
   */
  #[ORM\Column(name: 'id', type: Types::STRING, length: 40)]
  #[ORM\Id]
  protected string $id;

  /**
   * @var class-string|null
   */
  #[ORM\Column(name: 'object_class', type: Types::STRING, length: 255, nullable: false)]
  protected ?string $objectClass = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'object_id', type: Types::STRING, length: 64, nullable: false)]
  protected ?string $objectId = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'domain_id', type: Types::STRING, length: 40, nullable: true)]
  protected ?string $domainId = null;

  /**
   * @var string
   */
  #[ORM\Column(name: 'language', type: Types::STRING, length: 255, nullable: false)]
  protected string $language = '';

  /**
   * @var string
   */
  #[ORM\Column(name: 'path', type: Types::STRING, length: 255, nullable: false)]
  protected string $path = '';

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'path_last', type: Types::STRING, length: 255, nullable: false)]
  protected ?string $pathLast = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'name', type: Types::STRING, length: 255, nullable: true)]
  protected ?string $name = null;

  /**
   * @var PublicationStatus
   */
  #[ORM\Column(name: 'status', type: Types::STRING, length: 50, nullable: false, enumType: PublicationStatus::class)]
  protected PublicationStatus $status = PublicationStatus::Published;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'seo_title', type: Types::STRING, length: 255, nullable: true)]
  #[AustralEntitySanitize('default')]
  protected ?string $seoTitle = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'seo_description', type: Types::TEXT, nullable: true)]
  #[AustralEntitySanitize('default')]
  protected ?string $seoDescription = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'seo_canonical', type: Types::STRING, length: 255, nullable: true)]
  #[AustralEntitySanitize('default')]
  protected ?string $seoCanonical = null;

  /**
   * @var bool
   */
  #[ORM\Column(name: 'is_index', type: Types::BOOLEAN, nullable: false, options: ['default' => true])]
  protected bool $isIndex = true;

  /**
   * @var bool
   */
  #[ORM\Column(name: 'is_follow', type: Types::BOOLEAN, nullable: false, options: ['default' => true])]
  protected bool $isFollow = true;

  /**
   * @var bool
   */
  #[ORM\Column(name: 'in_sitemap', type: Types::BOOLEAN, nullable: false, options: ['default' => true])]
  protected bool $inSitemap = true;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'social_title', type: Types::STRING, length: 255, nullable: true)]
  #[AustralEntitySanitize('default')]
  protected ?string $socialTitle = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'social_description', type: Types::TEXT, nullable: true)]
  #[AustralEntitySanitize('default')]
  protected ?string $socialDescription = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'social_image', type: Types::STRING, length: 255, nullable: true)]
  #[AustralFile\UploadParameters(configName: 'social_image')]
  #[AustralFile\ImageSize()]
  #[AustralFile\Croppers(croppers: [
    new AustralFile\Cropper(name: 'social'),
  ])]
  protected ?string $socialImage = null;

  /**
   * @var bool
   */
  #[ORM\Column(name: 'is_tree_view', type: Types::BOOLEAN, nullable: false, options: ['default' => true])]
  protected bool $isTreeView = true;

  /**
   * @var UrlAccess
   */
  #[ORM\Column(name: 'access', type: Types::STRING, length: 20, nullable: false, enumType: UrlAccess::class, options: ['default' => 'public'])]
  protected UrlAccess $access = UrlAccess::Public;

  /**
   * @var Collection<int, PasswordListInterface<T>>
   */
  #[ORM\ManyToMany(targetEntity: PasswordListInterface::class)]
  #[ORM\JoinTable(name: 'austral_seo_url_parameter_password_list')]
  #[ORM\JoinColumn(name: 'url_parameter_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
  #[ORM\InverseJoinColumn(name: 'password_list_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
  protected Collection $passwordLists;

  /**
   * UrlParameter constructor
   */
  public function __construct()
  {
    parent::__construct();
    $this->id = Uuid::uuid4()->toString();
    $this->passwordLists = new ArrayCollection();
  }

  /**
   * {@inheritDoc}
   */
  public function __toString()
  {
    return $this->name ?? $this->path;
  }

  /**
   * A copy is a new URL, without the password lists of the source shared by reference.
   *
   * @return void
   */
  public function __clone()
  {
    $this->id = Uuid::uuid4()->toString();
    $this->passwordLists = new ArrayCollection($this->passwordLists->toArray());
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
  public function setObjectClass(string $objectClass): self
  {
    $this->objectClass = $objectClass;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getObjectId(): ?string
  {
    return $this->objectId;
  }

  /**
   * {@inheritDoc}
   */
  public function setObjectId(string $objectId): self
  {
    $this->objectId = $objectId;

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
  public function setDomainId(?string $domainId): self
  {
    $this->domainId = $domainId;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getLanguage(): string
  {
    return $this->language;
  }

  /**
   * {@inheritDoc}
   */
  public function setLanguage(string $language): self
  {
    $this->language = $language;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getContext(): UrlContext
  {
    return new UrlContext($this->domainId, $this->language);
  }

  /**
   * {@inheritDoc}
   */
  public function getPath(): string
  {
    return $this->path;
  }

  /**
   * {@inheritDoc}
   */
  public function setPath(string $path): self
  {
    $this->path = $path;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getPathLast(): ?string
  {
    return $this->pathLast;
  }

  /**
   * {@inheritDoc}
   */
  public function setPathLast(?string $pathLast): self
  {
    $this->pathLast = null !== $pathLast ? AustralTools::slugger($pathLast, true, true) : null;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getName(): ?string
  {
    return $this->name;
  }

  /**
   * {@inheritDoc}
   */
  public function setName(?string $name): self
  {
    $this->name = $name;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getStatus(): PublicationStatus
  {
    return $this->status;
  }

  /**
   * {@inheritDoc}
   */
  public function setStatus(PublicationStatus $status): self
  {
    $this->status = $status;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function isPublished(): bool
  {
    return $this->status->isPublished();
  }

  /**
   * {@inheritDoc}
   */
  public function getSeoTitle(): ?string
  {
    return $this->seoTitle;
  }

  /**
   * {@inheritDoc}
   */
  public function setSeoTitle(?string $seoTitle): self
  {
    $this->seoTitle = $seoTitle;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getSeoDescription(): ?string
  {
    return $this->seoDescription;
  }

  /**
   * {@inheritDoc}
   */
  public function setSeoDescription(?string $seoDescription): self
  {
    $this->seoDescription = $seoDescription;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getSeoCanonical(): ?string
  {
    return $this->seoCanonical;
  }

  /**
   * {@inheritDoc}
   */
  public function setSeoCanonical(?string $seoCanonical): self
  {
    $this->seoCanonical = $seoCanonical;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getIsIndex(): bool
  {
    return $this->isIndex;
  }

  /**
   * {@inheritDoc}
   */
  public function setIsIndex(bool $isIndex): self
  {
    $this->isIndex = $isIndex;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getIsFollow(): bool
  {
    return $this->isFollow;
  }

  /**
   * {@inheritDoc}
   */
  public function setIsFollow(bool $isFollow): self
  {
    $this->isFollow = $isFollow;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getInSitemap(): bool
  {
    return $this->inSitemap;
  }

  /**
   * {@inheritDoc}
   */
  public function setInSitemap(bool $inSitemap): self
  {
    $this->inSitemap = $inSitemap;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getSocialTitle(): ?string
  {
    return $this->socialTitle;
  }

  /**
   * {@inheritDoc}
   */
  public function setSocialTitle(?string $socialTitle): self
  {
    $this->socialTitle = $socialTitle;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getSocialDescription(): ?string
  {
    return $this->socialDescription;
  }

  /**
   * {@inheritDoc}
   */
  public function setSocialDescription(?string $socialDescription): self
  {
    $this->socialDescription = $socialDescription;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getSocialImage(): ?string
  {
    return $this->socialImage;
  }

  /**
   * {@inheritDoc}
   */
  public function setSocialImage(?string $socialImage): self
  {
    $this->socialImage = $socialImage;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getIsTreeView(): bool
  {
    return $this->isTreeView;
  }

  /**
   * {@inheritDoc}
   */
  public function setIsTreeView(bool $isTreeView): self
  {
    $this->isTreeView = $isTreeView;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getAccess(): UrlAccess
  {
    return $this->access;
  }

  /**
   * {@inheritDoc}
   */
  public function setAccess(UrlAccess $access): self
  {
    $this->access = $access;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getPasswordLists(): Collection
  {
    return $this->passwordLists;
  }

  /**
   * {@inheritDoc}
   */
  public function addPasswordList(PasswordListInterface $passwordList): self
  {
    if (!$this->passwordLists->contains($passwordList))
    {
      $this->passwordLists->add($passwordList);
    }

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function removePasswordList(PasswordListInterface $passwordList): self
  {
    $this->passwordLists->removeElement($passwordList);

    return $this;
  }
}

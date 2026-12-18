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

namespace Austral\SeoBundle\Tests\Fixtures\Entity;

use Austral\Contracts\File\FileInterface;
use Austral\EntityBundle\Entity\Entity;
use Austral\EntityFileBundle\Entity\Traits\EntityFileTrait;
use Austral\SeoBundle\Attribute\UrlParameterObject;
use Austral\SeoBundle\Entity\Interfaces\TreePageInterface;
use Austral\SeoBundle\Entity\Interfaces\UrlParameterAwareInterface;
use Austral\SeoBundle\Entity\Traits\UrlParameterTrait;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\Uuid;

/**
 * Page of the tests: a URL (#[UrlParameterObject]) under its parent page (TreePageInterface), the same parent in every
 * domain. Its files are the files of the protected URLs (FileAccessVoter).
 *
 * @extends Entity<object>
 *
 * @implements TreePageInterface<object>
 * @implements FileInterface<object>
 */
#[ORM\Table(name: 'test_page')]
#[ORM\Entity(repositoryClass: PageRepository::class)]
#[UrlParameterObject(methodGenerateLastPath: 'getSlug', methodUrlName: 'getName')]
class Page extends Entity implements TreePageInterface, UrlParameterAwareInterface, FileInterface, \Stringable
{
  /** @use EntityFileTrait<object> */
  use EntityFileTrait;

  use UrlParameterTrait;

  /**
   * @var string
   */
  #[ORM\Id]
  #[ORM\Column(type: Types::STRING, length: 40)]
  protected string $id;

  /**
   * @var string
   */
  #[ORM\Column(type: Types::STRING, length: 255)]
  protected string $name = '';

  /**
   * @var string|null
   */
  #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
  protected ?string $slug = null;

  /**
   * @var string|null Domain of the page, as the field of domain-bundle (a change of it is a change of domain for
   *                  DoctrineListener: DOMAIN_FIELDS)
   */
  #[ORM\Column(name: 'domain_id', type: Types::STRING, length: 255, nullable: true)]
  protected ?string $domainId = null;

  /**
   * @var Page|null
   */
  #[ORM\ManyToOne(targetEntity: Page::class)]
  #[ORM\JoinColumn(name: 'parent_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
  protected ?Page $parent = null;

  /**
   * Page constructor
   *
   * @param string      $name
   * @param Page|null   $parent
   * @param string|null $slug
   */
  public function __construct(string $name = '', ?Page $parent = null, ?string $slug = null)
  {
    parent::__construct();
    $this->id = Uuid::uuid4()->toString();
    $this->name = $name;
    $this->parent = $parent;
    $this->slug = $slug;
  }

  /**
   * A copy is a new page (EntityManager::duplicate()).
   */
  public function __clone()
  {
    $this->id = Uuid::uuid4()->toString();
    $this->isCreate = true;
    $this->urlParameterLoader = null;
  }

  /**
   * {@inheritDoc}
   */
  public function __toString(): string
  {
    return $this->name;
  }

  /**
   * {@inheritDoc}
   */
  public function getId(): string
  {
    return $this->id;
  }

  /**
   * @return string
   */
  public function getName(): string
  {
    return $this->name;
  }

  /**
   * @param string $name
   *
   * @return $this
   */
  public function setName(string $name): static
  {
    $this->name = $name;

    return $this;
  }

  /**
   * The last segment of the path: the slug, the name by default.
   *
   * @return string
   */
  public function getSlug(): string
  {
    return $this->slug ?? $this->name;
  }

  /**
   * @param string|null $slug
   *
   * @return $this
   */
  public function setSlug(?string $slug): static
  {
    $this->slug = $slug;

    return $this;
  }

  /**
   * @return Page|null
   */
  public function getParent(): ?Page
  {
    return $this->parent;
  }

  /**
   * @param Page|null $parent
   *
   * @return $this
   */
  public function setParent(?Page $parent): static
  {
    $this->parent = $parent;

    return $this;
  }

  /**
   * @return string|null
   */
  public function getDomainId(): ?string
  {
    return $this->domainId;
  }

  /**
   * @param string|null $domainId
   *
   * @return $this
   */
  public function setDomainId(?string $domainId): static
  {
    $this->domainId = $domainId;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getTreePageParent(?string $domainId = null): ?TreePageInterface
  {
    return $this->parent;
  }
}

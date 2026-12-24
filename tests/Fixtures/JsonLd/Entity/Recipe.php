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

namespace Austral\SeoBundle\Tests\Fixtures\JsonLd\Entity;

use Austral\Contracts\File\FileInterface;
use Austral\EntityBundle\Entity\Entity;
use Austral\EntityFileBundle\Entity\Traits\EntityFileTrait;
use Austral\SeoBundle\Attribute\JsonLd;
use Austral\SeoBundle\Attribute\UrlParameterObject;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\Uuid;

/**
 * Recipe of the tests of the JSON-LD: a URL, fields of every type (text, date, number, boolean), a public image and a
 * private document (files of entity-file), fields named as secrets, relations (its chef, the recipe it is a variant
 * of, its owner: an account) and collections (its steps, its related recipes). Its default JSON-LD is written by the
 * developer (#[JsonLd]); getInternalCode() is readable but is not a field.
 *
 * @extends Entity<object>
 *
 * @implements FileInterface<object>
 */
#[ORM\Table(name: 'test_json_ld_recipe')]
#[ORM\Entity]
#[UrlParameterObject(methodGenerateLastPath: 'getName', methodUrlName: 'getName')]
#[JsonLd('Recipe', ['name' => '%object.name%', 'description' => 'Recipe: %object.summary%', 'recipeInstructions' => '%object.steps%', 'recipeInstructions.text' => '%item.text%'])]
#[JsonLd('unknown_type', ['name' => '%object.name%'])]
class Recipe extends Entity implements FileInterface, \Stringable
{
  /** @use EntityFileTrait<object> */
  use EntityFileTrait;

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
  #[ORM\Column(type: Types::TEXT, nullable: true)]
  protected ?string $summary = null;

  /**
   * @var \DateTimeImmutable|null
   */
  #[ORM\Column(name: 'published_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
  protected ?\DateTimeImmutable $publishedAt = null;

  /**
   * @var float|null
   */
  #[ORM\Column(type: Types::FLOAT, nullable: true)]
  protected ?float $rating = null;

  /**
   * @var bool
   */
  #[ORM\Column(name: 'is_free', type: Types::BOOLEAN)]
  protected bool $isFree = true;

  /**
   * @var string|null
   */
  #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
  protected ?string $image = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'private_document', type: Types::STRING, length: 255, nullable: true)]
  protected ?string $privateDocument = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'api_token', type: Types::STRING, length: 255, nullable: true)]
  protected ?string $apiToken = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'password_hash', type: Types::STRING, length: 255, nullable: true)]
  protected ?string $passwordHash = null;

  /**
   * @var Chef|null
   */
  #[ORM\ManyToOne(targetEntity: Chef::class)]
  #[ORM\JoinColumn(name: 'chef_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
  protected ?Chef $chef = null;

  /**
   * @var Recipe|null
   */
  #[ORM\ManyToOne(targetEntity: Recipe::class)]
  #[ORM\JoinColumn(name: 'variant_of_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
  protected ?Recipe $variantOf = null;

  /**
   * @var Member|null
   */
  #[ORM\ManyToOne(targetEntity: Member::class)]
  #[ORM\JoinColumn(name: 'owner_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
  protected ?Member $owner = null;

  /**
   * @var Collection<int, Member>
   */
  #[ORM\ManyToMany(targetEntity: Member::class)]
  #[ORM\JoinTable(name: 'test_json_ld_recipe_member')]
  protected Collection $members;

  /**
   * @var Collection<int, Recipe>
   */
  #[ORM\ManyToMany(targetEntity: Recipe::class)]
  #[ORM\JoinTable(name: 'test_json_ld_recipe_related')]
  protected Collection $related;

  /**
   * @var Collection<int, RecipeStep>
   */
  #[ORM\OneToMany(targetEntity: RecipeStep::class, mappedBy: 'recipe', cascade: ['persist', 'remove'])]
  #[ORM\OrderBy(['position' => 'ASC'])]
  protected Collection $steps;

  /**
   * Recipe constructor
   *
   * @param string $name
   */
  public function __construct(string $name = '')
  {
    parent::__construct();
    $this->id = Uuid::uuid4()->toString();
    $this->name = $name;
    $this->steps = new ArrayCollection();
    $this->members = new ArrayCollection();
    $this->related = new ArrayCollection();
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
   * @return string|null
   */
  public function getSummary(): ?string
  {
    return $this->summary;
  }

  /**
   * @param string|null $summary
   *
   * @return $this
   */
  public function setSummary(?string $summary): static
  {
    $this->summary = $summary;

    return $this;
  }

  /**
   * @return \DateTimeImmutable|null
   */
  public function getPublishedAt(): ?\DateTimeImmutable
  {
    return $this->publishedAt;
  }

  /**
   * @param \DateTimeImmutable|null $publishedAt
   *
   * @return $this
   */
  public function setPublishedAt(?\DateTimeImmutable $publishedAt): static
  {
    $this->publishedAt = $publishedAt;

    return $this;
  }

  /**
   * @return float|null
   */
  public function getRating(): ?float
  {
    return $this->rating;
  }

  /**
   * @param float|null $rating
   *
   * @return $this
   */
  public function setRating(?float $rating): static
  {
    $this->rating = $rating;

    return $this;
  }

  /**
   * @return bool
   */
  public function getIsFree(): bool
  {
    return $this->isFree;
  }

  /**
   * @param bool $isFree
   *
   * @return $this
   */
  public function setIsFree(bool $isFree): static
  {
    $this->isFree = $isFree;

    return $this;
  }

  /**
   * @return string|null
   */
  public function getImage(): ?string
  {
    return $this->image;
  }

  /**
   * @param string|null $image
   *
   * @return $this
   */
  public function setImage(?string $image): static
  {
    $this->image = $image;

    return $this;
  }

  /**
   * @return string|null
   */
  public function getPrivateDocument(): ?string
  {
    return $this->privateDocument;
  }

  /**
   * @param string|null $privateDocument
   *
   * @return $this
   */
  public function setPrivateDocument(?string $privateDocument): static
  {
    $this->privateDocument = $privateDocument;

    return $this;
  }

  /**
   * @return string|null
   */
  public function getApiToken(): ?string
  {
    return $this->apiToken;
  }

  /**
   * @param string|null $apiToken
   *
   * @return $this
   */
  public function setApiToken(?string $apiToken): static
  {
    $this->apiToken = $apiToken;

    return $this;
  }

  /**
   * @return string|null
   */
  public function getPasswordHash(): ?string
  {
    return $this->passwordHash;
  }

  /**
   * @param string|null $passwordHash
   *
   * @return $this
   */
  public function setPasswordHash(?string $passwordHash): static
  {
    $this->passwordHash = $passwordHash;

    return $this;
  }

  /**
   * A value readable by PropertyAccess that is not a field of Doctrine: never a variable.
   *
   * @return string
   */
  public function getInternalCode(): string
  {
    return 'INTERNAL-CODE';
  }

  /**
   * @return Chef|null
   */
  public function getChef(): ?Chef
  {
    return $this->chef;
  }

  /**
   * @param Chef|null $chef
   *
   * @return $this
   */
  public function setChef(?Chef $chef): static
  {
    $this->chef = $chef;

    return $this;
  }

  /**
   * @return Recipe|null
   */
  public function getVariantOf(): ?Recipe
  {
    return $this->variantOf;
  }

  /**
   * @param Recipe|null $variantOf
   *
   * @return $this
   */
  public function setVariantOf(?Recipe $variantOf): static
  {
    $this->variantOf = $variantOf;

    return $this;
  }

  /**
   * @return Member|null
   */
  public function getOwner(): ?Member
  {
    return $this->owner;
  }

  /**
   * @param Member|null $owner
   *
   * @return $this
   */
  public function setOwner(?Member $owner): static
  {
    $this->owner = $owner;

    return $this;
  }

  /**
   * @return Collection<int, Member>
   */
  public function getMembers(): Collection
  {
    return $this->members;
  }

  /**
   * @return Collection<int, Recipe>
   */
  public function getRelated(): Collection
  {
    return $this->related;
  }

  /**
   * @param Recipe $recipe
   *
   * @return $this
   */
  public function addRelated(Recipe $recipe): static
  {
    $this->related->add($recipe);

    return $this;
  }

  /**
   * @return Collection<int, RecipeStep>
   */
  public function getSteps(): Collection
  {
    return $this->steps;
  }

  /**
   * @param string $text
   *
   * @return $this
   */
  public function addStep(string $text): static
  {
    $this->steps->add(new RecipeStep($this, $text, $this->steps->count()));

    return $this;
  }
}

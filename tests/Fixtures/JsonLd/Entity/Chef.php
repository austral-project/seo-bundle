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

use Austral\EntityBundle\Entity\Entity;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\Uuid;

/**
 * Chef of a recipe (a relation of one level): a name, a postal code, personal data and secrets (never variables) and
 * its own recipes (a relation of the second level, never a variable of the recipe).
 *
 * @extends Entity<object>
 */
#[ORM\Table(name: 'test_json_ld_chef')]
#[ORM\Entity]
class Chef extends Entity implements \Stringable
{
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
  #[ORM\Column(name: 'secret_key', type: Types::STRING, length: 255, nullable: true)]
  protected ?string $secretKey = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'postal_code', type: Types::STRING, length: 20, nullable: true)]
  protected ?string $postalCode = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'contact_email', type: Types::STRING, length: 255, nullable: true)]
  protected ?string $contactEmail = null;

  /**
   * @var string|null
   */
  #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
  protected ?string $username = null;

  /**
   * @var string|null
   */
  #[ORM\Column(type: Types::STRING, length: 40, nullable: true)]
  protected ?string $telephone = null;

  /**
   * @var string|null
   */
  #[ORM\Column(type: Types::STRING, length: 40, nullable: true)]
  protected ?string $mobile = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'client_ip', type: Types::STRING, length: 45, nullable: true)]
  protected ?string $clientIp = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'reset_code', type: Types::STRING, length: 40, nullable: true)]
  protected ?string $resetCode = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'otp_seed', type: Types::STRING, length: 40, nullable: true)]
  protected ?string $otpSeed = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'type_key', type: Types::STRING, length: 40, nullable: true)]
  protected ?string $typeKey = null;

  /**
   * @var Recipe|null
   */
  #[ORM\ManyToOne(targetEntity: Recipe::class)]
  #[ORM\JoinColumn(name: 'favorite_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
  protected ?Recipe $favorite = null;

  /**
   * @var Collection<int, Recipe>
   */
  #[ORM\ManyToMany(targetEntity: Recipe::class)]
  #[ORM\JoinTable(name: 'test_json_ld_chef_recipe')]
  protected Collection $recipes;

  /**
   * Chef constructor
   *
   * @param string      $name
   * @param string|null $secretKey
   */
  public function __construct(string $name = '', ?string $secretKey = null)
  {
    parent::__construct();
    $this->id = Uuid::uuid4()->toString();
    $this->name = $name;
    $this->secretKey = $secretKey;
    $this->recipes = new ArrayCollection();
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
   * @return string|null
   */
  public function getSecretKey(): ?string
  {
    return $this->secretKey;
  }

  /**
   * @return string|null
   */
  public function getPostalCode(): ?string
  {
    return $this->postalCode;
  }

  /**
   * @param string|null $postalCode
   * @param string|null $contactEmail
   * @param string|null $telephone
   *
   * @return $this
   */
  public function setContact(?string $postalCode, ?string $contactEmail, ?string $telephone): static
  {
    $this->postalCode = $postalCode;
    $this->contactEmail = $contactEmail;
    $this->telephone = $telephone;

    return $this;
  }

  /**
   * @return string|null
   */
  public function getContactEmail(): ?string
  {
    return $this->contactEmail;
  }

  /**
   * @return string|null
   */
  public function getTelephone(): ?string
  {
    return $this->telephone;
  }

  /**
   * @return Recipe|null
   */
  public function getFavorite(): ?Recipe
  {
    return $this->favorite;
  }

  /**
   * @return Collection<int, Recipe>
   */
  public function getRecipes(): Collection
  {
    return $this->recipes;
  }
}

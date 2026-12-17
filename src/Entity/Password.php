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
use Austral\EntityBundle\Entity\Traits\EntityTimestampableTrait;
use Austral\SeoBundle\Entity\Interfaces\PasswordInterface;
use Austral\SeoBundle\Entity\Interfaces\PasswordListInterface;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\Uuid;

/**
 * Austral Password Entity.
 *
 * Only the hash of the password is saved (password_hash()).
 *
 * @template T of object
 *
 * @extends Entity<T>
 *
 * @implements PasswordInterface<T>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @abstract
 */
#[ORM\MappedSuperclass]
abstract class Password extends Entity implements PasswordInterface
{
  use EntityTimestampableTrait;

  /**
   * @var string
   */
  #[ORM\Column(name: 'id', type: Types::STRING, length: 40)]
  #[ORM\Id]
  protected string $id;

  /**
   * @var PasswordListInterface<T>|null
   */
  #[ORM\ManyToOne(targetEntity: PasswordListInterface::class, inversedBy: 'passwords')]
  #[ORM\JoinColumn(name: 'password_list_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
  protected ?PasswordListInterface $passwordList = null;

  /**
   * @var string
   */
  #[ORM\Column(name: 'label', type: Types::STRING, length: 255, nullable: false)]
  protected string $label = '';

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'hash', type: Types::STRING, length: 255, nullable: true)]
  protected ?string $hash = null;

  /**
   * @var bool
   */
  #[ORM\Column(name: 'is_active', type: Types::BOOLEAN, nullable: false, options: ['default' => true])]
  protected bool $isActive = true;

  /**
   * @var \DateTime|null
   */
  #[ORM\Column(name: 'expires_at', type: Types::DATETIME_MUTABLE, nullable: true)]
  protected ?\DateTime $expiresAt = null;

  /**
   * Password constructor
   */
  public function __construct()
  {
    parent::__construct();
    $this->id = Uuid::uuid4()->toString();
  }

  /**
   * {@inheritDoc}
   */
  public function __toString()
  {
    return $this->label;
  }

  /**
   * {@inheritDoc}
   */
  public function getPasswordList(): ?PasswordListInterface
  {
    return $this->passwordList;
  }

  /**
   * {@inheritDoc}
   */
  public function setPasswordList(?PasswordListInterface $passwordList): self
  {
    $this->passwordList = $passwordList;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getLabel(): string
  {
    return $this->label;
  }

  /**
   * {@inheritDoc}
   */
  public function setLabel(string $label): self
  {
    $this->label = $label;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getHash(): ?string
  {
    return $this->hash;
  }

  /**
   * {@inheritDoc}
   */
  public function setPlainPassword(?string $plainPassword): self
  {
    if (null !== $plainPassword && '' !== $plainPassword)
    {
      $this->hash = password_hash($plainPassword, \PASSWORD_DEFAULT);
    }

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function verify(string $plainPassword): bool
  {
    return null !== $this->hash && '' !== $plainPassword && password_verify($plainPassword, $this->hash);
  }

  /**
   * {@inheritDoc}
   */
  public function getIsActive(): bool
  {
    return $this->isActive;
  }

  /**
   * {@inheritDoc}
   */
  public function setIsActive(bool $isActive): self
  {
    $this->isActive = $isActive;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getExpiresAt(): ?\DateTime
  {
    return $this->expiresAt;
  }

  /**
   * {@inheritDoc}
   */
  public function setExpiresAt(?\DateTime $expiresAt): self
  {
    $this->expiresAt = $expiresAt;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function isValid(?\DateTimeInterface $date = null): bool
  {
    return $this->isActive && null !== $this->hash && (null === $this->expiresAt || $this->expiresAt > ($date ?? new \DateTimeImmutable()));
  }
}

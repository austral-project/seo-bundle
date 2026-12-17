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
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\Uuid;

/**
 * Austral PasswordList Entity.
 *
 * @template T of object
 *
 * @extends Entity<T>
 *
 * @implements PasswordListInterface<T>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @abstract
 */
#[ORM\MappedSuperclass]
abstract class PasswordList extends Entity implements PasswordListInterface
{
  use EntityTimestampableTrait;

  /**
   * @var string
   */
  #[ORM\Column(name: 'id', type: Types::STRING, length: 40)]
  #[ORM\Id]
  protected string $id;

  /**
   * @var string
   */
  #[ORM\Column(name: 'name', type: Types::STRING, length: 255, nullable: false)]
  protected string $name = '';

  /**
   * @var Collection<int, PasswordInterface<T>>
   */
  #[ORM\OneToMany(targetEntity: PasswordInterface::class, mappedBy: 'passwordList', cascade: ['persist', 'remove'], orphanRemoval: true)]
  #[ORM\OrderBy(['label' => 'ASC'])]
  protected Collection $passwords;

  /**
   * PasswordList constructor
   */
  public function __construct()
  {
    parent::__construct();
    $this->id = Uuid::uuid4()->toString();
    $this->passwords = new ArrayCollection();
  }

  /**
   * {@inheritDoc}
   */
  public function __toString()
  {
    return $this->name;
  }

  /**
   * {@inheritDoc}
   */
  public function getName(): string
  {
    return $this->name;
  }

  /**
   * {@inheritDoc}
   */
  public function setName(string $name): self
  {
    $this->name = $name;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getPasswords(): Collection
  {
    return $this->passwords;
  }

  /**
   * {@inheritDoc}
   */
  public function addPassword(PasswordInterface $password): self
  {
    if (!$this->passwords->contains($password))
    {
      $this->passwords->add($password);
      $password->setPasswordList($this);
    }

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function removePassword(PasswordInterface $password): self
  {
    if ($this->passwords->removeElement($password) && $password->getPasswordList() === $this)
    {
      $password->setPasswordList(null);
    }

    return $this;
  }
}

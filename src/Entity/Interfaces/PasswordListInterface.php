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

namespace Austral\SeoBundle\Entity\Interfaces;

use Austral\Contracts\Entity\EntityInterface;
use Doctrine\Common\Collections\Collection;

/**
 * Austral Password List Interface.
 *
 * A list of passwords shared by protected URLs: a password of the list opens every URL of the list.
 *
 * @template T of object
 *
 * @extends EntityInterface<T>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @interface
 */
interface PasswordListInterface extends EntityInterface
{
  /**
   * @return string
   */
  public function getName(): string;

  /**
   * @param string $name
   *
   * @return $this
   */
  public function setName(string $name): self;

  /**
   * @return Collection<int, PasswordInterface<T>>
   */
  public function getPasswords(): Collection;

  /**
   * @param PasswordInterface<T> $password
   *
   * @return $this
   */
  public function addPassword(PasswordInterface $password): self;

  /**
   * @param PasswordInterface<T> $password
   *
   * @return $this
   */
  public function removePassword(PasswordInterface $password): self;
}

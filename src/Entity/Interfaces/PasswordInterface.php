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

/**
 * Austral Password Interface.
 *
 * A password of a list: its label, its hash, its status and its optional expiration.
 *
 * @template T of object
 *
 * @extends EntityInterface<T>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @interface
 */
interface PasswordInterface extends EntityInterface
{
  /**
   * @return PasswordListInterface<T>|null
   */
  public function getPasswordList(): ?PasswordListInterface;

  /**
   * @param PasswordListInterface<T>|null $passwordList
   *
   * @return $this
   */
  public function setPasswordList(?PasswordListInterface $passwordList): self;

  /**
   * @return string
   */
  public function getLabel(): string;

  /**
   * @param string $label
   *
   * @return $this
   */
  public function setLabel(string $label): self;

  /**
   * @return string|null
   */
  public function getHash(): ?string;

  /**
   * Hashes and keeps a plain password (password_hash()); an empty value keeps the current hash.
   *
   * @param string|null $plainPassword
   *
   * @return $this
   */
  public function setPlainPassword(?string $plainPassword): self;

  /**
   * Whether a plain password is the password (password_verify()).
   *
   * @param string $plainPassword
   *
   * @return bool
   */
  public function verify(string $plainPassword): bool;

  /**
   * @return bool
   */
  public function getIsActive(): bool;

  /**
   * @param bool $isActive
   *
   * @return $this
   */
  public function setIsActive(bool $isActive): self;

  /**
   * @return \DateTime|null
   */
  public function getExpiresAt(): ?\DateTime;

  /**
   * @param \DateTime|null $expiresAt
   *
   * @return $this
   */
  public function setExpiresAt(?\DateTime $expiresAt): self;

  /**
   * Whether the password can be used at a date: active and not expired.
   *
   * @param \DateTimeInterface|null $date Now by default
   *
   * @return bool
   */
  public function isValid(?\DateTimeInterface $date = null): bool;
}

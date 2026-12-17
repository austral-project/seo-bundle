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
use Austral\Contracts\Enum\PublicationStatus;
use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Enum\UrlAccess;
use Doctrine\Common\Collections\Collection;

/**
 * Austral Url Parameter Interface.
 *
 * The URL of an object in a context (domain + language): its path, its SEO, its robots, its social sharing and its
 * protection.
 *
 * @template T of object
 *
 * @extends EntityInterface<T>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @interface
 */
interface UrlParameterInterface extends EntityInterface
{
  /**
   * @return class-string|null
   */
  public function getObjectClass(): ?string;

  /**
   * @param class-string $objectClass
   *
   * @return $this
   */
  public function setObjectClass(string $objectClass): self;

  /**
   * @return string|null
   */
  public function getObjectId(): ?string;

  /**
   * @param string $objectId
   *
   * @return $this
   */
  public function setObjectId(string $objectId): self;

  /**
   * @return string|null
   */
  public function getDomainId(): ?string;

  /**
   * @param string|null $domainId
   *
   * @return $this
   */
  public function setDomainId(?string $domainId): self;

  /**
   * @return string
   */
  public function getLanguage(): string;

  /**
   * @param string $language
   *
   * @return $this
   */
  public function setLanguage(string $language): self;

  /**
   * The context of the URL (domain + language).
   *
   * @return UrlContext
   */
  public function getContext(): UrlContext;

  /**
   * @return string
   */
  public function getPath(): string;

  /**
   * @param string $path
   *
   * @return $this
   */
  public function setPath(string $path): self;

  /**
   * @return string|null
   */
  public function getPathLast(): ?string;

  /**
   * The value is turned into a slug (the "/" are kept).
   *
   * @param string|null $pathLast
   *
   * @return $this
   */
  public function setPathLast(?string $pathLast): self;

  /**
   * @return string|null
   */
  public function getName(): ?string;

  /**
   * @param string|null $name
   *
   * @return $this
   */
  public function setName(?string $name): self;

  /**
   * @return PublicationStatus
   */
  public function getStatus(): PublicationStatus;

  /**
   * @param PublicationStatus $status
   *
   * @return $this
   */
  public function setStatus(PublicationStatus $status): self;

  /**
   * @return bool
   */
  public function isPublished(): bool;

  /**
   * @return string|null
   */
  public function getSeoTitle(): ?string;

  /**
   * @param string|null $seoTitle
   *
   * @return $this
   */
  public function setSeoTitle(?string $seoTitle): self;

  /**
   * @return string|null
   */
  public function getSeoDescription(): ?string;

  /**
   * @param string|null $seoDescription
   *
   * @return $this
   */
  public function setSeoDescription(?string $seoDescription): self;

  /**
   * @return string|null
   */
  public function getSeoCanonical(): ?string;

  /**
   * @param string|null $seoCanonical
   *
   * @return $this
   */
  public function setSeoCanonical(?string $seoCanonical): self;

  /**
   * @return bool
   */
  public function getIsIndex(): bool;

  /**
   * @param bool $isIndex
   *
   * @return $this
   */
  public function setIsIndex(bool $isIndex): self;

  /**
   * @return bool
   */
  public function getIsFollow(): bool;

  /**
   * @param bool $isFollow
   *
   * @return $this
   */
  public function setIsFollow(bool $isFollow): self;

  /**
   * @return bool
   */
  public function getInSitemap(): bool;

  /**
   * @param bool $inSitemap
   *
   * @return $this
   */
  public function setInSitemap(bool $inSitemap): self;

  /**
   * @return string|null
   */
  public function getSocialTitle(): ?string;

  /**
   * @param string|null $socialTitle
   *
   * @return $this
   */
  public function setSocialTitle(?string $socialTitle): self;

  /**
   * @return string|null
   */
  public function getSocialDescription(): ?string;

  /**
   * @param string|null $socialDescription
   *
   * @return $this
   */
  public function setSocialDescription(?string $socialDescription): self;

  /**
   * @return string|null
   */
  public function getSocialImage(): ?string;

  /**
   * @param string|null $socialImage
   *
   * @return $this
   */
  public function setSocialImage(?string $socialImage): self;

  /**
   * @return bool
   */
  public function getIsTreeView(): bool;

  /**
   * @param bool $isTreeView
   *
   * @return $this
   */
  public function setIsTreeView(bool $isTreeView): self;

  /**
   * Access of the URL itself; the access of its parents is inherited (UrlIndex).
   *
   * @return UrlAccess
   */
  public function getAccess(): UrlAccess;

  /**
   * @param UrlAccess $access
   *
   * @return $this
   */
  public function setAccess(UrlAccess $access): self;

  /**
   * @return Collection<int, PasswordListInterface<T>>
   */
  public function getPasswordLists(): Collection;

  /**
   * @param PasswordListInterface<T> $passwordList
   *
   * @return $this
   */
  public function addPasswordList(PasswordListInterface $passwordList): self;

  /**
   * @param PasswordListInterface<T> $passwordList
   *
   * @return $this
   */
  public function removePasswordList(PasswordListInterface $passwordList): self;
}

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

namespace Austral\SeoBundle\Index;

use Austral\Contracts\Enum\PublicationStatus;
use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Enum\UrlAccess;

/**
 * Austral Indexed Url.
 *
 * A URL of the compact index (UrlIndex), without entity: what the links, the menus and the protection need. The
 * access is the effective one: a URL under a protected URL is protected by the password lists of the nearest
 * protected parent.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class IndexedUrl
{
  /**
   * IndexedUrl constructor
   *
   * @param string            $id              Identifier of the UrlParameter
   * @param class-string      $objectClass
   * @param string            $objectId
   * @param UrlContext        $context
   * @param string            $path
   * @param string|null       $name
   * @param PublicationStatus $status
   * @param UrlAccess         $access          Effective access (inherited from the parents)
   * @param list<string>      $passwordListIds Password lists of the effective access
   */
  public function __construct(
    public string $id,
    public string $objectClass,
    public string $objectId,
    public UrlContext $context,
    public string $path,
    public ?string $name,
    public PublicationStatus $status,
    public UrlAccess $access,
    public array $passwordListIds = [],
  ) {
  }

  /**
   * getId
   *
   * @return string
   */
  public function getId(): string
  {
    return $this->id;
  }

  /**
   * getPath
   *
   * @return string
   */
  public function getPath(): string
  {
    return $this->path;
  }

  /**
   * getName
   *
   * @return string|null
   */
  public function getName(): ?string
  {
    return $this->name;
  }

  /**
   * getStatus
   *
   * @return PublicationStatus
   */
  public function getStatus(): PublicationStatus
  {
    return $this->status;
  }

  /**
   * getLanguage
   *
   * @return string
   */
  public function getLanguage(): string
  {
    return $this->context->language;
  }

  /**
   * getDomainId
   *
   * @return string|null
   */
  public function getDomainId(): ?string
  {
    return $this->context->domainId;
  }

  /**
   * isPublished
   *
   * @return bool
   */
  public function isPublished(): bool
  {
    return $this->status->isPublished();
  }

  /**
   * isProtected
   * Whether the URL is protected, by itself or by one of its parents.
   *
   * @return bool
   */
  public function isProtected(): bool
  {
    return $this->access->isProtected();
  }

  /**
   * isHomepage
   *
   * @return bool
   */
  public function isHomepage(): bool
  {
    return '' === $this->path;
  }

  /**
   * getObjectKey
   * Key of the object in the index: "<class>::<id>".
   *
   * @return string
   */
  public function getObjectKey(): string
  {
    return "{$this->objectClass}::{$this->objectId}";
  }
}

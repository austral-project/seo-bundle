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
use Austral\SeoBundle\Context\UrlContext;

/**
 * Austral Redirection Interface.
 *
 * A redirection of a path of a context (domain + language) to a path of the same context or to an absolute URL.
 *
 * @template T of object
 *
 * @extends EntityInterface<T>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @interface
 */
interface RedirectionInterface extends EntityInterface
{
  public const int STATUS_CODE_MOVED_PERMANENTLY = 301;
  public const int STATUS_CODE_FOUND = 302;
  public const int STATUS_CODE_GONE = 410;

  /**
   * Status codes of a redirection.
   */
  public const array STATUS_CODES = [
    self::STATUS_CODE_MOVED_PERMANENTLY,
    self::STATUS_CODE_FOUND,
    self::STATUS_CODE_GONE,
  ];

  /**
   * @return string|null
   */
  public function getUrlSource(): ?string;

  /**
   * The value is kept without its slashes at the start and the end, as the paths of the URLs.
   *
   * @param string|null $urlSource
   *
   * @return $this
   */
  public function setUrlSource(?string $urlSource): self;

  /**
   * @return string|null
   */
  public function getUrlDestination(): ?string;

  /**
   * A path of the context (kept without its slashes at the start and the end) or an absolute http / https URL; any
   * other value (another scheme, "//", "\", control characters, "@" in the authority...) is refused: null is kept.
   *
   * @param string|null $urlDestination
   *
   * @return $this
   */
  public function setUrlDestination(?string $urlDestination): self;

  /**
   * @return int
   */
  public function getStatusCode(): int;

  /**
   * @param int $statusCode One of STATUS_CODES
   *
   * @return $this
   */
  public function setStatusCode(int $statusCode): self;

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
   * The context of the redirection (domain + language).
   *
   * @return UrlContext
   */
  public function getContext(): UrlContext;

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
   * @return bool
   */
  public function getIsAutoGenerate(): bool;

  /**
   * @param bool $isAutoGenerate
   *
   * @return $this
   */
  public function setIsAutoGenerate(bool $isAutoGenerate): self;

  /**
   * @return UrlParameterInterface<T>|null
   */
  public function getUrlParameter(): ?UrlParameterInterface;

  /**
   * @param UrlParameterInterface<T>|null $urlParameter
   *
   * @return $this
   */
  public function setUrlParameter(?UrlParameterInterface $urlParameter): self;

  /**
   * Whether the destination is a valid absolute http / https URL.
   *
   * @return bool
   */
  public function isExternal(): bool;
}

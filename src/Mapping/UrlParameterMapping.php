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

namespace Austral\SeoBundle\Mapping;

use Austral\EntityBundle\Mapping\EntityClassMapping;

/**
 * Austral Url Parameter Mapping.
 *
 * Mapping of an entity with the attribute #[UrlParameterObject].
 *
 * @template T of object
 *
 * @extends EntityClassMapping<T>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @final
 */
final class UrlParameterMapping extends EntityClassMapping
{
  /**
   * @var string|null
   */
  protected ?string $methodGenerateLastPath = null;

  /**
   * @var string|null
   */
  protected ?string $methodUrlName = null;

  /**
   * @var string|null
   */
  protected ?string $keyForObjectLink = null;

  /**
   * @var string|null
   */
  protected ?string $route = null;

  /**
   * @return string|null
   */
  public function getMethodGenerateLastPath(): ?string
  {
    return $this->methodGenerateLastPath;
  }

  /**
   * @param string|null $methodGenerateLastPath
   *
   * @return $this
   */
  public function setMethodGenerateLastPath(?string $methodGenerateLastPath): self
  {
    $this->methodGenerateLastPath = $methodGenerateLastPath;

    return $this;
  }

  /**
   * @return string|null
   */
  public function getMethodUrlName(): ?string
  {
    return $this->methodUrlName;
  }

  /**
   * @param string|null $methodUrlName
   *
   * @return $this
   */
  public function setMethodUrlName(?string $methodUrlName): self
  {
    $this->methodUrlName = $methodUrlName;

    return $this;
  }

  /**
   * @return string|null
   */
  public function getKeyForObjectLink(): ?string
  {
    return $this->keyForObjectLink;
  }

  /**
   * @param string|null $keyForObjectLink
   *
   * @return $this
   */
  public function setKeyForObjectLink(?string $keyForObjectLink): self
  {
    $this->keyForObjectLink = $keyForObjectLink;

    return $this;
  }

  /**
   * @return string|null
   */
  public function getRoute(): ?string
  {
    return $this->route;
  }

  /**
   * @param string|null $route
   *
   * @return $this
   */
  public function setRoute(?string $route): self
  {
    $this->route = $route;

    return $this;
  }
}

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

namespace Austral\SeoBundle\Attribute;

use Austral\EntityBundle\Attribute\AustralEntityAttribute;

/**
 * Austral Url Parameter Object.
 *
 * An entity with this attribute has a URL (UrlParameter) in each URL context it belongs to:
 *
 *   #[UrlParameterObject(methodGenerateLastPath: 'getTitle', methodUrlName: 'getTitle')]
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @final
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class UrlParameterObject extends AustralEntityAttribute
{
  /**
   * UrlParameterObject constructor
   *
   * @param string|null $methodGenerateLastPath Method of the entity giving the last segment of the path (slug), __toString() by default
   * @param string|null $methodUrlName          Method of the entity giving the name of the URL, __toString() by default
   * @param string|null $keyForObjectLink       Key of the class in the internal links, the short name of the class by default
   * @param string|null $route                  Route of the pages of the entity, austral_seo.routes.page by default
   */
  public function __construct(
    public ?string $methodGenerateLastPath = null,
    public ?string $methodUrlName = null,
    public ?string $keyForObjectLink = null,
    public ?string $route = null,
  ) {
  }
}

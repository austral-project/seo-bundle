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

use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Index\IndexedUrl;

/**
 * Austral Url Parameter Aware Interface.
 *
 * An object with a URL that gives it to the templates (object.urlParameter), read from the compact index without SQL
 * query of its own. Implemented by UrlParameterTrait; the loader is given when the object is loaded.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @interface
 */
interface UrlParameterAwareInterface
{
  /**
   * The loader of the URLs of the objects: a closure receiving the object and a context (null for the current one)
   * and returning the URL of the object in it (a copy of the object gets its own URL).
   *
   * @param \Closure(object, UrlContext|null): (IndexedUrl|null) $loader
   *
   * @return $this
   */
  public function setUrlParameterLoader(\Closure $loader): static;

  /**
   * The URL of the object in a context, the current one by default. Nothing is created or generated: null when the
   * object has no URL in this context.
   *
   * @param UrlContext|null $context
   *
   * @return IndexedUrl|null
   */
  public function getUrlParameter(?UrlContext $context = null): ?IndexedUrl;
}

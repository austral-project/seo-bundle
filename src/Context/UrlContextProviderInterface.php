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

namespace Austral\SeoBundle\Context;

use Austral\Contracts\Entity\EntityInterface;

/**
 * Austral Url Context Provider Interface.
 *
 * Gives the URL contexts of the site. seo-bundle provides SingleSiteUrlContextProvider (a single domain, one context
 * by language); a multi-domain bundle replaces it by overriding the alias of this interface:
 *
 *   Austral\SeoBundle\Context\UrlContextProviderInterface:
 *     alias: <the provider of the bundle>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
interface UrlContextProviderInterface
{
  /**
   * getCurrentContext
   * The context of the current request (the first context outside of a request).
   *
   * @return UrlContext
   */
  public function getCurrentContext(): UrlContext;

  /**
   * getContexts
   * Every context served by the site (generation, sitemap, hreflang), the default one first.
   *
   * @return list<UrlContext>
   */
  public function getContexts(): array;

  /**
   * getObjectContexts
   * The contexts in which an object has a URL: the contexts of its domain, or one by site for an object of every
   * domain.
   *
   * @param EntityInterface<object> $object
   *
   * @return list<UrlContext>
   */
  public function getObjectContexts(EntityInterface $object): array;

  /**
   * isAllowedParent
   * Whether a page can be the parent of an object (TreePageInterface): an object of every domain only belongs to an
   * object of every domain. Checked when the URLs of the object are generated.
   *
   * @param EntityInterface<object> $object
   * @param EntityInterface<object> $parent
   *
   * @return bool
   */
  public function isAllowedParent(EntityInterface $object, EntityInterface $parent): bool;

  /**
   * getHost
   * Host of the absolute URLs of the context, null when it is not known (the host of the request is used).
   *
   * @param UrlContext $context
   *
   * @return string|null
   */
  public function getHost(UrlContext $context): ?string;

  /**
   * getScheme
   * Scheme of the absolute URLs of the context (https, http).
   *
   * @param UrlContext $context
   *
   * @return string
   */
  public function getScheme(UrlContext $context): string;

  /**
   * getSettings
   * SEO settings of the context.
   *
   * @param UrlContext $context
   *
   * @return UrlContextSettings
   */
  public function getSettings(UrlContext $context): UrlContextSettings;

  /**
   * getLabel
   * Name of the context shown in the admin (sections of the URLs, fieldsets of the SEO form).
   *
   * @param UrlContext $context
   *
   * @return string
   */
  public function getLabel(UrlContext $context): string;
}

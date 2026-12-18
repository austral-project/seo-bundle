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

namespace Austral\SeoBundle\Seo;

use Austral\SeoBundle\Context\UrlContext;

/**
 * Austral Social Profile Provider Interface.
 *
 * Gives the social profiles of the site of a URL context (Facebook, LinkedIn, X...) and the name of the organization
 * behind it, read through SocialProfiles: twitter:site of SeoMetadata, and the JSON-LD Organization of the homepage
 * (OrganizationJsonLdProvider: name, sameAs).
 * Optional: seo-bundle provides no implementation; a bundle of a higher layer (website-bundle) or the application
 * gives one with an alias of this interface:
 *
 *   Austral\SeoBundle\Seo\SocialProfileProviderInterface:
 *     alias: <the provider>
 *
 * Its methods are called while the <head> of a page is rendered: they must not throw (a profile without valid URL is
 * left out). The provider is created only when the profiles are read (SocialProfiles receives it lazily).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
interface SocialProfileProviderInterface
{
  /**
   * getSocialProfileUrls
   * The absolute URLs of the social profiles of the site of the context, in their order. SocialProfiles keeps the
   * http and https URLs only.
   *
   * @param UrlContext $context
   *
   * @return list<string>
   */
  public function getSocialProfileUrls(UrlContext $context): array;

  /**
   * getOrganizationName
   * The name of the organization of the site of the context, null when it is not known (SocialProfiles then uses
   * the title suffix of the context settings).
   *
   * @param UrlContext $context
   *
   * @return string|null
   */
  public function getOrganizationName(UrlContext $context): ?string;
}

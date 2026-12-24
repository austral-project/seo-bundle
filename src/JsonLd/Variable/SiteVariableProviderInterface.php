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

namespace Austral\SeoBundle\JsonLd\Variable;

use Austral\SeoBundle\Context\UrlContext;

/**
 * Austral Site Variable Provider Interface.
 *
 * Gives the variables of the site of a URL context, "%site.…%" (SiteVariables): its name, its logo, its social
 * profiles... by context (the name and the logo of the domain on a site with several domains). Implemented by
 * website-bundle (social networks), domain-bundle (name and logo of the domain) or the application; seo-bundle only
 * gives what its configuration knows (the name from the title suffix, the URL of the homepage, priority -100).
 *
 * The variables known by every site are SiteVariables::NAME, URL, LOGO and SAME_AS (the social profiles: sameAs of
 * the Organization, twitter:site); a provider declares the other ones in getSiteVariables(). For a variable, the value
 * of the provider with the highest priority wins, an empty value (null, "", []) leaving it to the next one.
 *
 * Tag the service (no autoconfiguration):
 *
 *   App\Seo\SiteVariableProvider:
 *     tags:
 *       - { name: austral_seo.site_variable_provider, priority: 0 }
 *
 * Its methods are called while the <head> of a page is rendered: they must not throw. The providers are created only
 * when the variables of the site are read.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
interface SiteVariableProviderInterface
{
  /**
   * Tag of the providers.
   */
  public const string TAG = 'austral_seo.site_variable_provider';

  /**
   * getSiteVariables
   * The variables the provider adds to the standard ones, named "site.<name>" (group VariableGroup::Site); none
   * when it only gives standard variables.
   *
   * @return list<Variable>
   */
  public function getSiteVariables(): array;

  /**
   * getSiteValues
   * The values of the variables of the site of the context, by name ("site.name" => "Acme"): a text, an absolute URL
   * (url, logo and the images), a list of absolute URLs (sameAs)... A variable the provider does not know is left out.
   *
   * @param UrlContext $context
   *
   * @return array<string, mixed>
   */
  public function getSiteValues(UrlContext $context): array;
}

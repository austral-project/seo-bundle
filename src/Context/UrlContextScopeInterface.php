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

/**
 * Austral Url Context Scope Interface.
 *
 * The URL contexts of the site that the current user may see in the admin (the URLs, the redirections, the SEO
 * optimization, the columns of the URLs of a list): a scope can hide some of them (domain-bundle: the contexts of the
 * domains of the user). The website, the sitemap and the URLs themselves are not concerned. Tagged
 * austral_seo.url_context_scope (automatic for the classes of the application implementing this interface).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
interface UrlContextScopeInterface
{
  /**
   * Tag of the scopes.
   */
  public const string TAG = 'austral_seo.url_context_scope';

  /**
   * isAllowed
   *
   * @param UrlContext $context
   *
   * @return bool False when the current user may not see the context
   */
  public function isAllowed(UrlContext $context): bool;
}

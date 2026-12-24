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

namespace Austral\SeoBundle\JsonLd;

/**
 * Austral Json Ld Provider Interface.
 *
 * Gives JSON-LD nodes (schema.org) for the page of a context: JsonLdCollector puts the nodes of every provider in the
 * single script of the page ({"@context": "https://schema.org", "@graph": [...]}). A node is an array such as
 * ['@type' => 'Organization', '@id' => '<url>#organization', 'name' => ...], without "@context". When two nodes have
 * the same "@id", the node of the provider with the highest priority is kept: a provider of the application (priority
 * 0 by default) replaces a node of the structured data set in the admin (MappedJsonLdProvider, priority -100).
 *
 * A provider is called while the <head> of the page is rendered: it must not throw. JsonLdCollector logs and ignores
 * the nodes of a provider that throws, so the page is still rendered. A provider is never called on a protected page
 * (its URL in the index, or its access): such a page has no JSON-LD at all.
 *
 * A service implementing this interface is tagged automatically (autoconfiguration); otherwise, tag it:
 *
 *   App\JsonLd\ArticleJsonLdProvider:
 *     tags:
 *       - { name: austral_seo.json_ld_provider, priority: 10 }
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
interface JsonLdProviderInterface
{
  /**
   * Tag of the providers.
   */
  public const string TAG = 'austral_seo.json_ld_provider';

  /**
   * nodes
   * The JSON-LD nodes of the page of the context, none when the provider has nothing for it.
   *
   * @param JsonLdContext $context
   *
   * @return iterable<array<string, mixed>>
   */
  public function nodes(JsonLdContext $context): iterable;
}

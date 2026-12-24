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

namespace Austral\SeoBundle\JsonLd\Mapping;

use Austral\SeoBundle\JsonLd\JsonLdContext;

/**
 * Austral Item List Resolver Interface.
 *
 * The objects listed by a page, found before the page is rendered, for the automatic lists of its JSON-LD (ItemList
 * of a page "News"): a bundle that shows lists in a page (the blocks of a list of content-block-bundle) tells which
 * objects the page lists, so the JSON-LD stays in the <head>. ItemListLoader uses, in this order: the list given by
 * the controller (JsonLdItemList), then the first resolver that handles the page (the resolvers by priority of their
 * tag), then the source of list set on the mapping in the admin. The objects given pass the same filter as the other
 * sources (ItemListType: published and not protected in the context of the page, read in the index of the URLs; at
 * most the limit).
 * A service with the tag austral_seo.json_ld_item_list_resolver (and a priority):
 *
 *   Acme\BlockBundle\Bridge\Seo\BlockItemListResolver:
 *     tags:
 *       - { name: austral_seo.json_ld_item_list_resolver, priority: 0 }
 *
 * Called while the <head> of the page is rendered: it must not throw, nor render the page.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
interface ItemListResolverInterface
{
  /**
   * Tag of the resolvers.
   */
  public const string TAG = 'austral_seo.json_ld_item_list_resolver';

  /**
   * resolve
   * Objects listed by the page of the context, null when this resolver does not handle it.
   *
   * @param JsonLdContext $context
   * @param int           $limit   The most objects used (the following ones are ignored)
   *
   * @return iterable<object>|null
   */
  public function resolve(JsonLdContext $context, int $limit): ?iterable;
}

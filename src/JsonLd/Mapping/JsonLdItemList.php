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

use Symfony\Contracts\Service\ResetInterface;

/**
 * Austral Json Ld Item List.
 *
 * The list of objects shown by the page of the current request, given by its controller (public alias
 * austral.seo.json_ld_item_list), before the <head> is rendered:
 *
 *   $jsonLdItemList->setItems($news);
 *
 * The automatic lists of the JSON-LD (ItemList of a page "News") use it first, so they are always the list shown;
 * without it, the list of a resolver (ItemListResolverInterface: the blocks of a page, found before it is rendered),
 * else the source of list set on the mapping in the admin (ItemListLoader). Forgotten at the end of the request
 * (kernel.reset).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class JsonLdItemList implements ResetInterface
{
  /**
   * @var list<object>|null null: no list given
   */
  private ?array $items = null;

  /**
   * setItems
   * The objects shown by the page, in their order; the values that are not objects are left out.
   *
   * @param iterable<mixed> $items
   *
   * @return $this
   */
  public function setItems(iterable $items): static
  {
    $this->items = [];
    foreach ($items as $item)
    {
      if (\is_object($item))
      {
        $this->items[] = $item;
      }
    }

    return $this;
  }

  /**
   * getItems
   * The objects given by the page, null when it gave none.
   *
   * @return list<object>|null
   */
  public function getItems(): ?array
  {
    return $this->items;
  }

  /**
   * {@inheritDoc}
   */
  public function reset(): void
  {
    $this->items = null;
  }
}

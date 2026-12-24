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
use Austral\SeoBundle\JsonLd\Variable\VariableScope;

/**
 * Austral Build Context.
 *
 * What a type reads to build its automatic properties (JsonLdTypeInterface::automaticValue()): the page, the scope of
 * its variables (its object), the mapping and the objects of the list of the page (the list given by the controller,
 * JsonLdItemList, else the list of a resolver, ItemListResolverInterface, else the source of list of the mapping:
 * ItemListLoader), loaded at the first call.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class BuildContext
{
  /**
   * @var list<object>|null
   */
  private ?array $items = null;

  /**
   * BuildContext constructor
   *
   * @param VariableScope                $scope
   * @param MappingRow                   $mapping
   * @param \Closure(self): list<object> $itemsLoader Loads the objects of the list of the page
   */
  public function __construct(
    public readonly VariableScope $scope,
    public readonly MappingRow $mapping,
    private readonly \Closure $itemsLoader,
  ) {
  }

  /**
   * getPage
   *
   * @return JsonLdContext
   */
  public function getPage(): JsonLdContext
  {
    return $this->scope->page;
  }

  /**
   * getItems
   * The objects of the list of the page, loaded at the first call.
   *
   * @return list<object>
   */
  public function getItems(): array
  {
    return $this->items ??= ($this->itemsLoader)($this);
  }
}

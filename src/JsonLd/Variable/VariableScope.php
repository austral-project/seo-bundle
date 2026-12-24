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

use Austral\SeoBundle\JsonLd\JsonLdContext;

/**
 * Austral Variable Scope.
 *
 * What the variables of a template are read on (VariableResolver): the page (JsonLdContext), its object and the class
 * of its type of page, and, in the sub-properties of a list, the object of the item and the class of the items.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class VariableScope
{
  /**
   * VariableScope constructor
   *
   * @param JsonLdContext     $page
   * @param object|null       $object      Object of the page
   * @param class-string|null $objectClass Class of the type of page (the variables "%object.…%")
   * @param object|null       $item        Object of the item of a list
   * @param class-string|null $itemClass   Class of the items of the list (the variables "%item.…%")
   */
  public function __construct(
    public JsonLdContext $page,
    public ?object $object = null,
    public ?string $objectClass = null,
    public ?object $item = null,
    public ?string $itemClass = null,
  ) {
  }

  /**
   * withItem
   * The same scope on an item of a list.
   *
   * @param object       $item
   * @param class-string $itemClass
   *
   * @return self
   */
  public function withItem(object $item, string $itemClass): self
  {
    return new self($this->page, $this->object, $this->objectClass, $item, $itemClass);
  }
}

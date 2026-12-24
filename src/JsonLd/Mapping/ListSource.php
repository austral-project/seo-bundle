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

/**
 * Austral List Source.
 *
 * The source of list set on a mapping in the admin (ItemList of a page "News"), used when the page gives no list
 * (JsonLdItemList, ItemListResolverInterface): the objects of a class with a published URL in the context of the
 * page, optionally filtered by a relation of the class (a category, a tag, an author: filterField) on one or several
 * of its objects (filterValues, their identifiers), in the order of one of their fields, at most "limit"
 * (ItemListLoader). Saved as JSON in the mapping. MAX_LIMIT also bounds the lists of the JSON-LD built from a
 * collection of an object (VariableResolver) and the list given by the page (ItemListType).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class ListSource
{
  /**
   * Maximum number of objects of a list.
   */
  public const int MAX_LIMIT = 100;

  /**
   * Number of objects by default.
   */
  public const int DEFAULT_LIMIT = 10;

  /**
   * Values of the filter at most.
   */
  public const int MAX_FILTER_VALUES = 100;

  /**
   * ListSource constructor
   *
   * @param class-string   $class          Class of the objects (an entity with a URL)
   * @param string|null    $orderField     Field of the order (a variable of the class), the order of the URLs otherwise
   * @param OrderDirection $orderDirection
   * @param int            $limit          1 to MAX_LIMIT
   * @param string|null    $filterField    Relation of the class that filters the objects (checked by ItemListLoader)
   * @param list<string>   $filterValues   Identifiers of the objects of the relation kept (one of them is enough)
   */
  public function __construct(
    public string $class,
    public ?string $orderField = null,
    public OrderDirection $orderDirection = OrderDirection::Desc,
    public int $limit = self::DEFAULT_LIMIT,
    public ?string $filterField = null,
    public array $filterValues = [],
  ) {
  }

  /**
   * hasFilter
   * Whether the objects are filtered by a relation (a relation and at least one value).
   *
   * @return bool
   */
  public function hasFilter(): bool
  {
    return null !== $this->filterField && [] !== $this->filterValues;
  }

  /**
   * fromArray
   * The source saved in a mapping, null without class.
   *
   * @param array<array-key, mixed>|null $value
   *
   * @return self|null
   */
  public static function fromArray(?array $value): ?self
  {
    $class = $value['class'] ?? null;
    if (!\is_string($class) || !class_exists($class))
    {
      return null;
    }
    $orderField = $value['orderField'] ?? null;
    $limit = $value['limit'] ?? null;
    $filterField = $value['filterField'] ?? null;
    // A name of field: letters, digits and "_" (checked again on the metadata of the class by ItemListLoader)
    $isFieldName = static fn (mixed $field): bool => \is_string($field) && 1 === preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $field);
    $filterValues = [];
    foreach (\is_array($value['filterValues'] ?? null) ? $value['filterValues'] : [] as $filterValue)
    {
      if ((\is_string($filterValue) || \is_int($filterValue)) && '' !== (string) $filterValue && !\in_array((string) $filterValue, $filterValues, true))
      {
        $filterValues[] = (string) $filterValue;
      }
    }

    return new self(
      $class,
      $isFieldName($orderField) && \is_string($orderField) ? $orderField : null,
      OrderDirection::tryFrom(\is_string($value['orderDirection'] ?? null) ? $value['orderDirection'] : '') ?? OrderDirection::Desc,
      \is_int($limit) ? max(1, min(self::MAX_LIMIT, $limit)) : self::DEFAULT_LIMIT,
      $isFieldName($filterField) && \is_string($filterField) ? $filterField : null,
      \array_slice($filterValues, 0, self::MAX_FILTER_VALUES),
    );
  }

  /**
   * toArray
   *
   * @return array{class: class-string, orderField: string|null, orderDirection: string, limit: int, filterField: string|null, filterValues: list<string>}
   */
  public function toArray(): array
  {
    return [
      'class' => $this->class,
      'orderField' => $this->orderField,
      'orderDirection' => $this->orderDirection->value,
      'limit' => $this->limit,
      'filterField' => $this->filterField,
      'filterValues' => $this->filterValues,
    ];
  }
}

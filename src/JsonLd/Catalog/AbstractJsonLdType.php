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

namespace Austral\SeoBundle\JsonLd\Catalog;

use Austral\SeoBundle\JsonLd\Mapping\BuildContext;

/**
 * Austral Abstract Json Ld Type.
 *
 * Base of the types of the catalog: a type gives its key, its schema.org type, its group and its properties
 * (properties()); the label is json_ld.types.<key>, the fragment of the "@id" is "#<key>" ("_" written "-"). A type
 * with automatic properties overrides automaticValue(), a type with sub-types getSubTypes(), a type with nested nodes
 * ("offers.price") getNestedTypes(), a type of the site isSiteWide(). postalAddress() and aggregateRating() give the
 * properties of the nested nodes shared by several types.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
abstract class AbstractJsonLdType implements JsonLdTypeInterface
{
  /**
   * @var list<JsonLdProperty>|null the properties, built at the first call
   */
  private ?array $properties = null;

  /**
   * properties
   * The properties of the type, in their order.
   *
   * @return list<JsonLdProperty>
   */
  abstract protected function properties(): array;

  /**
   * {@inheritDoc}
   */
  public function getSubTypes(): array
  {
    return [];
  }

  /**
   * {@inheritDoc}
   */
  public function getNestedTypes(): array
  {
    return [];
  }

  /**
   * {@inheritDoc}
   */
  public function getAdditionalTypes(): array
  {
    return [];
  }

  /**
   * {@inheritDoc}
   */
  public function getLabel(): string
  {
    return 'json_ld.types.'.$this->getKey();
  }

  /**
   * {@inheritDoc}
   */
  public function getProperties(): array
  {
    return $this->properties ??= $this->properties();
  }

  /**
   * {@inheritDoc}
   */
  public function getProperty(string $name): ?JsonLdProperty
  {
    foreach ($this->getProperties() as $property)
    {
      if ($property->name === $name)
      {
        return $property;
      }
    }

    return null;
  }

  /**
   * {@inheritDoc}
   */
  public function getIdFragment(): string
  {
    return '#'.str_replace('_', '-', $this->getKey());
  }

  /**
   * {@inheritDoc}
   */
  public function isSiteWide(): bool
  {
    return false;
  }

  /**
   * {@inheritDoc}
   */
  public function usesListSource(): bool
  {
    return false;
  }

  /**
   * {@inheritDoc}
   */
  public function automaticValue(JsonLdProperty $property, BuildContext $context): mixed
  {
    return null;
  }

  /**
   * postalAddress
   * The properties of a PostalAddress under a path ("address", "location.address"); the type declares the node
   * ("<path>" => "PostalAddress") in getNestedTypes().
   *
   * @param string       $path
   * @param list<string> $required Names of the required properties of the address ("addressCountry")
   *
   * @return list<JsonLdProperty>
   */
  protected function postalAddress(string $path, array $required = []): array
  {
    $properties = [];
    foreach (['streetAddress', 'postalCode', 'addressLocality', 'addressRegion', 'addressCountry'] as $name)
    {
      $properties[] = JsonLdProperty::text("{$path}.{$name}", \in_array($name, $required, true));
    }

    return $properties;
  }

  /**
   * aggregateRating
   * The properties of an AggregateRating under a path ("aggregateRating"): its value, its number of ratings and of
   * reviews (Google needs one of them) and its best and worst values; the type declares the node
   * ("<path>" => "AggregateRating") in getNestedTypes().
   *
   * @param string $path
   * @param bool   $required Whether the value of the rating is required
   *
   * @return list<JsonLdProperty>
   */
  protected function aggregateRating(string $path, bool $required = false): array
  {
    return [
      JsonLdProperty::number("{$path}.ratingValue", $required),
      JsonLdProperty::number("{$path}.ratingCount"),
      JsonLdProperty::number("{$path}.reviewCount"),
      JsonLdProperty::number("{$path}.bestRating"),
      JsonLdProperty::number("{$path}.worstRating"),
    ];
  }
}

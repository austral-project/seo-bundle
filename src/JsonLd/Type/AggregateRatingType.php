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

namespace Austral\SeoBundle\JsonLd\Type;

use Austral\SeoBundle\JsonLd\Catalog\AbstractJsonLdType;
use Austral\SeoBundle\JsonLd\Catalog\JsonLdProperty;
use Austral\SeoBundle\JsonLd\Catalog\JsonLdTypeGroup;

/**
 * Austral Aggregate Rating Type.
 *
 * AggregateRating (schema.org, rich result "Review snippet" of Google): the average rating of an item (a product by
 * default, chosen by "itemReviewed.@type" in ReviewType::ITEM_REVIEWED_TYPES). Google requires the name of the item,
 * the value of the rating and its number of ratings or of reviews (one of the two). The types with a rating (product,
 * recipe...) also have their own aggregateRating.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class AggregateRatingType extends AbstractJsonLdType
{
  /**
   * {@inheritDoc}
   */
  public function getKey(): string
  {
    return 'aggregate_rating';
  }

  /**
   * {@inheritDoc}
   */
  public function getSchemaType(): string
  {
    return 'AggregateRating';
  }

  /**
   * {@inheritDoc}
   */
  public function getGroup(): JsonLdTypeGroup
  {
    return JsonLdTypeGroup::Google;
  }

  /**
   * {@inheritDoc}
   */
  public function getNestedTypes(): array
  {
    return [
      'itemReviewed' => 'Product',
    ];
  }

  /**
   * {@inheritDoc}
   */
  protected function properties(): array
  {
    return [
      JsonLdProperty::nodeType('itemReviewed.@type', ReviewType::ITEM_REVIEWED_TYPES, default: 'Product'),
      JsonLdProperty::text('itemReviewed.name', required: true, default: '%page.name%'),
      JsonLdProperty::number('ratingValue', required: true),
      JsonLdProperty::number('ratingCount'),
      JsonLdProperty::number('reviewCount'),
      JsonLdProperty::number('bestRating'),
      JsonLdProperty::number('worstRating'),
    ];
  }
}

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
 * Austral Review Type.
 *
 * Review (schema.org, rich result "Review snippet" of Google): a review of an item (a product by default, chosen by
 * "itemReviewed.@type" in ITEM_REVIEWED_TYPES: Book, Course, Event, LocalBusiness, Movie, Organization, Product,
 * Recipe, SoftwareApplication...). Google requires its author, its rating and the name of the item.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ReviewType extends AbstractJsonLdType
{
  /**
   * The types of the item reviewed accepted by the review snippets of Google.
   */
  public const array ITEM_REVIEWED_TYPES = [
    'Book', 'Course', 'CreativeWorkSeason', 'CreativeWorkSeries', 'Episode', 'Event', 'Game', 'HowTo',
    'LocalBusiness', 'MediaObject', 'Movie', 'MusicPlaylist', 'MusicRecording', 'Organization', 'Product', 'Recipe',
    'SoftwareApplication',
  ];

  /**
   * {@inheritDoc}
   */
  public function getKey(): string
  {
    return 'review';
  }

  /**
   * {@inheritDoc}
   */
  public function getSchemaType(): string
  {
    return 'Review';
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
      'reviewRating' => 'Rating',
    ];
  }

  /**
   * {@inheritDoc}
   */
  protected function properties(): array
  {
    return [
      JsonLdProperty::nodeType('itemReviewed.@type', self::ITEM_REVIEWED_TYPES, default: 'Product'),
      JsonLdProperty::text('itemReviewed.name', required: true, default: '%page.name%'),
      JsonLdProperty::person('author', required: true),
      JsonLdProperty::number('reviewRating.ratingValue', required: true),
      JsonLdProperty::number('reviewRating.bestRating'),
      JsonLdProperty::number('reviewRating.worstRating'),
      JsonLdProperty::text('reviewBody'),
      JsonLdProperty::date('datePublished'),
      JsonLdProperty::organization('publisher', default: '%site.name%'),
    ];
  }
}

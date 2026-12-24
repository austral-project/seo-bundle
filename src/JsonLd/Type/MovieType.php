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
 * Austral Movie Type.
 *
 * Movie (schema.org, rich result "Movie carousel" of Google): a movie, on its own page, listed on a page of movies
 * with an ItemList (carousel). Google requires its name and an image.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class MovieType extends AbstractJsonLdType
{
  /**
   * {@inheritDoc}
   */
  public function getKey(): string
  {
    return 'movie';
  }

  /**
   * {@inheritDoc}
   */
  public function getSchemaType(): string
  {
    return 'Movie';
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
      'aggregateRating' => 'AggregateRating',
    ];
  }

  /**
   * {@inheritDoc}
   */
  protected function properties(): array
  {
    return [
      JsonLdProperty::text('name', required: true, default: '%page.name%'),
      JsonLdProperty::image('image', required: true, default: '%page.image%'),
      JsonLdProperty::text('description', default: '%page.description%'),
      JsonLdProperty::date('dateCreated'),
      JsonLdProperty::person('director'),
      JsonLdProperty::text('duration'),
      JsonLdProperty::text('genre'),
      ...$this->aggregateRating('aggregateRating'),
    ];
  }
}

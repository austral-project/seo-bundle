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
 * Austral Place Type.
 *
 * Place (schema.org): a place (a site, a venue, a shop without opening hours...), with its address and its
 * coordinates.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class PlaceType extends AbstractJsonLdType
{
  /**
   * {@inheritDoc}
   */
  public function getKey(): string
  {
    return 'place';
  }

  /**
   * {@inheritDoc}
   */
  public function getSchemaType(): string
  {
    return 'Place';
  }

  /**
   * {@inheritDoc}
   */
  public function getGroup(): JsonLdTypeGroup
  {
    return JsonLdTypeGroup::Base;
  }

  /**
   * {@inheritDoc}
   */
  public function getNestedTypes(): array
  {
    return [
      'address' => 'PostalAddress',
      'geo' => 'GeoCoordinates',
    ];
  }

  /**
   * {@inheritDoc}
   */
  protected function properties(): array
  {
    return [
      JsonLdProperty::text('name', required: true, default: '%page.name%'),
      JsonLdProperty::text('description', default: '%page.description%'),
      JsonLdProperty::url('url', default: '%page.url%'),
      JsonLdProperty::image('image', default: '%page.image%'),
      ...$this->postalAddress('address'),
      JsonLdProperty::number('geo.latitude'),
      JsonLdProperty::number('geo.longitude'),
      JsonLdProperty::url('hasMap'),
      JsonLdProperty::text('telephone'),
    ];
  }
}

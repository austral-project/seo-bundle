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
 * Austral Vacation Rental Type.
 *
 * VacationRental (schema.org, rich result "Vacation rental" of Google): a rental of a partner of Google (Hotel
 * Center). Google requires its name, its identifier, its images (8 at least: a list of images,
 * JsonLdProperty::imageList(), from a collection of the object or URLs one by line), its coordinates and the occupancy
 * of the accommodation (containsPlace).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class VacationRentalType extends AbstractJsonLdType
{
  /**
   * {@inheritDoc}
   */
  public function getKey(): string
  {
    return 'vacation_rental';
  }

  /**
   * {@inheritDoc}
   */
  public function getSchemaType(): string
  {
    return 'VacationRental';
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
      'address' => 'PostalAddress',
      'brand' => 'Brand',
      'containsPlace' => 'Accommodation',
      'containsPlace.occupancy' => 'QuantitativeValue',
      'containsPlace.floorSize' => 'QuantitativeValue',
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
      JsonLdProperty::text('identifier', required: true),
      JsonLdProperty::imageList('image', required: true, default: '%page.image%'),
      JsonLdProperty::number('latitude', required: true),
      JsonLdProperty::number('longitude', required: true),
      JsonLdProperty::text('description', default: '%page.description%'),
      JsonLdProperty::text('additionalType'),
      ...$this->postalAddress('address'),
      JsonLdProperty::text('brand.name'),
      JsonLdProperty::text('checkinTime'),
      JsonLdProperty::text('checkoutTime'),
      JsonLdProperty::text('knowsLanguage'),
      JsonLdProperty::text('containsPlace.additionalType'),
      JsonLdProperty::number('containsPlace.occupancy.value', required: true),
      JsonLdProperty::number('containsPlace.numberOfBedrooms'),
      JsonLdProperty::number('containsPlace.numberOfBathroomsTotal'),
      JsonLdProperty::number('containsPlace.numberOfRooms'),
      JsonLdProperty::number('containsPlace.floorSize.value'),
      JsonLdProperty::text('containsPlace.floorSize.unitCode'),
      ...$this->aggregateRating('aggregateRating'),
    ];
  }
}

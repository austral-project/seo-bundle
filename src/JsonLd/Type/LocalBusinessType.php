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
 * Austral Local Business Type.
 *
 * LocalBusiness (schema.org, rich result "Local business" of Google) and its usual sub-types (restaurant, store,
 * professional or legal service, medical business...): a business with a physical place. Google requires its name and
 * its address; servesCuisine, menu and acceptsReservations only apply to a restaurant (FoodEstablishment). The opening
 * hours come from a collection of the object (a line by days, opens, closes).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class LocalBusinessType extends AbstractJsonLdType
{
  /**
   * {@inheritDoc}
   */
  public function getKey(): string
  {
    return 'local_business';
  }

  /**
   * {@inheritDoc}
   */
  public function getSchemaType(): string
  {
    return 'LocalBusiness';
  }

  /**
   * {@inheritDoc}
   */
  public function getSubTypes(): array
  {
    return [
      'Restaurant',
      'CafeOrCoffeeShop',
      'BarOrPub',
      'Bakery',
      'Store',
      'ProfessionalService',
      'LegalService',
      'FinancialService',
      'RealEstateAgent',
      'MedicalBusiness',
      'Dentist',
      'HealthAndBeautyBusiness',
      'HomeAndConstructionBusiness',
      'AutomotiveBusiness',
      'LodgingBusiness',
      'TravelAgency',
      'SportsActivityLocation',
      'EntertainmentBusiness',
    ];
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
      'geo' => 'GeoCoordinates',
      'aggregateRating' => 'AggregateRating',
    ];
  }

  /**
   * {@inheritDoc}
   */
  protected function properties(): array
  {
    return [
      JsonLdProperty::text('name', required: true, default: '%site.name%'),
      ...$this->postalAddress('address', ['streetAddress']),
      JsonLdProperty::url('url', default: '%page.url%'),
      JsonLdProperty::text('description', default: '%page.description%'),
      JsonLdProperty::image('image', default: '%site.logo%'),
      JsonLdProperty::image('logo', default: '%site.logo%'),
      JsonLdProperty::text('telephone'),
      JsonLdProperty::text('email'),
      JsonLdProperty::text('priceRange'),
      JsonLdProperty::number('geo.latitude'),
      JsonLdProperty::number('geo.longitude'),
      JsonLdProperty::url('hasMap'),
      JsonLdProperty::list('openingHoursSpecification', 'OpeningHoursSpecification', [
        JsonLdProperty::text('dayOfWeek', required: true),
        JsonLdProperty::text('opens', required: true),
        JsonLdProperty::text('closes', required: true),
        JsonLdProperty::date('validFrom'),
        JsonLdProperty::date('validThrough'),
      ]),
      JsonLdProperty::text('servesCuisine'),
      JsonLdProperty::url('menu'),
      JsonLdProperty::boolean('acceptsReservations'),
      JsonLdProperty::urlList('sameAs', default: '%site.sameAs%'),
      ...$this->aggregateRating('aggregateRating'),
    ];
  }
}

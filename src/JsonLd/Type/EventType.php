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
 * Austral Event Type.
 *
 * Event (schema.org, rich result "Event" of Google) and its sub-types (concert, festival, exhibition...): an event at
 * a place, with its dates and its tickets. Google requires its name, its date of start and its place (with its
 * address for a physical place).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class EventType extends AbstractJsonLdType
{
  /**
   * {@inheritDoc}
   */
  public function getKey(): string
  {
    return 'event';
  }

  /**
   * {@inheritDoc}
   */
  public function getSchemaType(): string
  {
    return 'Event';
  }

  /**
   * {@inheritDoc}
   */
  public function getSubTypes(): array
  {
    return [
      'BusinessEvent',
      'ChildrensEvent',
      'ComedyEvent',
      'DanceEvent',
      'EducationEvent',
      'ExhibitionEvent',
      'Festival',
      'FoodEvent',
      'LiteraryEvent',
      'MusicEvent',
      'SaleEvent',
      'ScreeningEvent',
      'SocialEvent',
      'SportsEvent',
      'TheaterEvent',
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
      'location' => 'Place',
      'location.address' => 'PostalAddress',
      'offers' => 'Offer',
      'organizer' => 'Organization',
    ];
  }

  /**
   * {@inheritDoc}
   */
  protected function properties(): array
  {
    return [
      JsonLdProperty::text('name', required: true, default: '%page.name%'),
      JsonLdProperty::date('startDate', required: true),
      JsonLdProperty::date('endDate'),
      JsonLdProperty::text('description', default: '%page.description%'),
      JsonLdProperty::image('image', default: '%page.image%'),
      JsonLdProperty::text('eventStatus'),
      JsonLdProperty::text('eventAttendanceMode'),
      JsonLdProperty::text('location.name', required: true),
      JsonLdProperty::url('location.url'),
      ...$this->postalAddress('location.address'),
      JsonLdProperty::number('offers.price'),
      JsonLdProperty::text('offers.priceCurrency'),
      JsonLdProperty::text('offers.availability'),
      JsonLdProperty::url('offers.url'),
      JsonLdProperty::date('offers.validFrom'),
      JsonLdProperty::organization('organizer'),
      JsonLdProperty::url('organizer.url'),
      JsonLdProperty::person('performer'),
    ];
  }
}

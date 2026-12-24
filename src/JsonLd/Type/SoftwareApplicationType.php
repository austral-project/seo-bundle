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
 * Austral Software Application Type.
 *
 * SoftwareApplication (schema.org, rich result "Software app" of Google) and its sub-types MobileApplication,
 * WebApplication and VideoGame: an application. Google requires its name, the price of its offer (0 when it is free)
 * and its rating or a review.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class SoftwareApplicationType extends AbstractJsonLdType
{
  /**
   * {@inheritDoc}
   */
  public function getKey(): string
  {
    return 'software_application';
  }

  /**
   * {@inheritDoc}
   */
  public function getSchemaType(): string
  {
    return 'SoftwareApplication';
  }

  /**
   * {@inheritDoc}
   */
  public function getSubTypes(): array
  {
    return [
      'MobileApplication',
      'WebApplication',
      'VideoGame',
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
      'offers' => 'Offer',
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
      JsonLdProperty::text('description', default: '%page.description%'),
      JsonLdProperty::url('url', default: '%page.url%'),
      JsonLdProperty::image('image', default: '%page.image%'),
      JsonLdProperty::text('applicationCategory'),
      JsonLdProperty::text('operatingSystem'),
      JsonLdProperty::number('offers.price', required: true),
      JsonLdProperty::text('offers.priceCurrency'),
      ...$this->aggregateRating('aggregateRating'),
    ];
  }
}

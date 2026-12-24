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
 * Austral Offer Type.
 *
 * Offer (schema.org) and its sub-type AggregateOffer (lowPrice, highPrice, offerCount): an offer of an item (a
 * product by default, chosen by "itemOffered.@type"), as a node of its own; a Product, an Event... have their own
 * offers.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class OfferType extends AbstractJsonLdType
{
  /**
   * {@inheritDoc}
   */
  public function getKey(): string
  {
    return 'offer';
  }

  /**
   * {@inheritDoc}
   */
  public function getSchemaType(): string
  {
    return 'Offer';
  }

  /**
   * {@inheritDoc}
   */
  public function getSubTypes(): array
  {
    return [
      'AggregateOffer',
    ];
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
      'itemOffered' => 'Product',
    ];
  }

  /**
   * {@inheritDoc}
   */
  protected function properties(): array
  {
    return [
      JsonLdProperty::nodeType('itemOffered.@type', ['Product', 'Service', 'Event', 'CreativeWork', 'Trip', 'MenuItem'], default: 'Product'),
      JsonLdProperty::text('itemOffered.name', default: '%page.name%'),
      JsonLdProperty::number('price'),
      JsonLdProperty::text('priceCurrency'),
      JsonLdProperty::number('lowPrice'),
      JsonLdProperty::number('highPrice'),
      JsonLdProperty::number('offerCount'),
      JsonLdProperty::text('availability'),
      JsonLdProperty::text('itemCondition'),
      JsonLdProperty::url('url', default: '%page.url%'),
      JsonLdProperty::date('validFrom'),
      JsonLdProperty::date('priceValidUntil'),
      JsonLdProperty::organization('seller', default: '%site.name%'),
    ];
  }
}

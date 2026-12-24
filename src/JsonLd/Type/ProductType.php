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
 * Austral Product Type.
 *
 * Product (schema.org, rich results "Product snippet" and "Merchant listing" of Google): a product and its offer
 * (price, availability, shipping, return policy). Google requires its name, and its review, its rating or its offer;
 * a merchant listing also requires an image and the price and currency of the offer. Its images are a list
 * (JsonLdProperty::imageList()), from a collection of the object or URLs one by line.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ProductType extends AbstractJsonLdType
{
  /**
   * {@inheritDoc}
   */
  public function getKey(): string
  {
    return 'product';
  }

  /**
   * {@inheritDoc}
   */
  public function getSchemaType(): string
  {
    return 'Product';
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
      'brand' => 'Brand',
      'offers' => 'Offer',
      'offers.shippingDetails' => 'OfferShippingDetails',
      'offers.shippingDetails.shippingRate' => 'MonetaryAmount',
      'offers.shippingDetails.shippingDestination' => 'DefinedRegion',
      'offers.hasMerchantReturnPolicy' => 'MerchantReturnPolicy',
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
      JsonLdProperty::imageList('image', default: '%page.image%'),
      JsonLdProperty::text('description', default: '%page.description%'),
      JsonLdProperty::url('url', default: '%page.url%'),
      JsonLdProperty::text('sku'),
      JsonLdProperty::text('gtin'),
      JsonLdProperty::text('mpn'),
      JsonLdProperty::text('brand.name'),
      JsonLdProperty::text('color'),
      JsonLdProperty::text('material'),
      JsonLdProperty::number('offers.price'),
      JsonLdProperty::text('offers.priceCurrency'),
      JsonLdProperty::date('offers.priceValidUntil'),
      JsonLdProperty::text('offers.availability'),
      JsonLdProperty::text('offers.itemCondition'),
      JsonLdProperty::url('offers.url'),
      JsonLdProperty::organization('offers.seller'),
      JsonLdProperty::number('offers.shippingDetails.shippingRate.value'),
      JsonLdProperty::text('offers.shippingDetails.shippingRate.currency'),
      JsonLdProperty::text('offers.shippingDetails.shippingDestination.addressCountry'),
      JsonLdProperty::text('offers.hasMerchantReturnPolicy.applicableCountry'),
      JsonLdProperty::text('offers.hasMerchantReturnPolicy.returnPolicyCategory'),
      JsonLdProperty::number('offers.hasMerchantReturnPolicy.merchantReturnDays'),
      JsonLdProperty::text('offers.hasMerchantReturnPolicy.returnMethod'),
      JsonLdProperty::text('offers.hasMerchantReturnPolicy.returnFees'),
      ...$this->aggregateRating('aggregateRating'),
    ];
  }
}

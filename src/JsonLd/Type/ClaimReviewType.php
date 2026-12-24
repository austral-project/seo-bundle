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
 * Austral Claim Review Type.
 *
 * ClaimReview (schema.org): the fact check of a claim, read by Bing and the AI engines (Google no longer shows it).
 * Its rating is a text ("False", "Mostly true": reviewRating.alternateName), its claim is described by
 * itemReviewed.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ClaimReviewType extends AbstractJsonLdType
{
  /**
   * {@inheritDoc}
   */
  public function getKey(): string
  {
    return 'claim_review';
  }

  /**
   * {@inheritDoc}
   */
  public function getSchemaType(): string
  {
    return 'ClaimReview';
  }

  /**
   * {@inheritDoc}
   */
  public function getGroup(): JsonLdTypeGroup
  {
    return JsonLdTypeGroup::Ai;
  }

  /**
   * {@inheritDoc}
   */
  public function getNestedTypes(): array
  {
    return [
      'reviewRating' => 'Rating',
      'author' => 'Organization',
      'itemReviewed' => 'Claim',
      'itemReviewed.author' => 'Organization',
      'itemReviewed.appearance' => 'CreativeWork',
    ];
  }

  /**
   * {@inheritDoc}
   */
  protected function properties(): array
  {
    return [
      JsonLdProperty::text('claimReviewed', required: true),
      JsonLdProperty::text('reviewRating.alternateName', required: true),
      JsonLdProperty::number('reviewRating.ratingValue'),
      JsonLdProperty::number('reviewRating.bestRating'),
      JsonLdProperty::number('reviewRating.worstRating'),
      JsonLdProperty::url('url', required: true, default: '%page.url%'),
      JsonLdProperty::organization('author', required: true, default: '%site.name%'),
      JsonLdProperty::url('author.url', default: '%site.url%'),
      JsonLdProperty::date('datePublished'),
      JsonLdProperty::text('itemReviewed.author.name'),
      JsonLdProperty::date('itemReviewed.datePublished'),
      JsonLdProperty::url('itemReviewed.appearance.url'),
    ];
  }
}

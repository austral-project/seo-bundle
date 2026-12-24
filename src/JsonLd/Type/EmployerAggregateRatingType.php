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
 * Austral Employer Aggregate Rating Type.
 *
 * EmployerAggregateRating (schema.org, rich result "Employer aggregate rating" of Google): the rating of an employer
 * (the organization of the site by default) by its employees. Google requires the employer, the value of the rating
 * and its number of ratings or of reviews (one of the two).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class EmployerAggregateRatingType extends AbstractJsonLdType
{
  /**
   * {@inheritDoc}
   */
  public function getKey(): string
  {
    return 'employer_aggregate_rating';
  }

  /**
   * {@inheritDoc}
   */
  public function getSchemaType(): string
  {
    return 'EmployerAggregateRating';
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
      'itemReviewed' => 'Organization',
    ];
  }

  /**
   * {@inheritDoc}
   */
  protected function properties(): array
  {
    return [
      JsonLdProperty::organization('itemReviewed', required: true, default: '%site.name%'),
      JsonLdProperty::urlList('itemReviewed.sameAs', default: '%site.sameAs%'),
      JsonLdProperty::number('ratingValue', required: true),
      JsonLdProperty::number('ratingCount'),
      JsonLdProperty::number('reviewCount'),
      JsonLdProperty::number('bestRating'),
      JsonLdProperty::number('worstRating'),
    ];
  }
}

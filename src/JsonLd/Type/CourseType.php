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
 * Austral Course Type.
 *
 * Course (schema.org, rich result "Course list" of Google): a course of a catalog of courses, on its own page, listed
 * on a page of the catalog with an ItemList (carousel). Google requires its name, its description and its provider
 * (the organization of the site by default); the details of the course (offer, instance) are read by Bing and the AI
 * engines.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class CourseType extends AbstractJsonLdType
{
  /**
   * {@inheritDoc}
   */
  public function getKey(): string
  {
    return 'course';
  }

  /**
   * {@inheritDoc}
   */
  public function getSchemaType(): string
  {
    return 'Course';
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
      'provider' => 'Organization',
      'offers' => 'Offer',
      'hasCourseInstance' => 'CourseInstance',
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
      JsonLdProperty::text('description', required: true, default: '%page.description%'),
      JsonLdProperty::organization('provider', default: '%site.name%'),
      JsonLdProperty::url('provider.sameAs', default: '%site.url%'),
      JsonLdProperty::url('url', default: '%page.url%'),
      JsonLdProperty::image('image', default: '%page.image%'),
      JsonLdProperty::text('inLanguage', default: '%page.language%'),
      JsonLdProperty::text('educationalCredentialAwarded'),
      JsonLdProperty::number('offers.price'),
      JsonLdProperty::text('offers.priceCurrency'),
      JsonLdProperty::text('offers.category'),
      JsonLdProperty::text('hasCourseInstance.courseMode'),
      JsonLdProperty::text('hasCourseInstance.courseWorkload'),
      ...$this->aggregateRating('aggregateRating'),
    ];
  }
}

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
 * Austral Article Type.
 *
 * Article (schema.org, rich result "Article" of Google) and its sub-types NewsArticle and BlogPosting: a news, a post
 * of a blog... Google requires no property, the ones it recommends are proposed; with the paywalled content
 * (isAccessibleForFree, and the part behind the paywall: hasPart.cssSelector) and the parts read aloud by the
 * assistants (rich result "Speakable" of Google: speakable.cssSelector, a CSS selector). Its images are a list
 * (JsonLdProperty::imageList(): Google recommends several ratios, 16x9, 4x3 and 1x1), from a collection of the object
 * or URLs one by line.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ArticleType extends AbstractJsonLdType
{
  /**
   * {@inheritDoc}
   */
  public function getKey(): string
  {
    return 'article';
  }

  /**
   * {@inheritDoc}
   */
  public function getSchemaType(): string
  {
    return 'Article';
  }

  /**
   * {@inheritDoc}
   */
  public function getSubTypes(): array
  {
    return ['NewsArticle', 'BlogPosting'];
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
      'hasPart' => 'WebPageElement',
      'speakable' => 'SpeakableSpecification',
    ];
  }

  /**
   * {@inheritDoc}
   */
  protected function properties(): array
  {
    return [
      JsonLdProperty::text('headline', default: '%page.title%'),
      JsonLdProperty::text('description', default: '%page.description%'),
      JsonLdProperty::imageList('image', default: '%page.image%'),
      JsonLdProperty::date('datePublished'),
      JsonLdProperty::date('dateModified'),
      JsonLdProperty::boolean('isAccessibleForFree'),
      JsonLdProperty::boolean('hasPart.isAccessibleForFree'),
      JsonLdProperty::text('hasPart.cssSelector'),
      JsonLdProperty::text('speakable.cssSelector'),
      JsonLdProperty::person('author'),
      JsonLdProperty::organization('publisher', default: '%site.name%'),
      JsonLdProperty::url('url', default: '%page.url%'),
      JsonLdProperty::text('inLanguage', default: '%page.language%'),
    ];
  }
}

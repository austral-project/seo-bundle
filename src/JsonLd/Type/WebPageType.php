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
 * Austral Web Page Type.
 *
 * WebPage (schema.org) and its sub-types AboutPage, ContactPage, CollectionPage (a page listing objects, with an
 * ItemList) and SearchResultsPage: the page itself, from its SEO by default; with the paywalled content
 * (isAccessibleForFree, and the part behind the paywall: hasPart.cssSelector) and the parts read aloud by the
 * assistants (rich result "Speakable" of Google: speakable.cssSelector, a CSS selector).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class WebPageType extends AbstractJsonLdType
{
  /**
   * {@inheritDoc}
   */
  public function getKey(): string
  {
    return 'web_page';
  }

  /**
   * {@inheritDoc}
   */
  public function getSchemaType(): string
  {
    return 'WebPage';
  }

  /**
   * {@inheritDoc}
   */
  public function getSubTypes(): array
  {
    return ['AboutPage', 'ContactPage', 'CollectionPage', 'SearchResultsPage'];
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
      JsonLdProperty::text('name', required: true, default: '%page.title%'),
      JsonLdProperty::url('url', required: true, default: '%page.url%'),
      JsonLdProperty::text('description', default: '%page.description%'),
      JsonLdProperty::text('inLanguage', default: '%page.language%'),
      JsonLdProperty::image('image', default: '%page.image%'),
      JsonLdProperty::date('datePublished'),
      JsonLdProperty::date('dateModified'),
      JsonLdProperty::boolean('isAccessibleForFree'),
      JsonLdProperty::boolean('hasPart.isAccessibleForFree'),
      JsonLdProperty::text('hasPart.cssSelector'),
      JsonLdProperty::text('speakable.cssSelector'),
    ];
  }
}

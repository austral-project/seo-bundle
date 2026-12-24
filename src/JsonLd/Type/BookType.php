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
 * Austral Book Type.
 *
 * Book (schema.org): a book, read by Bing and the AI engines (the actions on books of Google need a partnership).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class BookType extends AbstractJsonLdType
{
  /**
   * {@inheritDoc}
   */
  public function getKey(): string
  {
    return 'book';
  }

  /**
   * {@inheritDoc}
   */
  public function getSchemaType(): string
  {
    return 'Book';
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
  protected function properties(): array
  {
    return [
      JsonLdProperty::text('name', required: true, default: '%page.name%'),
      JsonLdProperty::person('author', required: true),
      JsonLdProperty::url('url', default: '%page.url%'),
      JsonLdProperty::image('image', default: '%page.image%'),
      JsonLdProperty::text('description', default: '%page.description%'),
      JsonLdProperty::text('isbn'),
      JsonLdProperty::text('bookFormat'),
      JsonLdProperty::text('bookEdition'),
      JsonLdProperty::number('numberOfPages'),
      JsonLdProperty::text('inLanguage', default: '%page.language%'),
      JsonLdProperty::date('datePublished'),
      JsonLdProperty::organization('publisher'),
      JsonLdProperty::urlList('sameAs'),
    ];
  }
}

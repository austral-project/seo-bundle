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
 * Austral Web Site Type.
 *
 * WebSite (schema.org): the site, usually on the homepage ("<homepage>#website"); its name is the name of the site in
 * the results of Google.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class WebSiteType extends AbstractJsonLdType
{
  /**
   * {@inheritDoc}
   */
  public function getKey(): string
  {
    return 'website';
  }

  /**
   * {@inheritDoc}
   */
  public function getSchemaType(): string
  {
    return 'WebSite';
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
  public function isSiteWide(): bool
  {
    return true;
  }

  /**
   * {@inheritDoc}
   */
  protected function properties(): array
  {
    return [
      JsonLdProperty::text('name', required: true, default: '%site.name%'),
      JsonLdProperty::text('alternateName'),
      JsonLdProperty::url('url', required: true, default: '%site.url%'),
      JsonLdProperty::text('description'),
      JsonLdProperty::text('inLanguage', default: '%page.language%'),
      JsonLdProperty::organization('publisher', default: '%site.name%'),
    ];
  }
}

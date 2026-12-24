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
 * Austral Profile Page Type.
 *
 * ProfilePage (schema.org, rich result "Profile page" of Google): the page of a person (or of an organization, by
 * "mainEntity.@type") of a forum or of a social site. Google requires the name of its main entity.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ProfilePageType extends AbstractJsonLdType
{
  /**
   * {@inheritDoc}
   */
  public function getKey(): string
  {
    return 'profile_page';
  }

  /**
   * {@inheritDoc}
   */
  public function getSchemaType(): string
  {
    return 'ProfilePage';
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
      'mainEntity' => 'Person',
    ];
  }

  /**
   * {@inheritDoc}
   */
  protected function properties(): array
  {
    return [
      JsonLdProperty::url('url', default: '%page.url%'),
      JsonLdProperty::date('dateCreated'),
      JsonLdProperty::date('dateModified'),
      JsonLdProperty::nodeType('mainEntity.@type', ['Person', 'Organization'], default: 'Person'),
      JsonLdProperty::text('mainEntity.name', required: true, default: '%page.name%'),
      JsonLdProperty::text('mainEntity.alternateName'),
      JsonLdProperty::text('mainEntity.identifier'),
      JsonLdProperty::text('mainEntity.description', default: '%page.description%'),
      JsonLdProperty::image('mainEntity.image', default: '%page.image%'),
      JsonLdProperty::urlList('mainEntity.sameAs'),
    ];
  }
}

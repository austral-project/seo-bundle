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
 * Austral Person Type.
 *
 * Person (schema.org): a person (an author, a member of a team, a speaker...), on its own page.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class PersonType extends AbstractJsonLdType
{
  /**
   * {@inheritDoc}
   */
  public function getKey(): string
  {
    return 'person';
  }

  /**
   * {@inheritDoc}
   */
  public function getSchemaType(): string
  {
    return 'Person';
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
  protected function properties(): array
  {
    return [
      JsonLdProperty::text('name', required: true, default: '%page.name%'),
      JsonLdProperty::url('url', default: '%page.url%'),
      JsonLdProperty::image('image', default: '%page.image%'),
      JsonLdProperty::text('givenName'),
      JsonLdProperty::text('familyName'),
      JsonLdProperty::text('jobTitle'),
      JsonLdProperty::text('description', default: '%page.description%'),
      JsonLdProperty::text('email'),
      JsonLdProperty::text('telephone'),
      JsonLdProperty::organization('worksFor'),
      JsonLdProperty::urlList('sameAs'),
    ];
  }
}

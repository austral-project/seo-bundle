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
 * Austral Organization Type.
 *
 * Organization (schema.org, rich result "Organization" of Google): the organization behind the site, usually on the
 * homepage ("<homepage>#organization"): its name, its logo, its social profiles (sameAs)... from the variables of the
 * site by default.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class OrganizationType extends AbstractJsonLdType
{
  /**
   * {@inheritDoc}
   */
  public function getKey(): string
  {
    return 'organization';
  }

  /**
   * {@inheritDoc}
   */
  public function getSchemaType(): string
  {
    return 'Organization';
  }

  /**
   * {@inheritDoc}
   */
  public function getSubTypes(): array
  {
    return ['Corporation', 'NGO', 'OnlineStore', 'EducationalOrganization', 'GovernmentOrganization'];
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
      JsonLdProperty::url('url', default: '%site.url%'),
      JsonLdProperty::image('logo', default: '%site.logo%'),
      JsonLdProperty::text('description'),
      JsonLdProperty::text('email'),
      JsonLdProperty::text('telephone'),
      JsonLdProperty::urlList('sameAs', default: '%site.sameAs%'),
    ];
  }
}

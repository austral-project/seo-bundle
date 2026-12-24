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
 * Austral Dataset Type.
 *
 * Dataset (schema.org, rich result "Dataset" of Google, shown in Dataset Search): a set of data published by the
 * site. Google requires its name and its description (50 to 5000 characters).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class DatasetType extends AbstractJsonLdType
{
  /**
   * {@inheritDoc}
   */
  public function getKey(): string
  {
    return 'dataset';
  }

  /**
   * {@inheritDoc}
   */
  public function getSchemaType(): string
  {
    return 'Dataset';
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
      'distribution' => 'DataDownload',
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
      JsonLdProperty::url('url', default: '%page.url%'),
      JsonLdProperty::urlList('sameAs'),
      JsonLdProperty::text('alternateName'),
      JsonLdProperty::text('identifier'),
      JsonLdProperty::text('keywords'),
      JsonLdProperty::url('license'),
      JsonLdProperty::boolean('isAccessibleForFree'),
      JsonLdProperty::person('creator'),
      JsonLdProperty::organization('funder'),
      JsonLdProperty::text('version'),
      JsonLdProperty::text('temporalCoverage'),
      JsonLdProperty::text('spatialCoverage'),
      JsonLdProperty::text('measurementTechnique'),
      JsonLdProperty::url('distribution.contentUrl'),
      JsonLdProperty::text('distribution.encodingFormat'),
    ];
  }
}

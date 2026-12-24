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
 * Austral Image Object Type.
 *
 * ImageObject (schema.org, rich result "Image metadata" of Google): an image with its license, shown as "Licensable"
 * in Google Images. Google requires the URL of the image and one of its creator, its credit, its notice of copyright
 * or its license.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ImageObjectType extends AbstractJsonLdType
{
  /**
   * {@inheritDoc}
   */
  public function getKey(): string
  {
    return 'image_object';
  }

  /**
   * {@inheritDoc}
   */
  public function getSchemaType(): string
  {
    return 'ImageObject';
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
  protected function properties(): array
  {
    return [
      JsonLdProperty::image('contentUrl', required: true, default: '%page.image%'),
      JsonLdProperty::text('name'),
      JsonLdProperty::text('caption'),
      JsonLdProperty::url('license'),
      JsonLdProperty::url('acquireLicensePage'),
      JsonLdProperty::text('creditText'),
      JsonLdProperty::person('creator'),
      JsonLdProperty::text('copyrightNotice'),
    ];
  }
}

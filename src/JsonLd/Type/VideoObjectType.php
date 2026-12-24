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
 * Austral Video Object Type.
 *
 * VideoObject (schema.org, rich result "Video" of Google): a video of the page. Google requires its name, its
 * thumbnail and its date of upload; its duration is an ISO 8601 duration ("PT1M54S").
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class VideoObjectType extends AbstractJsonLdType
{
  /**
   * {@inheritDoc}
   */
  public function getKey(): string
  {
    return 'video_object';
  }

  /**
   * {@inheritDoc}
   */
  public function getSchemaType(): string
  {
    return 'VideoObject';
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
      JsonLdProperty::text('name', required: true, default: '%page.name%'),
      JsonLdProperty::image('thumbnailUrl', required: true, default: '%page.image%'),
      JsonLdProperty::date('uploadDate', required: true),
      JsonLdProperty::text('description', default: '%page.description%'),
      JsonLdProperty::url('contentUrl'),
      JsonLdProperty::url('embedUrl'),
      JsonLdProperty::text('duration'),
      JsonLdProperty::date('expires'),
    ];
  }
}

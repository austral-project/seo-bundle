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
 * Austral How To Type.
 *
 * HowTo (schema.org): the steps to do something, read by Bing and the AI engines (Google no longer shows it). Its
 * steps, supplies and tools come from collections of the object; its total time is an ISO 8601 duration.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class HowToType extends AbstractJsonLdType
{
  /**
   * {@inheritDoc}
   */
  public function getKey(): string
  {
    return 'how_to';
  }

  /**
   * {@inheritDoc}
   */
  public function getSchemaType(): string
  {
    return 'HowTo';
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
  public function getNestedTypes(): array
  {
    return [
      'estimatedCost' => 'MonetaryAmount',
    ];
  }

  /**
   * {@inheritDoc}
   */
  protected function properties(): array
  {
    return [
      JsonLdProperty::text('name', required: true, default: '%page.name%'),
      JsonLdProperty::text('description', default: '%page.description%'),
      JsonLdProperty::image('image', default: '%page.image%'),
      JsonLdProperty::text('totalTime'),
      JsonLdProperty::text('estimatedCost.currency'),
      JsonLdProperty::number('estimatedCost.value'),
      JsonLdProperty::list('supply', 'HowToSupply', [
        JsonLdProperty::text('name', required: true),
      ]),
      JsonLdProperty::list('tool', 'HowToTool', [
        JsonLdProperty::text('name', required: true),
      ]),
      JsonLdProperty::list('step', 'HowToStep', [
        JsonLdProperty::text('text', required: true),
        JsonLdProperty::text('name'),
        JsonLdProperty::url('url'),
        JsonLdProperty::image('image'),
      ], required: true),
    ];
  }
}

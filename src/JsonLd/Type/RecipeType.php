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
 * Austral Recipe Type.
 *
 * Recipe (schema.org, rich result "Recipe" of Google): a recipe, its times (ISO 8601 durations: "PT20M"), its yield
 * and its steps (a collection of the object). Google requires its name and an image; its images are a list
 * (JsonLdProperty::imageList(): Google recommends several ratios), from a collection of the object or URLs one by line.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class RecipeType extends AbstractJsonLdType
{
  /**
   * {@inheritDoc}
   */
  public function getKey(): string
  {
    return 'recipe';
  }

  /**
   * {@inheritDoc}
   */
  public function getSchemaType(): string
  {
    return 'Recipe';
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
      'nutrition' => 'NutritionInformation',
      'aggregateRating' => 'AggregateRating',
    ];
  }

  /**
   * {@inheritDoc}
   */
  protected function properties(): array
  {
    return [
      JsonLdProperty::text('name', required: true, default: '%page.name%'),
      JsonLdProperty::imageList('image', required: true, default: '%page.image%'),
      JsonLdProperty::text('description', default: '%page.description%'),
      JsonLdProperty::person('author'),
      JsonLdProperty::date('datePublished'),
      JsonLdProperty::text('prepTime'),
      JsonLdProperty::text('cookTime'),
      JsonLdProperty::text('totalTime'),
      JsonLdProperty::text('recipeYield'),
      JsonLdProperty::text('recipeCategory'),
      JsonLdProperty::text('recipeCuisine'),
      JsonLdProperty::text('keywords'),
      JsonLdProperty::text('nutrition.calories'),
      JsonLdProperty::textList('recipeIngredient'),
      JsonLdProperty::list('recipeInstructions', 'HowToStep', [
        JsonLdProperty::text('text', required: true),
        JsonLdProperty::text('name'),
        JsonLdProperty::url('url'),
        JsonLdProperty::image('image'),
      ]),
      ...$this->aggregateRating('aggregateRating'),
    ];
  }
}

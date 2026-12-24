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

namespace Austral\SeoBundle\Tests\JsonLd\Mapping;

use Austral\SeoBundle\Enum\JsonLdMappingTarget;
use Austral\SeoBundle\JsonLd\Mapping\JsonLdNodeBuilder;
use Austral\SeoBundle\JsonLd\Mapping\MappingRow;
use Austral\SeoBundle\JsonLd\Mapping\PropertyValue;
use Austral\SeoBundle\JsonLd\Mapping\ValueSource;
use Austral\SeoBundle\Tests\Fixtures\Entity\UrlParameter;
use Austral\SeoBundle\Tests\Fixtures\JsonLdKit;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The values of a mapping of the site stay read without the object when a more precise mapping (the pages chosen, a
 * URL) overrides the mapping of the site (MappingRow::$siteValues): withOverrides() keeps the properties of the site
 * that the more precise mapping does not set, along the chain site → pages chosen → URL; the node builder reads them
 * without the object, the other values with it.
 */
#[CoversClass(MappingRow::class)]
#[CoversClass(JsonLdNodeBuilder::class)]
final class MappingRowTest extends TestCase
{
  /**
   * The site overridden by the pages chosen, then by a URL: the properties of the site not overridden are the values
   * of the site; the state and the target of the most precise mapping.
   */
  public function testTheValuesOfTheSiteAlongTheChain(): void
  {
    $variable = new PropertyValue(ValueSource::Variable, 'object.name');
    $site = new MappingRow('article', null, ['headline' => $variable, 'description' => $variable, 'author' => $variable], target: JsonLdMappingTarget::Site);
    $pages = new MappingRow('article', null, ['description' => new PropertyValue(ValueSource::Text, null, 'Pages')], target: JsonLdMappingTarget::ObjectClass);
    $url = new MappingRow('article', 'NewsArticle', ['author' => new PropertyValue(ValueSource::Text, null, 'URL')], enabled: false, target: JsonLdMappingTarget::Url);

    self::assertTrue($site->isOfSite());
    self::assertSame([], $site->siteValues, 'A mapping of the site: its values are of the site by its target.');
    $overridden = $site->withOverrides($pages);
    self::assertSame(['headline', 'author'], $overridden->siteValues);
    self::assertSame(JsonLdMappingTarget::ObjectClass, $overridden->target);
    self::assertFalse($overridden->isOfSite());
    self::assertSame('Pages', $overridden->getValue('description')?->text);

    $final = $overridden->withOverrides($url);
    self::assertSame(['headline'], $final->siteValues, 'Along the chain: the values of the site not overridden.');
    self::assertSame(JsonLdMappingTarget::Url, $final->target);
    self::assertFalse($final->enabled);
    self::assertSame('NewsArticle', $final->subType);
    self::assertSame('URL', $final->getValue('author')?->text);
    self::assertEquals($variable, $final->getValue('headline'), 'The value of the site kept.');
  }

  /**
   * A mapping that does not come from the site (the type of page, #[JsonLd]) has no value of the site, overridden or
   * not.
   */
  public function testNoValueOfTheSiteWithoutSite(): void
  {
    $variable = new PropertyValue(ValueSource::Variable, 'object.name');
    $class = new MappingRow('article', null, ['headline' => $variable], target: JsonLdMappingTarget::ObjectClass);
    $attribute = new MappingRow('article', null, ['headline' => $variable]);
    $pages = new MappingRow('article', null, ['description' => $variable], target: JsonLdMappingTarget::ObjectClass);

    self::assertSame([], $class->withOverrides($pages)->siteValues);
    self::assertSame([], $attribute->withOverrides($pages)->siteValues);
    self::assertFalse($attribute->isOfSite());
  }

  /**
   * The node builder: a value of the site never reads the object (empty: not sent), a value of the more precise
   * mapping does, on the same node.
   */
  public function testTheBuilderReadsTheValuesOfTheSiteWithoutTheObject(): void
  {
    $kit = new JsonLdKit();
    $recipe = $kit->recipe('Pancakes');
    $url = $kit->seo->url($recipe);
    self::assertInstanceOf(UrlParameter::class, $url);
    $variable = new PropertyValue(ValueSource::Variable, 'object.name');
    $row = new MappingRow('article', null, ['headline' => $variable, 'description' => $variable], target: JsonLdMappingTarget::ObjectClass, siteValues: ['headline']);

    $built = $kit->builder->build($kit->type('article'), $row, $kit->scope($url));

    self::assertIsArray($built->node);
    self::assertSame('Pancakes', $built->node['description'] ?? null, 'The value of the more precise mapping: the object.');
    self::assertArrayNotHasKey('headline', $built->node, 'The value of the site: never the object.');

    $all = $kit->builder->build($kit->type('article'), new MappingRow('article', null, ['headline' => $variable], target: JsonLdMappingTarget::ObjectClass), $kit->scope($url));
    self::assertSame('Pancakes', $all->node['headline'] ?? null, 'Without value of the site: the object.');
  }
}

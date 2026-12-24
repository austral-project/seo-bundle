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

namespace Austral\SeoBundle\Tests\JsonLd\Catalog;

use Austral\SeoBundle\JsonLd\Catalog\JsonLdProperty;
use Austral\SeoBundle\JsonLd\Catalog\JsonLdTypeInterface;
use Austral\SeoBundle\JsonLd\Catalog\PropertyType;
use Austral\SeoBundle\JsonLd\JsonLdCollector;
use Austral\SeoBundle\JsonLd\Mapping\JsonLdNodeBuilder;
use Austral\SeoBundle\JsonLd\Mapping\ListSource;
use Austral\SeoBundle\JsonLd\Mapping\MappingRow;
use Austral\SeoBundle\JsonLd\Mapping\PropertyValue;
use Austral\SeoBundle\JsonLd\Mapping\ValueSource;
use Austral\SeoBundle\JsonLd\Type;
use Austral\SeoBundle\Tests\Fixtures\Entity\Page;
use Austral\SeoBundle\Tests\Fixtures\Entity\UrlParameter;
use Austral\SeoBundle\Tests\Fixtures\JsonLd\Entity\Recipe;
use Austral\SeoBundle\Tests\Fixtures\JsonLdKit;
use Austral\SeoBundle\Tests\Fixtures\TestSiteVariableProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Every type of the catalog gives a valid node: its schema.org type (or its sub-type), its "@id" on the page (or on
 * the homepage for a node of the site), the nested nodes with their "@type" (never a key "a.b"), no required property
 * missing when every property has a value; the reference JSON-LD of the main types.
 */
#[CoversClass(JsonLdNodeBuilder::class)]
#[CoversClass(JsonLdProperty::class)]
#[CoversClass(PropertyType::class)]
#[CoversClass(Type\WebSiteType::class)]
#[CoversClass(Type\OrganizationType::class)]
#[CoversClass(Type\ArticleType::class)]
#[CoversClass(Type\BreadcrumbListType::class)]
#[CoversClass(Type\FaqPageType::class)]
#[CoversClass(Type\ProductType::class)]
#[CoversClass(Type\EventType::class)]
final class JsonLdTypesTest extends TestCase
{
  /**
   * @return iterable<string, array{class-string<JsonLdTypeInterface>}>
   */
  public static function types(): iterable
  {
    foreach (JsonLdKit::TYPES as $class)
    {
      yield substr($class, (int) strrpos($class, '\\') + 1) => [$class];
    }
  }

  /**
   * The key (snake_case, the key of the configuration), the label and the labels of the properties are translated
   * in English and in French; the required properties of a list are in the list.
   *
   * @param class-string<JsonLdTypeInterface> $class
   */
  #[DataProvider('types')]
  public function testTheTypeIsDescribed(string $class): void
  {
    $type = new JsonLdKit()->registry->resolve($this->key($class))[0] ?? null;
    self::assertInstanceOf($class, $type);
    self::assertMatchesRegularExpression('/^[a-z][a-z0-9_]*$/', $type->getKey());
    self::assertMatchesRegularExpression('/^[A-Z][A-Za-z]+$/', $type->getSchemaType());
    self::assertNotSame([], $type->getProperties());
    foreach (['en', 'fr'] as $language)
    {
      $translations = $this->translations($language);
      self::assertArrayHasKey($type->getLabel(), $translations, "{$language}: {$type->getLabel()}");
      foreach ($type->getProperties() as $property)
      {
        self::assertArrayHasKey($property->label(), $translations, "{$language}: {$property->label()}");
        foreach ($property->children as $child)
        {
          self::assertArrayHasKey($child->label(), $translations, "{$language}: {$child->label()}");
        }
      }
    }
    $names = array_map(static fn (JsonLdProperty $property): string => $property->name, $type->getProperties());
    self::assertSame(array_unique($names), $names, 'A property once.');
    foreach ($type->getProperties() as $property)
    {
      self::assertSame($property, $type->getProperty($property->name));
      self::assertSame($property->isList(), PropertyType::List === $property->type);
      self::assertSame($property->hasItems(), [] !== $property->children);
      if ($property->type->isValueList())
      {
        // A list of simple values: its value by item is the sub-property "value", of the type of the values
        self::assertCount(1, $property->children, $property->name);
        self::assertSame(JsonLdProperty::ITEM_VALUE, $property->children[0]->name);
        self::assertSame(PropertyType::TextList === $property->type ? PropertyType::Text : PropertyType::Image, $property->children[0]->type);
      }
    }
  }

  /**
   * Every property with a value (a fixed value, a variable for the lists, the automatic values given): a node with
   * every property, its nested nodes typed, no required property missing; with the first sub-type, the node has it.
   *
   * @param class-string<JsonLdTypeInterface> $class
   */
  #[DataProvider('types')]
  public function testEveryTypeGivesAValidNode(string $class): void
  {
    $kit = new JsonLdKit([], [new TestSiteVariableProvider(['https://x.com/austral'], 'Austral', ['site.logo' => 'https://www.site.test/logo.png'])]);
    [$recipeUrl, $homeUrl] = $this->pages($kit);
    $type = $kit->type($this->key($class));
    $kit->itemList->setItems([$kit->seo->doctrine->find(Recipe::class, $recipeUrl->getObjectId())]);
    $values = [];
    foreach ($type->getProperties() as $property)
    {
      $values[$property->name] = $this->value($property);
    }

    foreach ([null, $type->getSubTypes()[0] ?? null] as $subType)
    {
      $built = $kit->builder->build($type, new MappingRow($type->getKey(), $subType, $values), $kit->scope($recipeUrl));
      $node = $built->node;

      self::assertIsArray($node);
      self::assertSame([], $built->missing, 'No required property missing.');
      self::assertTrue($built->isComplete());
      $additionalTypes = array_values(array_diff($type->getAdditionalTypes(), [$subType ?? $type->getSchemaType()]));
      self::assertSame([] !== $additionalTypes ? [$subType ?? $type->getSchemaType(), ...$additionalTypes] : $subType ?? $type->getSchemaType(), $node['@type']);
      self::assertSame(($type->isSiteWide() ? 'https://www.site.test/' : 'https://www.site.test/pancakes').$type->getIdFragment(), $node['@id']);
      foreach ($type->getProperties() as $property)
      {
        $root = explode('.', $property->name)[0];
        self::assertArrayHasKey($root, $node, "{$property->name}: a value given.");
      }
      $this->assertValidNode($node, $type->getKey());
      self::assertJson(json_encode(['@context' => 'https://schema.org'] + $node, JsonLdCollector::JSON_FLAGS));
    }
  }

  /**
   * Only the default values (variables of the page and of the site): a node (or none) without key "a.b", the
   * missing required properties listed; the default values are variables that exist.
   *
   * @param class-string<JsonLdTypeInterface> $class
   */
  #[DataProvider('types')]
  public function testTheDefaultsOfEveryType(string $class): void
  {
    $kit = new JsonLdKit([], [new TestSiteVariableProvider(['https://x.com/austral'], 'Austral')]);
    [$recipeUrl] = $this->pages($kit);
    $type = $kit->type($this->key($class));
    $known = array_keys($kit->catalog->getVariables(Recipe::class));

    $built = $kit->builder->build($type, new MappingRow($type->getKey()), $kit->scope($recipeUrl));

    foreach ($type->getProperties() as $property)
    {
      if (null !== $property->default)
      {
        self::assertSame([], $kit->parser->unknownVariables($property->default, $known), "{$property->name}: {$property->default}");
        self::assertFalse(str_contains($property->default, '%object.'), 'No variable of an object by default.');
      }
    }
    if (null !== $built->node)
    {
      $this->assertValidNode($built->node, $type->getKey());
    }
    foreach ($built->missing as $missing)
    {
      self::assertTrue(null !== $type->getProperty($missing) || str_contains($missing, '.'), $missing);
    }
  }

  /**
   * WebSite and Organization of the homepage: the values of the site (seo-bundle and the providers), their "@id" on
   * the homepage, whatever the page.
   */
  public function testTheWebSiteAndTheOrganization(): void
  {
    $kit = new JsonLdKit([], [new TestSiteVariableProvider(['https://www.facebook.com/austral', 'javascript:alert(1)', 'https://x.com/austral'], 'Austral', ['site.logo' => 'https://www.site.test/logo.png'])]);
    [$recipeUrl, $homeUrl] = $this->pages($kit);

    self::assertSame([
      '@type' => 'WebSite',
      '@id' => 'https://www.site.test/#website',
      'name' => 'Austral',
      'url' => 'https://www.site.test/',
      'inLanguage' => 'en',
      'publisher' => ['@type' => 'Organization', 'name' => 'Austral'],
    ], $kit->builder->build($kit->type('website'), new MappingRow('website'), $kit->scope($homeUrl))->node);
    self::assertSame([
      '@type' => 'Organization',
      '@id' => 'https://www.site.test/#organization',
      'name' => 'Austral',
      'url' => 'https://www.site.test/',
      'logo' => 'https://www.site.test/logo.png',
      'sameAs' => ['https://www.facebook.com/austral', 'https://x.com/austral'],
    ], $kit->builder->build($kit->type('organization'), new MappingRow('organization'), $kit->scope($recipeUrl))->node, 'The node of the site on every page.');
    self::assertSame(
      ['@type' => 'Corporation', '@id' => 'https://www.site.test/#organization', 'name' => 'Austral', 'url' => 'https://www.site.test/', 'logo' => 'https://www.site.test/logo.png', 'sameAs' => ['https://www.facebook.com/austral', 'https://x.com/austral']],
      $kit->builder->build($kit->type('organization'), new MappingRow('organization', 'Corporation'), $kit->scope($homeUrl))->node,
    );
    self::assertSame('Organization', $kit->builder->build($kit->type('organization'), new MappingRow('organization', 'Bakery'), $kit->scope($homeUrl))->node['@type'] ?? null, 'A sub-type of another type is ignored.');
  }

  /**
   * Article of an object: the variables of the object, the fixed texts (HTML removed, white spaces reduced), the
   * dates in ISO 8601, the author and the publisher in nodes.
   */
  public function testAnArticle(): void
  {
    $kit = new JsonLdKit([], [new TestSiteVariableProvider([], 'Austral')]);
    [$recipeUrl] = $this->pages($kit, static function (Recipe $recipe): void {
      $recipe->setSummary("<p>Thin   pancakes,\n<strong>quickly</strong> made &amp; eaten</p>")->setPublishedAt(new \DateTimeImmutable('2026-12-01 10:00:00', new \DateTimeZone('UTC')));
    });

    $node = $kit->builder->build($kit->type('article'), new MappingRow('article', 'BlogPosting', [
      'headline' => PropertyValue::fromTemplate('%object.name% - %site.name%', $kit->parser),
      'description' => PropertyValue::fromTemplate('%object.summary%', $kit->parser),
      'datePublished' => PropertyValue::fromTemplate('%object.publishedAt%', $kit->parser),
      'author' => PropertyValue::fromTemplate('Chef %object.chef.name%', $kit->parser),
      'isAccessibleForFree' => PropertyValue::fromTemplate('%object.isFree%', $kit->parser),
      'speakable.cssSelector' => PropertyValue::fromTemplate('.summary', $kit->parser),
    ]), $kit->scope($recipeUrl))->node;

    self::assertSame([
      '@type' => 'BlogPosting',
      '@id' => 'https://www.site.test/pancakes#article',
      'headline' => 'Pancakes - Austral',
      'description' => 'Thin pancakes, quickly made & eaten',
      'datePublished' => '2026-12-01T10:00:00+00:00',
      'isAccessibleForFree' => true,
      'speakable' => ['@type' => 'SpeakableSpecification', 'cssSelector' => '.summary'],
      'author' => ['@type' => 'Person', 'name' => 'Chef'],
      'publisher' => ['@type' => 'Organization', 'name' => 'Austral'],
      'url' => 'https://www.site.test/pancakes',
      'inLanguage' => 'en',
    ], $node);
  }

  /**
   * BreadcrumbList: the published URLs of the prefixes of the path, from the homepage to the page; none on the
   * homepage, a URL not published skipped.
   */
  public function testABreadcrumbList(): void
  {
    $kit = new JsonLdKit();
    $home = $kit->seo->page('Home', null, '');
    $about = $kit->seo->page('About us', $home, 'about');
    $team = $kit->seo->page('The team', $about, 'team');
    $kit->seo->save();
    $teamUrl = $kit->seo->url($team);
    self::assertSame('about/team', $teamUrl?->getPath());

    $type = $kit->type('breadcrumb_list');
    self::assertSame([
      '@type' => 'BreadcrumbList',
      '@id' => 'https://www.site.test/about/team#breadcrumb',
      'itemListElement' => [
        ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => 'https://www.site.test/'],
        ['@type' => 'ListItem', 'position' => 2, 'name' => 'About us', 'item' => 'https://www.site.test/about'],
        ['@type' => 'ListItem', 'position' => 3, 'name' => 'The team', 'item' => 'https://www.site.test/about/team'],
      ],
    ], $kit->builder->build($type, new MappingRow('breadcrumb_list'), $kit->scope($teamUrl))->node);

    $homeBuilt = $kit->builder->build($type, new MappingRow('breadcrumb_list'), $kit->scope($kit->seo->url($home)));
    self::assertNull($homeBuilt->node, 'Nothing on the homepage.');
    self::assertSame(['itemListElement'], $homeBuilt->missing);
  }

  /**
   * FAQPage: a Question by element of the collection (in its order), its answer in a nested Answer, HTML removed.
   */
  public function testAFaqPage(): void
  {
    $kit = new JsonLdKit();
    [$recipeUrl] = $this->pages($kit, static function (Recipe $recipe): void {
      $recipe->addStep('How long?')->addStep('<b>Which</b> flour?');
    });

    $built = $kit->builder->build($kit->type('faq_page'), new MappingRow('faq_page', null, [
      'mainEntity' => new PropertyValue(ValueSource::Variable, 'object.steps', null, [
        'name' => PropertyValue::fromTemplate('%item.text%', $kit->parser),
        'acceptedAnswer.text' => PropertyValue::fromTemplate('See the recipe %object.name% (%item.position%).', $kit->parser),
      ]),
    ]), $kit->scope($recipeUrl));

    self::assertSame([
      '@type' => 'FAQPage',
      '@id' => 'https://www.site.test/pancakes#faq-page',
      'mainEntity' => [
        ['@type' => 'Question', 'name' => 'Mix', 'acceptedAnswer' => ['@type' => 'Answer', 'text' => 'See the recipe Pancakes (0).']],
        ['@type' => 'Question', 'name' => 'Cook', 'acceptedAnswer' => ['@type' => 'Answer', 'text' => 'See the recipe Pancakes (1).']],
        ['@type' => 'Question', 'name' => 'How long?', 'acceptedAnswer' => ['@type' => 'Answer', 'text' => 'See the recipe Pancakes (2).']],
        ['@type' => 'Question', 'name' => 'Which flour?', 'acceptedAnswer' => ['@type' => 'Answer', 'text' => 'See the recipe Pancakes (3).']],
      ],
    ], $built->node);
    self::assertSame([], $built->missing);

    $empty = $kit->builder->build($kit->type('faq_page'), new MappingRow('faq_page'), $kit->scope($recipeUrl));
    self::assertNull($empty->node, 'No list: no node.');
    self::assertSame(['mainEntity'], $empty->missing);
  }

  /**
   * Product with its offer: offers.* in a nested Offer, the shipping in nodes nested twice; an offer without value is
   * not written.
   */
  public function testAProductWithItsOffer(): void
  {
    $kit = new JsonLdKit([], [new TestSiteVariableProvider([], 'Austral')]);
    [$recipeUrl] = $this->pages($kit, static function (Recipe $recipe): void {
      $recipe->setRating(12.5);
    });
    $fixed = fn (string $text): PropertyValue => PropertyValue::fromTemplate($text, $kit->parser);

    $node = $kit->builder->build($kit->type('product'), new MappingRow('product', null, [
      'brand.name' => $fixed('Austral'),
      'offers.price' => $fixed('%object.rating%'),
      'offers.priceCurrency' => $fixed('EUR'),
      'offers.availability' => $fixed('https://schema.org/InStock'),
      'offers.seller' => $fixed('%site.name%'),
      'offers.shippingDetails.shippingRate.value' => $fixed('4.90'),
      'offers.shippingDetails.shippingDestination.addressCountry' => $fixed('FR'),
    ]), $kit->scope($recipeUrl))->node;

    self::assertSame([
      '@type' => 'Product',
      '@id' => 'https://www.site.test/pancakes#product',
      'name' => 'Pancakes',
      'url' => 'https://www.site.test/pancakes',
      'brand' => ['@type' => 'Brand', 'name' => 'Austral'],
      'offers' => [
        '@type' => 'Offer',
        'price' => 12.5,
        'priceCurrency' => 'EUR',
        'availability' => 'https://schema.org/InStock',
        'seller' => ['@type' => 'Organization', 'name' => 'Austral'],
        'shippingDetails' => [
          '@type' => 'OfferShippingDetails',
          'shippingRate' => ['@type' => 'MonetaryAmount', 'value' => 4.9],
          'shippingDestination' => ['@type' => 'DefinedRegion', 'addressCountry' => 'FR'],
        ],
      ],
    ], $node);

    $withoutOffer = $kit->builder->build($kit->type('product'), new MappingRow('product', null, ['offers.price' => $fixed('not a number')]), $kit->scope($recipeUrl))->node;
    self::assertIsArray($withoutOffer);
    self::assertArrayNotHasKey('offers', $withoutOffer, 'A nested node with its type only is not written.');
  }

  /**
   * Event: the place and its postal address nested twice; the required start date and place listed when missing.
   */
  public function testAnEventWithItsAddress(): void
  {
    $kit = new JsonLdKit();
    [$recipeUrl] = $this->pages($kit, static function (Recipe $recipe): void {
      $recipe->setPublishedAt(new \DateTimeImmutable('2027-01-15 18:30:00', new \DateTimeZone('UTC')));
    });
    $fixed = fn (string $text): PropertyValue => PropertyValue::fromTemplate($text, $kit->parser);

    $built = $kit->builder->build($kit->type('event'), new MappingRow('event', 'FoodEvent', [
      'startDate' => $fixed('%object.publishedAt%'),
      'endDate' => $fixed('2027-01-15T23:00:00+01:00'),
      'location.name' => $fixed('Town hall'),
      'location.address.streetAddress' => $fixed('1 place de la Mairie'),
      'location.address.postalCode' => $fixed('44470'),
      'location.address.addressLocality' => $fixed('Thouaré-sur-Loire'),
      'location.address.addressCountry' => $fixed('FR'),
      'offers.price' => $fixed('0'),
      'organizer' => $fixed('Austral'),
      'organizer.url' => $fixed('https://www.site.test/'),
    ]), $kit->scope($recipeUrl));

    self::assertSame([
      '@type' => 'FoodEvent',
      '@id' => 'https://www.site.test/pancakes#event',
      'name' => 'Pancakes',
      'startDate' => '2027-01-15T18:30:00+00:00',
      'endDate' => '2027-01-15T23:00:00+01:00',
      'location' => [
        '@type' => 'Place',
        'name' => 'Town hall',
        'address' => ['@type' => 'PostalAddress', 'streetAddress' => '1 place de la Mairie', 'postalCode' => '44470', 'addressLocality' => 'Thouaré-sur-Loire', 'addressCountry' => 'FR'],
      ],
      'offers' => ['@type' => 'Offer', 'price' => 0],
      'organizer' => ['@type' => 'Organization', 'name' => 'Austral', 'url' => 'https://www.site.test/'],
    ], $built->node);
    self::assertSame([], $built->missing);

    $missing = $kit->builder->build($kit->type('event'), new MappingRow('event'), $kit->scope($recipeUrl));
    self::assertSame(['startDate', 'location.name'], $missing->missing);
  }

  /**
   * The type of a nested node chosen by its property "a.@type" (Review: Product by default).
   */
  public function testTheTypeOfANestedNodeIsChosen(): void
  {
    $kit = new JsonLdKit();
    [$recipeUrl] = $this->pages($kit);
    $fixed = fn (string $text): PropertyValue => PropertyValue::fromTemplate($text, $kit->parser);
    $type = $kit->type('review');
    self::assertNotNull($type->getProperty('itemReviewed.@type'));
    self::assertSame('json_ld.properties.itemReviewed_type', $type->getProperty('itemReviewed.@type')->label());

    $values = ['itemReviewed.name' => $fixed('%object.name%'), 'author' => $fixed('Ann'), 'reviewRating.ratingValue' => $fixed('4')];
    $default = $kit->builder->build($type, new MappingRow('review', null, $values), $kit->scope($recipeUrl))->node;
    $chosen = $kit->builder->build($type, new MappingRow('review', null, ['itemReviewed.@type' => $fixed('Recipe')] + $values), $kit->scope($recipeUrl))->node;

    self::assertSame(['@type' => 'Product', 'name' => 'Pancakes'], $default['itemReviewed'] ?? null);
    self::assertSame(['@type' => 'Recipe', 'name' => 'Pancakes'], $chosen['itemReviewed'] ?? null);
  }

  /**
   * The type of a nested node ("a.@type") is a closed list of schema.org types: a value outside of the list, or a
   * variable, is not written (the type by default stays); every "a.@type" of the catalog has its list.
   */
  public function testTheTypeOfANestedNodeIsAClosedList(): void
  {
    $kit = new JsonLdKit();
    [$recipeUrl] = $this->pages($kit);
    $fixed = fn (string $text): PropertyValue => PropertyValue::fromTemplate($text, $kit->parser);
    $values = ['itemReviewed.name' => $fixed('%object.name%'), 'author' => $fixed('Ann'), 'reviewRating.ratingValue' => $fixed('4')];

    foreach (['Thing', '<script>', 'WebPage'] as $outside)
    {
      $node = $kit->builder->build($kit->type('review'), new MappingRow('review', null, ['itemReviewed.@type' => $fixed($outside)] + $values), $kit->scope($recipeUrl))->node;
      self::assertSame('Product', $node['itemReviewed']['@type'] ?? null, $outside);
    }
    $node = $kit->builder->build($kit->type('review'), new MappingRow('review', null, ['itemReviewed.@type' => new PropertyValue(ValueSource::Variable, 'object.name')] + $values), $kit->scope($recipeUrl))->node;
    self::assertSame('Product', $node['itemReviewed']['@type'] ?? null, 'Never a variable.');

    $nodeTypes = 0;
    foreach ($kit->registry->all() as $type)
    {
      foreach ($type->getProperties() as $property)
      {
        if (str_ends_with($property->name, '.@type'))
        {
          ++$nodeTypes;
          self::assertTrue($property->hasChoices(), "{$type->getKey()}: {$property->name}");
          self::assertTrue(null === $property->default || \in_array($property->default, $property->choices, true), "{$type->getKey()}: {$property->name}");
        }
      }
    }
    self::assertGreaterThanOrEqual(4, $nodeTypes, 'Review, AggregateRating, ProfilePage, Offer.');
    self::assertSame(['Person', 'Organization'], $kit->type('profile_page')->getProperty('mainEntity.@type')?->choices);
  }

  /**
   * The lists of simple values (Recipe.recipeIngredient, VacationRental.image): a text cut by line (HTML of an editor
   * removed, duplicates and empty lines left out), a collection (one value by object, the sub-property "value"), a
   * text variable cut by line; the URLs of the images one by line, the invalid ones left out.
   */
  public function testTheListsOfValues(): void
  {
    $kit = new JsonLdKit();
    [$recipeUrl] = $this->pages($kit, static function (Recipe $recipe): void {
      $recipe->setSummary('<p>Flour</p><p>Eggs</p><ul><li>Milk</li><li>Eggs</li></ul>');
    });
    $recipe = $kit->type('recipe');
    self::assertSame(PropertyType::TextList, $recipe->getProperty('recipeIngredient')?->type);
    self::assertFalse($recipe->getProperty('recipeIngredient')->isList());
    self::assertTrue($recipe->getProperty('recipeIngredient')->hasItems());
    self::assertTrue($recipe->getProperty('recipeIngredient')->isTranslated(), 'A list of texts is translated.');
    $values = ['name' => PropertyValue::fromTemplate('Pancakes', $kit->parser), 'image' => PropertyValue::fromTemplate('https://www.site.test/pancakes.jpg', $kit->parser)];
    $ingredients = fn (PropertyValue $value): mixed => $kit->builder->build($recipe, new MappingRow('recipe', null, ['recipeIngredient' => $value] + $values), $kit->scope($recipeUrl))->node['recipeIngredient'] ?? null;

    self::assertSame(['Flour', 'Eggs', 'Milk'], $ingredients(new PropertyValue(ValueSource::Text, null, "<b>Flour</b>\n\nEggs\r\nMilk\nEggs\n   ")), 'A text: one value by line.');
    self::assertSame(['Flour', 'Eggs', 'Milk'], $ingredients(new PropertyValue(ValueSource::Variable, 'object.summary')), 'A variable of text: cut by paragraph and item.');
    self::assertSame(['Mix', 'Cook'], $ingredients(new PropertyValue(ValueSource::Variable, 'object.steps', null, [JsonLdProperty::ITEM_VALUE => new PropertyValue(ValueSource::Variable, 'item.text')])), 'A collection: one value by object.');
    self::assertNull($ingredients(new PropertyValue(ValueSource::Text, null, "  \n ")), 'No value: not sent.');
    self::assertCount(ListSource::MAX_LIMIT, $ingredients(new PropertyValue(ValueSource::Text, null, implode("\n", array_map(static fn (int $i): string => "Ingredient {$i}", range(1, 150))))));

    $rental = $kit->type('vacation_rental');
    self::assertSame(PropertyType::ImageList, $rental->getProperty('image')?->type);
    self::assertTrue($rental->getProperty('image')->required);
    self::assertFalse($rental->getProperty('image')->isTranslated(), 'The URLs are kept in the mapping.');
    $node = $kit->builder->build($rental, new MappingRow('vacation_rental', null, [
      'image' => new PropertyValue(ValueSource::Text, null, "https://www.site.test/1.jpg\njavascript:alert(1)\nhttps://www.site.test/2.jpg\nhttps://www.site.test/1.jpg", fixed: true),
    ]), $kit->scope($recipeUrl))->node;
    self::assertSame(['https://www.site.test/1.jpg', 'https://www.site.test/2.jpg'], $node['image'] ?? null, 'A list of images, even with one image.');
    $node = $kit->builder->build($rental, new MappingRow('vacation_rental', null, [
      'image' => new PropertyValue(ValueSource::Text, null, 'https://www.site.test/1.jpg', fixed: true),
    ]), $kit->scope($recipeUrl))->node;
    self::assertSame(['https://www.site.test/1.jpg'], $node['image'] ?? null);
  }

  /**
   * Several images for Article (and NewsArticle, BlogPosting), Recipe and Product: "image" is a list of images (Google
   * recommends several ratios), sent as a list even with one image, by default the image of the page; required for a
   * Recipe only. The image of a step of a recipe stays one image.
   */
  public function testSeveralImagesForAnArticleARecipeAndAProduct(): void
  {
    $kit = new JsonLdKit();
    [$recipeUrl] = $this->pages($kit);
    foreach (['article' => false, 'recipe' => true, 'product' => false] as $key => $required)
    {
      $type = $kit->type($key);
      $image = $type->getProperty('image');
      self::assertNotNull($image, $key);
      self::assertSame(PropertyType::ImageList, $image->type, $key);
      self::assertSame($required, $image->required, $key);
      self::assertSame('%page.image%', $image->default, $key);
      self::assertFalse($image->isTranslated(), "{$key}: the URLs are kept in the mapping.");

      $build = fn (string $urls): mixed => $kit->builder->build($type, new MappingRow($key, null, [
        'name' => PropertyValue::fromTemplate('Pancakes', $kit->parser),
        'headline' => PropertyValue::fromTemplate('Pancakes', $kit->parser),
        'image' => new PropertyValue(ValueSource::Text, null, $urls, fixed: true),
      ]), $kit->scope($recipeUrl))->node['image'] ?? null;
      self::assertSame(['https://www.site.test/1x1.jpg', 'https://www.site.test/16x9.jpg'], $build("https://www.site.test/1x1.jpg\nhttps://www.site.test/16x9.jpg"), "{$key}: two images.");
      self::assertSame(['https://www.site.test/1x1.jpg'], $build('https://www.site.test/1x1.jpg'), "{$key}: a list, even with one image.");
      self::assertSame(['https://www.site.test/1x1.jpg'], $build("javascript:alert(1)\nhttps://www.site.test/1x1.jpg"), "{$key}: an invalid URL left out.");
    }
    foreach (['NewsArticle', 'BlogPosting'] as $subType)
    {
      $resolved = $kit->registry->resolve($subType);
      self::assertNotNull($resolved, $subType);
      self::assertSame('article', $resolved[0]->getKey(), "{$subType}: a sub-type of Article.");
      self::assertSame(PropertyType::ImageList, $resolved[0]->getProperty('image')?->type, $subType);
    }
    self::assertSame(PropertyType::Image, $kit->type('recipe')->getProperty('recipeInstructions')?->getChild('image')?->type, 'The image of a step: one image.');
  }

  /**
   * MathSolver is also a LearningResource: its "@type" is a list, with its learningResourceType by default; the
   * other types keep one "@type".
   */
  public function testATypeWithSeveralSchemaTypes(): void
  {
    $kit = new JsonLdKit([], [new TestSiteVariableProvider([], 'Austral')]);
    [$recipeUrl] = $this->pages($kit);
    $type = $kit->type('math_solver');
    self::assertSame(['LearningResource'], $type->getAdditionalTypes());

    $node = $kit->builder->build($type, new MappingRow('math_solver', null, [
      'usageInfo' => PropertyValue::fromTemplate('https://www.site.test/privacy', $kit->parser),
      'potentialAction.target' => PropertyValue::fromTemplate('https://www.site.test/solve?q={math_expression_string}', $kit->parser),
    ]), $kit->scope($recipeUrl))->node;

    self::assertSame(['MathSolver', 'LearningResource'], $node['@type'] ?? null);
    self::assertSame('Math solver', $node['learningResourceType'] ?? null);
    self::assertSame('SolveMathAction', $node['potentialAction']['@type'] ?? null);
    self::assertSame('https://www.site.test/solve?q={math_expression_string}', $node['potentialAction']['target'] ?? null);
    foreach ($kit->registry->all() as $other)
    {
      if ('math_solver' !== $other->getKey())
      {
        self::assertSame([], $other->getAdditionalTypes(), $other->getKey());
      }
    }
  }

  /**
   * A property of a type that is not text takes a fixed value only when it is valid: no "javascript:" URL, no date
   * nor number that cannot be read; a text template on a URL is not rendered.
   */
  public function testTheFixedValuesAreChecked(): void
  {
    $kit = new JsonLdKit();
    [$recipeUrl] = $this->pages($kit);
    $fixed = fn (string $text): PropertyValue => PropertyValue::fromTemplate($text, $kit->parser);

    $node = $kit->builder->build($kit->type('article'), new MappingRow('article', null, [
      'headline' => $fixed('Title'),
      'image' => $fixed('javascript:alert(1)'),
      'url' => $fixed('%object.name%/x'),
      'datePublished' => $fixed('tomorrow-ish'),
      'isAccessibleForFree' => $fixed('maybe'),
      'description' => new PropertyValue(ValueSource::Empty),
      'inLanguage' => new PropertyValue(ValueSource::Text, null, '   '),
    ]), $kit->scope($recipeUrl))->node;

    self::assertSame(['@type' => 'Article', '@id' => 'https://www.site.test/pancakes#article', 'headline' => 'Title'], $node);
  }

  /**
   * A node: no key with a dot, every nested object (not a list of values) with a "@type".
   *
   * @param array<mixed> $node
   */
  private function assertValidNode(array $node, string $path): void
  {
    foreach ($node as $key => $value)
    {
      self::assertIsString($key, $path);
      self::assertFalse(str_contains($key, '.'), "{$path}: the key \"{$key}\".");
      if (!\is_array($value))
      {
        continue;
      }
      if (array_is_list($value))
      {
        foreach ($value as $index => $item)
        {
          if (\is_array($item))
          {
            self::assertArrayHasKey('@type', $item, "{$path}.{$key}[{$index}]");
            $this->assertValidNode($item, "{$path}.{$key}[{$index}]");
          }
        }
        continue;
      }
      self::assertArrayHasKey('@type', $value, "{$path}.{$key}");
      self::assertIsString($value['@type']);
      self::assertGreaterThan(1, \count($value), "{$path}.{$key}: not only its type.");
      $this->assertValidNode($value, "{$path}.{$key}");
    }
  }

  /**
   * A value for a property: a fixed value of its type, the steps of the recipe for a list (each sub-property with a
   * value), the default value for an automatic property.
   */
  private function value(JsonLdProperty $property): PropertyValue
  {
    if ($property->automatic)
    {
      return new PropertyValue(ValueSource::Automatic);
    }
    if ($property->isList())
    {
      $children = [];
      foreach ($property->children as $child)
      {
        $children[$child->name] = $this->value($child);
      }

      return new PropertyValue(ValueSource::Variable, 'object.steps', null, $children);
    }
    if ($property->hasChoices())
    {
      return new PropertyValue(ValueSource::Text, null, $property->choices[\count($property->choices) - 1]);
    }

    return new PropertyValue(ValueSource::Text, null, match ($property->type)
    {
      PropertyType::Text => '<b>Text</b> of %item.text%%object.name%',
      PropertyType::Url => 'https://www.site.test/link',
      PropertyType::Image => 'https://www.site.test/image.jpg',
      PropertyType::Date => '2026-12-23',
      PropertyType::Number => '42',
      PropertyType::Boolean => 'true',
      PropertyType::Person => 'Ann Smith',
      PropertyType::Organization => 'Austral',
      PropertyType::UrlList => 'https://x.com/austral',
      PropertyType::TextList => "<b>First</b> line\nSecond line",
      PropertyType::ImageList => "https://www.site.test/image-1.jpg\nhttps://www.site.test/image-2.jpg",
      PropertyType::List => '',
    });
  }

  /**
   * A recipe with two steps under the homepage, saved: their URLs.
   *
   * @param (\Closure(Recipe): void)|null $change
   *
   * @return array{UrlParameter, UrlParameter}
   */
  private function pages(JsonLdKit $kit, ?\Closure $change = null): array
  {
    $home = $kit->seo->page('Home', null, '');
    $recipe = new Recipe('Pancakes');
    $recipe->addStep('Mix')->addStep('Cook');
    if (null !== $change)
    {
      $change($recipe);
    }
    $kit->seo->doctrine->persist($recipe);
    $kit->seo->save();
    $recipeUrl = $kit->seo->url($recipe);
    $homeUrl = $kit->seo->url($home);
    self::assertInstanceOf(UrlParameter::class, $recipeUrl);
    self::assertInstanceOf(UrlParameter::class, $homeUrl);
    self::assertInstanceOf(Page::class, $kit->seo->doctrine->find(Page::class, $home->getId()));

    return [$recipeUrl, $homeUrl];
  }

  /**
   * The key of a type by its class.
   *
   * @param class-string<JsonLdTypeInterface> $class
   */
  private function key(string $class): string
  {
    foreach (new JsonLdKit()->registry->all() as $key => $type)
    {
      if ($type::class === $class)
      {
        return $key;
      }
    }
    self::fail("{$class} is not in the catalog.");
  }

  /**
   * The flat translations of the bundle in a language (domain austral).
   *
   * @return array<string, string>
   */
  private function translations(string $language): array
  {
    static $translations = [];
    if (!isset($translations[$language]))
    {
      $flat = [];
      $walk = static function (array $values, string $prefix) use (&$walk, &$flat): void {
        foreach ($values as $key => $value)
        {
          \is_array($value) ? $walk($value, "{$prefix}{$key}.") : $flat["{$prefix}{$key}"] = (string) $value;
        }
      };
      $walk((array) Yaml::parseFile(\dirname(__DIR__, 3)."/translations/austral.{$language}.yaml"), '');
      $translations[$language] = $flat;
    }

    return $translations[$language];
  }
}

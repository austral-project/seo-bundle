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

use Austral\Contracts\Enum\PublicationStatus;
use Austral\SeoBundle\Enum\UrlAccess;
use Austral\SeoBundle\JsonLd\Mapping\ItemListLoader;
use Austral\SeoBundle\JsonLd\Mapping\ItemListResolverInterface;
use Austral\SeoBundle\JsonLd\Mapping\JsonLdItemList;
use Austral\SeoBundle\JsonLd\Mapping\ListSource;
use Austral\SeoBundle\JsonLd\Mapping\OrderDirection;
use Austral\SeoBundle\JsonLd\Type\ItemListType;
use Austral\SeoBundle\Tests\Fixtures\ElasticSearch\RecordingLogger;
use Austral\SeoBundle\Tests\Fixtures\Entity\Page;
use Austral\SeoBundle\Tests\Fixtures\Entity\UrlParameter;
use Austral\SeoBundle\Tests\Fixtures\JsonLd\Entity\Chef;
use Austral\SeoBundle\Tests\Fixtures\JsonLd\Entity\Recipe;
use Austral\SeoBundle\Tests\Fixtures\JsonLd\Entity\RecipeStep;
use Austral\SeoBundle\Tests\Fixtures\JsonLdKit;
use Austral\SeoBundle\Tests\Fixtures\TestItemListResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A page filled with objects (CollectionPage + ItemList): the list given by the controller of the page (service
 * austral.seo.json_ld_item_list), else the resolvers of the lists (ItemListResolverInterface, by priority), else the
 * source set in the admin on the line of the page (class, filter by a relation, order, maximum); the published and
 * not protected URLs of the context only, for every source.
 */
#[CoversClass(JsonLdItemList::class)]
#[CoversClass(ItemListLoader::class)]
#[CoversClass(ListSource::class)]
#[CoversClass(ItemListType::class)]
#[CoversClass(ItemListResolverInterface::class)]
final class JsonLdItemListTest extends TestCase
{
  /**
   * The list given by the page wins over the source of the admin; it is forgotten by kernel.reset.
   */
  public function testTheListGivenByThePage(): void
  {
    $kit = new JsonLdKit();
    [$listing, $recipes] = $this->pages($kit);
    $kit->mapping('item_list', null, [], [], $listing);
    $kit->mapping('item_list', Page::class)->setListSource(new ListSource(Recipe::class, 'name', OrderDirection::Asc, 10)->toArray());
    $kit->seo->doctrine->flush();

    $kit->resetRequest();
    $kit->itemList->setItems([$recipes['Waffles'], 'not an object', $recipes['Crepes']]);
    $kit->metadata->setUrlParameter($listing);
    $json = $kit->metadata->getJsonLd();
    self::assertIsString($json);
    self::assertSame([
      '@type' => 'ItemList',
      '@id' => 'https://www.site.test/recipes#item-list',
      'name' => 'Recipes',
      'itemListElement' => [
        ['@type' => 'ListItem', 'position' => 1, 'url' => 'https://www.site.test/waffles'],
        ['@type' => 'ListItem', 'position' => 2, 'url' => 'https://www.site.test/crepes'],
      ],
    ], json_decode($json, true, 512, \JSON_THROW_ON_ERROR)['@graph'][0] ?? null);
    self::assertCount(2, $kit->itemList->getItems() ?? []);

    $kit->itemList->reset();
    self::assertNull($kit->itemList->getItems());
    self::assertSame([], $kit->itemList->setItems([])->getItems(), 'An empty list given by the page: no element.');
  }

  /**
   * The list given by the page is checked with the index of the URLs: an object without URL, a draft, a protected page
   * are left out; 100 elements at most.
   */
  public function testTheListGivenByThePageIsFiltered(): void
  {
    $kit = new JsonLdKit();
    [$listing, $recipes] = $this->pages($kit);
    $hidden = $kit->seo->url($recipes['Brioche']);
    self::assertNotNull($hidden);
    $hidden->setStatus(PublicationStatus::Draft);
    $kit->seo->save();
    $kit->seo->protect($recipes['Doughnuts']);
    $kit->mapping('item_list', null, [], [], $listing);

    $kit->resetRequest();
    $kit->seo->index->reset();
    $kit->itemList->setItems([$recipes['Brioche'], $recipes['Doughnuts'], new Chef('No URL'), $recipes['Pancakes']]);
    $kit->metadata->setUrlParameter($listing);
    $json = $kit->metadata->getJsonLd();
    self::assertIsString($json);
    self::assertSame(
      [['@type' => 'ListItem', 'position' => 1, 'url' => 'https://www.site.test/pancakes']],
      json_decode($json, true, 512, \JSON_THROW_ON_ERROR)['@graph'][0]['itemListElement'] ?? null,
    );

    $many = [];
    for ($index = 0; $index < 120; ++$index)
    {
      $many[] = $recipe = new Recipe("Recipe {$index}");
      $kit->seo->doctrine->persist($recipe);
    }
    $kit->seo->save();
    $kit->resetRequest();
    $kit->seo->index->reset();
    $kit->itemList->setItems($many);
    $kit->metadata->setUrlParameter($listing);
    $json = $kit->metadata->getJsonLd();
    self::assertIsString($json);
    self::assertCount(ListSource::MAX_LIMIT, json_decode($json, true, 512, \JSON_THROW_ON_ERROR)['@graph'][0]['itemListElement'] ?? []);
  }

  /**
   * Without list given by the page: the source of the line (class, order, maximum), the published and not protected
   * URLs of the context only.
   */
  public function testTheSourceOfTheAdmin(): void
  {
    $kit = new JsonLdKit();
    [$listing, $recipes] = $this->pages($kit);
    $hidden = $kit->seo->url($recipes['Brioche']);
    self::assertNotNull($hidden);
    $hidden->setStatus(PublicationStatus::Unpublished);
    $kit->seo->save();
    self::assertSame(UrlAccess::Protected, $kit->seo->protect($recipes['Doughnuts'])->getAccess());
    $kit->seo->index->reset();
    $mapping = $kit->mapping('item_list', null, [], [], $listing);
    $mapping->setListSource(new ListSource(Recipe::class, 'name', OrderDirection::Asc, 3)->toArray());
    $kit->seo->doctrine->flush();

    self::assertSame(['https://www.site.test/crepes', 'https://www.site.test/pancakes', 'https://www.site.test/waffles'], $this->urls($kit, $listing));

    $mapping = $kit->mappings->getRepository()?->find($mapping->getId());
    self::assertNotNull($mapping);
    $mapping->setListSource(new ListSource(Recipe::class, 'name', OrderDirection::Desc, 2)->toArray());
    $kit->seo->doctrine->flush();
    self::assertSame(['https://www.site.test/waffles', 'https://www.site.test/pancakes'], $this->urls($kit, $listing));
  }

  /**
   * The order is a field of text, date or number of the class only (never a secret, a relation nor a field that does
   * not exist): otherwise the order of the URLs.
   */
  public function testTheOrderIsAFieldOfTheClassOnly(): void
  {
    $kit = new JsonLdKit();
    [$listing] = $this->pages($kit);
    $mapping = $kit->mapping('item_list', null, [], [], $listing);
    $byUrl = null;
    foreach (['apiToken', 'chef', 'unknown', 'name) OR 1=1 --'] as $field)
    {
      $managed = $kit->mappings->getRepository()?->find($mapping->getId());
      self::assertNotNull($managed);
      $managed->setListSource(['class' => Recipe::class, 'orderField' => $field, 'orderDirection' => 'ASC', 'limit' => 100]);
      $kit->seo->doctrine->flush();
      $urls = $this->urls($kit, $listing);
      $byUrl ??= $urls;
      self::assertSame($byUrl, $urls, $field);
      self::assertCount(5, $urls);
    }
  }

  /**
   * The source read from the database: a class that does not exist is no source, the order field must be a name, the
   * direction ASC or DESC, the maximum between 1 and 100.
   */
  public function testTheSourceIsChecked(): void
  {
    self::assertNull(ListSource::fromArray(null));
    self::assertNull(ListSource::fromArray(['class' => 'App\\Unknown']));
    self::assertEquals(new ListSource(Recipe::class), ListSource::fromArray(['class' => Recipe::class]));
    self::assertEquals(new ListSource(Recipe::class, null, OrderDirection::Desc, 100), ListSource::fromArray(['class' => Recipe::class, 'orderField' => 'name; DROP', 'orderDirection' => 'up', 'limit' => 5000]));
    self::assertEquals(new ListSource(Recipe::class, 'publishedAt', OrderDirection::Asc, 1), ListSource::fromArray(['class' => Recipe::class, 'orderField' => 'publishedAt', 'orderDirection' => 'ASC', 'limit' => -3]));
    self::assertSame(10, ListSource::fromArray(['class' => Recipe::class, 'limit' => '50'])?->limit, 'A limit that is not an integer: the default.');
    self::assertSame(['class' => Recipe::class, 'orderField' => 'name', 'orderDirection' => 'ASC', 'limit' => 3, 'filterField' => null, 'filterValues' => []], new ListSource(Recipe::class, 'name', OrderDirection::Asc, 3)->toArray());
    // The filter: a name of relation, its values as strings (without the empty ones nor the duplicates), 100 at most
    $source = ListSource::fromArray(['class' => Recipe::class, 'filterField' => 'chef', 'filterValues' => ['a', 'a', '', 7, ['x'], null, 'b']]);
    self::assertSame('chef', $source->filterField);
    self::assertSame(['a', '7', 'b'], $source->filterValues);
    self::assertTrue($source->hasFilter());
    self::assertNull(ListSource::fromArray(['class' => Recipe::class, 'filterField' => 'chef) OR 1=1', 'filterValues' => ['a']])?->filterField);
    self::assertFalse(ListSource::fromArray(['class' => Recipe::class, 'filterField' => 'chef', 'filterValues' => []])?->hasFilter(), 'A relation without value: no filter.');
    self::assertFalse(ListSource::fromArray(['class' => Recipe::class, 'filterValues' => ['a']])?->hasFilter(), 'Values without relation: no filter.');
    self::assertCount(ListSource::MAX_FILTER_VALUES, ListSource::fromArray(['class' => Recipe::class, 'filterField' => 'chef', 'filterValues' => array_map(strval(...), range(1, 150))])->filterValues ?? []);
    $source = new ListSource(Recipe::class, null, OrderDirection::Desc, 5, 'chef', ['a', 'b']);
    self::assertEquals($source, ListSource::fromArray($source->toArray()), 'Saved and read again.');
  }

  /**
   * A source of a class without URL, an empty list given by the page: no element, the ItemList is not sent (its
   * required automatic list is empty); the required list is still reported missing (the preview of the admin shows
   * it). The other nodes of the page are kept.
   */
  public function testNoElement(): void
  {
    $kit = new JsonLdKit();
    [$listing] = $this->pages($kit);
    $kit->mapping('item_list', null, [], [], $listing)->setListSource(['class' => \stdClass::class]);
    $kit->mapping('web_page', null, [], [], $listing);
    $kit->seo->doctrine->flush();

    $nodes = $kit->nodes($listing);
    self::assertArrayNotHasKey('ItemList', $nodes, 'An empty ItemList is not sent.');
    self::assertArrayHasKey('WebPage', $nodes);
    $rows = $kit->mappingResolver->resolve($kit->page($listing));
    $built = $kit->builder->build($kit->type('item_list'), $rows['item_list'], $kit->scope($listing));
    self::assertNull($built->node);
    self::assertSame(['itemListElement'], $built->missing);

    $kit->resetRequest();
    $kit->itemList->setItems([]);
    $kit->metadata->setUrlParameter($listing);
    self::assertStringNotContainsString('ItemList', (string) $kit->metadata->getJsonLd(), 'An empty list given by the page: not sent.');
  }

  /**
   * The order of the sources: the list given by the controller, then the first resolver that handles the page (by
   * priority: a resolver returning null passes, a resolver that fails is logged and skipped), then the source of the
   * admin. A resolver gets the page and the limit of the source (ListSource::MAX_LIMIT without source); a resolver
   * returning an empty list stops there (no source of the admin).
   */
  public function testTheResolversOfTheLists(): void
  {
    $logger = new RecordingLogger();
    $failing = new TestItemListResolver();
    $failing->fails = true;
    $notHandled = new TestItemListResolver();
    $resolver = new TestItemListResolver();
    $kit = new JsonLdKit([], [], null, null, $logger, [$failing, $notHandled, $resolver]);
    [$listing, $recipes] = $this->pages($kit);
    $mapping = $kit->mapping('item_list', null, [], [], $listing);
    $mapping->setListSource(new ListSource(Recipe::class, 'name', OrderDirection::Asc, 3)->toArray());
    $kit->seo->doctrine->flush();

    // No resolver handles the page: the source of the admin
    self::assertSame(['https://www.site.test/brioche', 'https://www.site.test/crepes', 'https://www.site.test/doughnuts'], $this->urls($kit, $listing));
    self::assertSame([['url' => 'https://www.site.test/recipes', 'limit' => 3]], $resolver->calls, 'The page and the limit of the source.');
    self::assertCount(1, $failing->calls);
    self::assertSame(['error: The resolver {resolver} of the lists of the pages failed on the page {url}: {message}'], $logger->messages);

    // A resolver handles the page: its objects (in its order), not the source of the admin
    $resolver->items = new \ArrayIterator([$recipes['Waffles'], 'not an object', $recipes['Pancakes']]);
    self::assertSame(['https://www.site.test/waffles', 'https://www.site.test/pancakes'], $this->urls($kit, $listing));
    $notHandled->items = [$recipes['Crepes']];
    self::assertSame(['https://www.site.test/crepes'], $this->urls($kit, $listing), 'The first resolver that handles the page wins.');
    $notHandled->items = null;

    // The list of the controller wins over the resolvers
    $kit->resetRequest();
    $calls = \count($resolver->calls);
    $kit->itemList->setItems([$recipes['Brioche']]);
    $kit->metadata->setUrlParameter($listing);
    $json = $kit->metadata->getJsonLd();
    self::assertIsString($json);
    self::assertSame(['https://www.site.test/brioche'], array_column(json_decode($json, true, 512, \JSON_THROW_ON_ERROR)['@graph'][0]['itemListElement'] ?? [], 'url'));
    self::assertCount($calls, $resolver->calls, 'The resolvers are not called.');

    // An empty list of a resolver: no element, the ItemList is not sent, the source of the admin is not used
    $resolver->items = [];
    $kit->seo->index->reset();
    self::assertArrayNotHasKey('ItemList', $kit->nodes($listing));

    // Without source: the most elements of a list (ListSource::MAX_LIMIT)
    $managed = $kit->mappings->getRepository()?->find($mapping->getId());
    self::assertNotNull($managed);
    $managed->setListSource(null);
    $kit->seo->doctrine->flush();
    $resolver->calls = [];
    $resolver->items = [$recipes['Pancakes']];
    self::assertSame(['https://www.site.test/pancakes'], $this->urls($kit, $listing));
    /** @var list<array{url: string|null, limit: int}> $calls the calls of the resolver during urls() */
    $calls = $resolver->calls;
    self::assertSame(ListSource::MAX_LIMIT, $calls[0]['limit'] ?? null);
  }

  /**
   * The objects of a resolver and of the controller pass the same filter as the other sources: a draft, a protected
   * page and an object without URL are left out, then at most the limit of the source (the limit counts the elements
   * sent, as for the source of the admin).
   */
  public function testTheObjectsOfAResolverAreFiltered(): void
  {
    $resolver = new TestItemListResolver();
    $kit = new JsonLdKit([], [], null, null, null, [$resolver]);
    [$listing, $recipes] = $this->pages($kit);
    $hidden = $kit->seo->url($recipes['Brioche']);
    self::assertNotNull($hidden);
    $hidden->setStatus(PublicationStatus::Draft);
    $kit->seo->save();
    $kit->seo->protect($recipes['Doughnuts']);
    $kit->mapping('item_list', null, [], [], $listing)->setListSource(new ListSource(Recipe::class, null, OrderDirection::Asc, 2)->toArray());
    $kit->seo->doctrine->flush();

    $resolver->items = [$recipes['Brioche'], $recipes['Doughnuts'], new Chef('No URL'), $recipes['Pancakes'], $recipes['Waffles'], $recipes['Crepes']];
    $kit->seo->index->reset();
    self::assertSame(
      ['https://www.site.test/pancakes', 'https://www.site.test/waffles'],
      array_column($kit->nodes($listing)['ItemList']['itemListElement'] ?? [], 'url'),
      'Resolver: the draft, the protected page and the object without URL left out, then the limit of the source (2).',
    );

    // The same rule for the list given by the controller
    $kit->resetRequest();
    $kit->seo->index->reset();
    $kit->itemList->setItems([$recipes['Brioche'], $recipes['Doughnuts'], $recipes['Pancakes'], $recipes['Waffles'], $recipes['Crepes']]);
    $kit->metadata->setUrlParameter($listing);
    $graph = json_decode((string) $kit->metadata->getJsonLd(), true);
    self::assertSame(
      ['https://www.site.test/pancakes', 'https://www.site.test/waffles'],
      array_column(\is_array($graph) ? $graph['@graph'][0]['itemListElement'] ?? [] : [], 'url'),
      'Controller: the draft and the protected page left out, then the limit of the source (2).',
    );
    self::assertSame(2, $resolver->calls[0]['limit'] ?? null);
  }

  /**
   * The list of a resolver is read until the limit is reached, ITEMS_READ_MAX values at most: ITEMS_READ_MAX objects
   * without URL before a published recipe give an empty list (not sent), one less gives the recipe; a list that
   * reaches the limit is not read further.
   */
  public function testTheObjectsOfAResolverAreReadUpToABound(): void
  {
    $resolver = new TestItemListResolver();
    $kit = new JsonLdKit([], [], null, null, null, [$resolver]);
    [$listing, $recipes] = $this->pages($kit);
    $kit->mapping('item_list', null, [], [], $listing)->setListSource(new ListSource(Recipe::class, null, OrderDirection::Asc, 2)->toArray());
    $kit->seo->doctrine->flush();
    $read = 0;
    $values = static function (int $without, object ...$objects) use (&$read): \Generator {
      for ($index = 0; $index < $without; ++$index)
      {
        ++$read;
        yield new Chef("No URL {$index}");
      }
      foreach ($objects as $object)
      {
        ++$read;
        yield $object;
      }
    };
    $urls = static fn (): array => array_column($kit->nodes($listing)['ItemList']['itemListElement'] ?? [], 'url');

    $resolver->items = $values(ItemListLoader::ITEMS_READ_MAX, $recipes['Pancakes']);
    self::assertArrayNotHasKey('ItemList', $kit->nodes($listing), 'The bound reached before the recipe: an empty ItemList, not sent.');

    $resolver->items = $values(ItemListLoader::ITEMS_READ_MAX - 1, $recipes['Pancakes']);
    self::assertSame(['https://www.site.test/pancakes'], $urls());

    $read = 0;
    $resolver->items = $values(0, $recipes['Pancakes'], $recipes['Waffles'], $recipes['Crepes'], $recipes['Brioche']);
    self::assertSame(['https://www.site.test/pancakes', 'https://www.site.test/waffles'], $urls());
    self::assertLessThanOrEqual(3, $read, 'Not read after the limit.');
  }

  /**
   * The filter by a relation of the class: a closed list (the associations of the class, never a relation to a user
   * account), one or several values, with or without order, only the published objects; a relation out of the list
   * gives no object (never every object); the values are parameters of the query.
   */
  public function testTheFilterByARelation(): void
  {
    $kit = new JsonLdKit();
    self::assertSame(['chef' => Chef::class, 'variantOf' => Recipe::class, 'related' => Recipe::class, 'steps' => RecipeStep::class], $kit->itemListLoader->filterFields(Recipe::class), 'Never owner nor members (user accounts).');
    self::assertSame([], $kit->itemListLoader->filterFields('App\\Unknown'));
    self::assertSame([], $kit->itemListLoader->filterFields(\stdClass::class));

    [$listing, $recipes] = $this->pages($kit);
    $recipes = array_map(static fn (Recipe $recipe): Recipe => $kit->seo->doctrine->find(Recipe::class, $recipe->getId()) ?? $recipe, $recipes);
    $ann = new Chef('Ann');
    $bob = new Chef('Bob');
    $kit->seo->doctrine->persist($ann);
    $kit->seo->doctrine->persist($bob);
    $recipes['Pancakes']->setChef($ann);
    $recipes['Waffles']->setChef($ann);
    $recipes['Brioche']->setChef($ann);
    $recipes['Crepes']->setChef($bob);
    $recipes['Crepes']->addRelated($recipes['Pancakes'])->addRelated($recipes['Waffles']);
    $kit->seo->save();
    $hidden = $kit->seo->url($recipes['Brioche']);
    self::assertNotNull($hidden);
    $hidden->setStatus(PublicationStatus::Unpublished);
    $kit->seo->save();
    $mapping = $kit->mapping('item_list', null, [], [], $listing);
    $set = function (ListSource $source) use ($kit, $mapping): void {
      $managed = $kit->mappings->getRepository()?->find($mapping->getId());
      self::assertNotNull($managed);
      $managed->setListSource($source->toArray());
      $kit->seo->doctrine->flush();
    };

    $set(new ListSource(Recipe::class, 'name', OrderDirection::Asc, 10, 'chef', [$ann->getId()]));
    self::assertSame(['https://www.site.test/pancakes', 'https://www.site.test/waffles'], $this->urls($kit, $listing), 'The published recipes of Ann.');
    $set(new ListSource(Recipe::class, 'name', OrderDirection::Desc, 2, 'chef', [$ann->getId(), $bob->getId()]));
    self::assertSame(['https://www.site.test/waffles', 'https://www.site.test/pancakes'], $this->urls($kit, $listing), 'Several values, the order and the limit.');
    $set(new ListSource(Recipe::class, null, OrderDirection::Asc, 10, 'chef', [$bob->getId()]));
    self::assertSame(['https://www.site.test/crepes'], $this->urls($kit, $listing), 'Without order: the order of the URLs.');
    $set(new ListSource(Recipe::class, 'name', OrderDirection::Asc, 10, 'related', [$recipes['Pancakes']->getId(), $recipes['Waffles']->getId()]));
    self::assertSame(['https://www.site.test/crepes'], $this->urls($kit, $listing), 'A relation to several objects: the object once.');

    foreach (['owner', 'members', 'name', 'unknown'] as $field)
    {
      $set(new ListSource(Recipe::class, 'name', OrderDirection::Asc, 10, $field, ['1']));
      $nodes = $this->nodesOf($kit, $listing);
      self::assertArrayNotHasKey('ItemList', $nodes, "{$field}: no object rather than every object.");
    }

    $kit->seo->queries->clear();
    $set(new ListSource(Recipe::class, 'name', OrderDirection::Asc, 10, 'chef', ["x' OR '1'='1"]));
    self::assertArrayNotHasKey('ItemList', $this->nodesOf($kit, $listing), 'A value that is no object: no element.');
    foreach ($kit->seo->queries->selects() as $sql)
    {
      self::assertStringNotContainsString("OR '1'='1", $sql, 'The values are parameters of the query.');
    }
  }

  /**
   * The nodes of the graph of a page (a new request).
   *
   * @return array<string, array<string, mixed>>
   */
  private function nodesOf(JsonLdKit $kit, UrlParameter $listing): array
  {
    $kit->seo->index->reset();

    return $kit->nodes($listing);
  }

  /**
   * The URLs of the ItemList of a page (a new request).
   *
   * @return list<string>
   */
  private function urls(JsonLdKit $kit, UrlParameter $listing): array
  {
    $kit->seo->index->reset();
    $nodes = $kit->nodes($listing);
    self::assertArrayHasKey('ItemList', $nodes);

    return array_column($nodes['ItemList']['itemListElement'] ?? [], 'url');
  }

  /**
   * The page "Recipes" and five recipes, saved.
   *
   * @return array{UrlParameter, array<string, Recipe>}
   */
  private function pages(JsonLdKit $kit): array
  {
    $listing = $kit->seo->page('Recipes');
    $recipes = [];
    foreach (['Pancakes', 'Waffles', 'Brioche', 'Crepes', 'Doughnuts'] as $name)
    {
      $recipes[$name] = new Recipe($name);
      $kit->seo->doctrine->persist($recipes[$name]);
    }
    $kit->seo->save();
    $url = $kit->seo->url($listing);
    self::assertInstanceOf(UrlParameter::class, $url);

    return [$url, $recipes];
  }
}

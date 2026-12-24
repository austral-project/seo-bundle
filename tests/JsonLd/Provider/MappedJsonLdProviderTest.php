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

namespace Austral\SeoBundle\Tests\JsonLd\Provider;

use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\JsonLd\Catalog\AbstractJsonLdType;
use Austral\SeoBundle\JsonLd\Catalog\JsonLdProperty;
use Austral\SeoBundle\JsonLd\Catalog\JsonLdTypeGroup;
use Austral\SeoBundle\JsonLd\Catalog\JsonLdTypeRegistry;
use Austral\SeoBundle\JsonLd\Catalog\PropertyType;
use Austral\SeoBundle\JsonLd\JsonLdContext;
use Austral\SeoBundle\JsonLd\Mapping\BuildContext;
use Austral\SeoBundle\JsonLd\Mapping\MappingResolver;
use Austral\SeoBundle\JsonLd\Provider\MappedJsonLdProvider;
use Austral\SeoBundle\JsonLd\Type\WebSiteType;
use Austral\SeoBundle\Tests\Fixtures\ElasticSearch\RecordingLogger;
use Austral\SeoBundle\Tests\Fixtures\Entity\Page;
use Austral\SeoBundle\Tests\Fixtures\Entity\UrlParameter;
use Austral\SeoBundle\Tests\Fixtures\JsonLd\Entity\Recipe;
use Austral\SeoBundle\Tests\Fixtures\JsonLdKit;
use Austral\SeoBundle\Tests\Fixtures\TestSiteVariableProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The JSON-LD set without code on a page (SeoMetadata::getJsonLd()): a node by mapping of the page, the nodes of the
 * site (Organization, WebSite) once in the graph, a mapping that fails ignored (logged), the texts typed in the admin
 * encoded for a <script> (never "</script>"), one query by page. A protected page is never asked to the provider
 * (JsonLdCollector, see JsonLdCollectorTest).
 */
#[CoversClass(MappedJsonLdProvider::class)]
final class MappedJsonLdProviderTest extends TestCase
{
  /**
   * The homepage with its Organization and its WebSite, the page of a recipe with its Recipe (#[JsonLd]) and its
   * breadcrumb: the graph of each page.
   */
  public function testTheJsonLdOfThePages(): void
  {
    $kit = new JsonLdKit([], [new TestSiteVariableProvider(['https://x.com/austral'], 'Austral', ['site.logo' => 'https://www.site.test/logo.png'])]);
    $home = $kit->seo->page('Home', null, '');
    $recipe = new Recipe('Pancakes');
    $recipe->setSummary('<p>Thin and <em>light</em>.</p>')->addStep('Mix')->addStep('Cook');
    $kit->seo->doctrine->persist($recipe);
    $kit->seo->save();
    $homeUrl = $kit->seo->url($home);
    $recipeUrl = $kit->seo->url($recipe);
    self::assertInstanceOf(UrlParameter::class, $homeUrl);
    self::assertInstanceOf(UrlParameter::class, $recipeUrl);
    $kit->mapping('organization', null, [], [], $homeUrl);
    $kit->mapping('website', null, [], [], $homeUrl);
    $kit->mapping('breadcrumb_list', Recipe::class);

    self::assertSame([
      '@context' => 'https://schema.org',
      '@graph' => [
        ['@type' => 'Organization', '@id' => 'https://www.site.test/#organization', 'name' => 'Austral', 'url' => 'https://www.site.test/', 'logo' => 'https://www.site.test/logo.png', 'sameAs' => ['https://x.com/austral']],
        ['@type' => 'WebSite', '@id' => 'https://www.site.test/#website', 'name' => 'Austral', 'url' => 'https://www.site.test/', 'inLanguage' => 'en', 'publisher' => ['@id' => 'https://www.site.test/#organization']],
      ],
    ], $kit->graph($homeUrl));

    self::assertSame([
      '@context' => 'https://schema.org',
      '@graph' => [
        [
          '@type' => 'Recipe',
          '@id' => 'https://www.site.test/pancakes#recipe',
          'name' => 'Pancakes',
          'description' => 'Recipe: Thin and light.',
          'recipeInstructions' => [['@type' => 'HowToStep', 'text' => 'Mix'], ['@type' => 'HowToStep', 'text' => 'Cook']],
        ],
        [
          '@type' => 'BreadcrumbList',
          '@id' => 'https://www.site.test/pancakes#breadcrumb',
          'itemListElement' => [
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => 'https://www.site.test/'],
            ['@type' => 'ListItem', 'position' => 2, 'name' => 'Pancakes', 'item' => 'https://www.site.test/pancakes'],
          ],
        ],
      ],
    ], $kit->graph($recipeUrl));
  }

  /**
   * The publisher of the WebSite: a reference to the Organization of the page ({"@id"}) when the page has one; its own
   * node without Organization; none when it is set empty.
   */
  public function testThePublisherOfTheWebSite(): void
  {
    $kit = new JsonLdKit([], [new TestSiteVariableProvider([], 'Austral')]);
    $home = $kit->seo->page('Home', null, '');
    $kit->seo->save();
    $homeUrl = $kit->seo->url($home);
    self::assertInstanceOf(UrlParameter::class, $homeUrl);
    $website = $kit->mapping('website', null, [], [], $homeUrl);

    self::assertSame(['@type' => 'Organization', 'name' => 'Austral'], $kit->nodes($homeUrl)['WebSite']['publisher'] ?? null, 'Without Organization: its own node.');

    $kit->mapping('organization', null, [], [], $homeUrl);
    self::assertSame(['@id' => 'https://www.site.test/#organization'], $kit->nodes($homeUrl)['WebSite']['publisher']);

    $managed = $kit->mappings->getRepository()?->find($website->getId());
    self::assertNotNull($managed);
    $managed->setPropertyValues(['publisher' => ['source' => 'empty']]);
    $kit->seo->doctrine->flush();
    self::assertArrayNotHasKey('publisher', $kit->nodes($homeUrl)['WebSite'], 'Set empty: no publisher.');
  }

  /**
   * The fixed texts in the language of the page (entity-translate): the English page has the English text, the French
   * page the French one; a text without translation in the language of the page is not sent.
   */
  public function testTheFixedTextsInTheLanguageOfThePage(): void
  {
    $kit = new JsonLdKit(['languages' => ['en', 'fr']]);
    $recipe = new Recipe('Pancakes');
    $kit->seo->doctrine->persist($recipe);
    $kit->seo->save();
    $english = $kit->seo->url($recipe, $kit->seo->context('en'));
    $french = $kit->seo->url($recipe, $kit->seo->context('fr'));
    self::assertInstanceOf(UrlParameter::class, $english);
    self::assertInstanceOf(UrlParameter::class, $french);
    $kit->mapping('article', Recipe::class, ['headline' => ['source' => 'text'], 'author' => ['source' => 'text']], [
      'en' => ['headline' => 'Our recipe: %object.name%', 'author' => 'The kitchen'],
      'fr' => ['headline' => 'Notre recette : %object.name%'],
    ]);

    $englishArticle = $kit->nodes($english)['Article'] ?? null;
    $frenchArticle = $kit->nodes($french)['Article'] ?? null;

    self::assertIsArray($englishArticle);
    self::assertIsArray($frenchArticle);
    self::assertSame('Our recipe: Pancakes', $englishArticle['headline']);
    self::assertSame(['@type' => 'Person', 'name' => 'The kitchen'], $englishArticle['author']);
    self::assertSame('en', $englishArticle['inLanguage']);
    self::assertSame('Notre recette : Pancakes', $frenchArticle['headline']);
    self::assertArrayNotHasKey('author', $frenchArticle, 'Never the English text on the French page.');
    self::assertSame('fr', $frenchArticle['inLanguage']);
  }

  /**
   * A page without mapping, or without URL and without mapping of the site: no JSON-LD.
   */
  public function testNothingWithoutMapping(): void
  {
    $kit = new JsonLdKit();
    $about = $kit->seo->page('About');
    $kit->seo->save();

    self::assertNull($kit->graph($kit->seo->url($about)));
    self::assertNull($kit->graph(null));
    self::assertSame([], $kit->provider->nodes($kit->page(null)));
  }

  /**
   * The mappings of the site: on every page with a URL and on a page without object (a search, a controller of the
   * application that renders the <head> of the SEO), there with the variables of the page and of the site only; never
   * the mappings of a type of page on a page without object.
   */
  public function testTheSiteOnEveryPage(): void
  {
    $kit = new JsonLdKit([], [new TestSiteVariableProvider([], 'Austral')]);
    $about = $kit->seo->page('About');
    $kit->seo->save();
    $aboutUrl = $kit->seo->url($about);
    self::assertInstanceOf(UrlParameter::class, $aboutUrl);
    $kit->mapping('website', null);
    $kit->mapping('organization', null, ['name' => ['source' => 'text']], ['en' => ['name' => '%site.name% (%page.language%)']]);
    $kit->mapping('article', Recipe::class);

    $nodes = $kit->nodes(null);
    self::assertSame(['WebSite', 'Organization'], array_keys($nodes), 'A page without object: the site only (order of the lines).');
    self::assertSame('Austral (en)', $nodes['Organization']['name'] ?? null);
    self::assertSame('Austral', $nodes['WebSite']['name'] ?? null);
    self::assertSame(['WebSite', 'Organization'], array_keys($kit->nodes($aboutUrl)), 'A page of another type: the site.');
  }

  /**
   * A mapping of the site has the variables of the page and of the site only, even when an object variable is written
   * in the database out of the form (refused by the module): on the page of an object, the variable is empty.
   */
  public function testTheSiteNeverReadsTheObject(): void
  {
    $kit = new JsonLdKit([], [new TestSiteVariableProvider([], 'Austral')]);
    $recipe = $kit->recipe('Pancakes');
    $recipeUrl = $kit->seo->url($recipe);
    self::assertInstanceOf(UrlParameter::class, $recipeUrl);
    $kit->mapping('organization', null, ['name' => ['source' => 'text'], 'description' => ['source' => 'variable', 'variable' => 'object.name']], ['en' => ['name' => '%site.name% %object.name%']]);

    $nodes = $kit->nodes($recipeUrl);
    self::assertSame('Pancakes', $nodes['Recipe']['name'] ?? null, 'The #[JsonLd] of the recipe reads the object.');
    self::assertStringNotContainsString('Pancakes', json_encode($nodes['Organization'] ?? null, \JSON_THROW_ON_ERROR), 'Never the object on a mapping of the site.');
    self::assertSame('Austral', $nodes['Organization']['name'] ?? null, 'The variable of the site kept, the variable of the object empty.');
    self::assertArrayNotHasKey('description', $nodes['Organization']);
  }

  /**
   * A page with mappings of the site only never loads its object (the scope with the object built at the first
   * mapping that is not a mapping of the site); a mapping of its type of page loads it once.
   */
  public function testTheObjectIsLoadedForTheMappingsOfTheObjectOnly(): void
  {
    $kit = new JsonLdKit([], [new TestSiteVariableProvider([], 'Austral')]);
    $about = $kit->seo->page('About');
    $kit->seo->save();
    $aboutUrl = $kit->seo->url($about);
    self::assertInstanceOf(UrlParameter::class, $aboutUrl);
    $kit->mapping('website', null);
    $kit->mapping('organization', null);
    $loads = 0;
    $page = static function () use ($aboutUrl, $about, &$loads): JsonLdContext {
      return new JsonLdContext(new UrlContext(null, 'en'), $aboutUrl, null, false, 'https://www.site.test/about', 'https://www.site.test/', static function () use ($about, &$loads): object {
        ++$loads;

        return $about;
      });
    };

    $nodes = $kit->provider->nodes($page());
    self::assertCount(2, \is_array($nodes) ? $nodes : iterator_to_array($nodes));
    self::assertSame(0, $loads, 'The mappings of the site only: the object is not loaded.');

    $kit->mapping('article', Page::class);
    $kit->resetRequest();
    $nodes = $kit->provider->nodes($page());
    self::assertCount(3, \is_array($nodes) ? $nodes : iterator_to_array($nodes));
    self::assertSame(1, $loads, 'A mapping of the type of page: loaded once.');
  }

  /**
   * Security: a variable of the object written in the database in a mapping of the site (out of the form) never comes
   * out, even when the pages chosen and a URL override the mapping of the site (chain site → pages chosen → URL); the
   * values of the more precise mappings are read with the object.
   */
  public function testAValueOfTheSiteOverriddenNeverReadsTheObject(): void
  {
    $kit = new JsonLdKit(['languages' => ['en', 'fr']]);
    $recipe = $kit->recipe('Pancakes');
    $english = $kit->seo->url($recipe, $kit->seo->context('en'));
    $french = $kit->seo->url($recipe, $kit->seo->context('fr'));
    self::assertInstanceOf(UrlParameter::class, $english);
    self::assertInstanceOf(UrlParameter::class, $french);
    $text = ['source' => 'text'];
    $kit->mapping('article', null, ['headline' => ['source' => 'variable', 'variable' => 'object.name'], 'description' => $text, 'author' => $text], ['en' => ['description' => 'Site %object.name%', 'author' => 'Site %object.name%'], 'fr' => ['description' => 'Site %object.name%', 'author' => 'Site %object.name%']]);
    $kit->mapping('article', Recipe::class, ['description' => $text], ['en' => ['description' => 'Chosen %object.name%'], 'fr' => ['description' => 'Choisie %object.name%']], objectIds: [$recipe->getId()]);
    $kit->mapping('article', null, ['author' => $text], ['fr' => ['author' => 'URL %object.name%']], $french);

    $englishArticle = $kit->nodes($english)['Article'] ?? null;
    self::assertIsArray($englishArticle);
    self::assertArrayNotHasKey('headline', $englishArticle, 'The variable of the site: never the object.');
    self::assertSame('Chosen Pancakes', $englishArticle['description'] ?? null, 'The pages chosen: the object.');
    self::assertSame(['@type' => 'Person', 'name' => 'Site'], $englishArticle['author'] ?? null, 'The text of the site: the variable of the object empty.');

    $frenchArticle = $kit->nodes($french)['Article'] ?? null;
    self::assertIsArray($frenchArticle);
    self::assertArrayNotHasKey('headline', $frenchArticle);
    self::assertSame('Choisie Pancakes', $frenchArticle['description'] ?? null);
    self::assertSame(['@type' => 'Person', 'name' => 'URL Pancakes'], $frenchArticle['author'] ?? null, 'The URL: the object.');
    self::assertStringNotContainsString('Site Pancakes', json_encode([$englishArticle, $frenchArticle], \JSON_THROW_ON_ERROR));
  }

  /**
   * Security: a text typed in the admin (or a value of the object) cannot close the <script> of the JSON-LD: "<", ">",
   * "&", "'" and '"' are encoded; the HTML tags are removed from the texts.
   */
  public function testTheTextsAreEncodedForTheScript(): void
  {
    $kit = new JsonLdKit();
    $recipe = new Recipe('Pancakes &lt;/script&gt;&lt;script&gt;alert(1)&lt;/script&gt;');
    $recipe->setSummary('</script><script>alert("summary")</script>Tasty & "light"');
    $kit->seo->doctrine->persist($recipe);
    $kit->seo->save();
    $url = $kit->seo->url($recipe);
    $kit->mapping('article', Recipe::class, ['headline' => ['source' => 'text'], 'description' => ['source' => 'variable', 'variable' => 'object.summary'], 'author' => ['source' => 'text']], ['en' => [
      'headline' => '%object.name% &lt;/SCRIPT&gt;',
      'author' => "Ann's &lt;!-- comment",
    ]]);
    $kit->resetRequest();
    $kit->metadata->setUrlParameter($url);

    $json = $kit->metadata->getJsonLd();

    self::assertIsString($json);
    self::assertStringNotContainsStringIgnoringCase('</script', $json);
    self::assertStringNotContainsString('<!--', $json);
    self::assertStringNotContainsString('<', $json);
    self::assertStringNotContainsString('>', $json);
    self::assertStringNotContainsString("'", $json);
    self::assertStringContainsString('\u003C/script\u003E', $json);
    $article = json_decode($json, true, 512, \JSON_THROW_ON_ERROR)['@graph'][1] ?? null;
    self::assertIsArray($article);
    self::assertSame('Pancakes </script><script>alert(1)</script> </SCRIPT>', $article['headline']);
    self::assertSame('alert("summary")Tasty & "light"', $article['description']);
    self::assertSame(['@type' => 'Person', 'name' => "Ann's <!-- comment"], $article['author']);
  }

  /**
   * A mapping that fails is ignored (logged in the channel of the bundle): the other mappings of the page are
   * rendered.
   */
  public function testAMappingThatFailsIsIgnored(): void
  {
    $failing = new class extends AbstractJsonLdType {
      public function getKey(): string
      {
        return 'failing';
      }

      public function getSchemaType(): string
      {
        return 'Thing';
      }

      public function getGroup(): JsonLdTypeGroup
      {
        return JsonLdTypeGroup::Base;
      }

      public function automaticValue(JsonLdProperty $property, BuildContext $context): mixed
      {
        throw new \RuntimeException('The type fails.');
      }

      protected function properties(): array
      {
        return [JsonLdProperty::automatic('name', PropertyType::Text)];
      }
    };
    $kit = new JsonLdKit([], [new TestSiteVariableProvider([], 'Austral')]);
    $registry = new JsonLdTypeRegistry([$failing, new WebSiteType()], $kit->seo->configuration);
    $logger = new RecordingLogger();
    $provider = new MappedJsonLdProvider(new MappingResolver($registry, $kit->mappings, $kit->parser), $registry, $kit->builder, $logger);
    $about = $kit->seo->page('About');
    $kit->seo->save();
    $url = $kit->seo->url($about);
    $kit->mapping('failing', null, [], [], $url);
    $kit->mapping('website', null, [], [], $url);
    $kit->resetRequest();

    $nodes = $provider->nodes($kit->page($url));

    self::assertSame(['WebSite'], array_map(static fn (array $node): mixed => $node['@type'], \is_array($nodes) ? $nodes : iterator_to_array($nodes)));
    self::assertSame(['error: The JSON-LD {type} of the page {url} cannot be built: {message}'], $logger->messages);
  }

  /**
   * Performance: one query by page (the mappings of the class, of the object shown and of its URLs), kept for the
   * request; read again after kernel.reset.
   */
  public function testOneQueryByPage(): void
  {
    $kit = new JsonLdKit();
    $urls = [];
    foreach (['Pancakes', 'Waffles', 'Crepes'] as $name)
    {
      $recipe = new Recipe($name);
      $kit->seo->doctrine->persist($recipe);
      $urls[] = $recipe;
    }
    $kit->seo->save();
    $urls = array_map(static fn (Recipe $recipe): ?UrlParameter => $kit->seo->url($recipe), $urls);
    $kit->mapping('article', Recipe::class);
    $kit->mapping('web_page', Recipe::class, objectIds: [(string) $urls[1]?->getObjectId()]);
    $kit->mapping('article', null, [], [], $urls[2], enabled: false);
    $kit->resetRequest();
    $pages = array_map(static fn (?UrlParameter $url) => $kit->page($url), $urls);
    // The query of selectForPage(): the mappings of the site, of the class, of the pages chosen and of the URLs
    $count = static fn (): int => \count(array_filter($kit->seo->queries->selects(), static fn (string $sql): bool => 1 === preg_match('/FROM austral_seo_json_ld_mapping\b(?!_translate)/', $sql)));
    $kit->seo->queries->clear();

    $counts = [];
    foreach ($pages as $page)
    {
      $counts[] = \count(\is_array($nodes = $kit->provider->nodes($page)) ? $nodes : iterator_to_array($nodes));
    }
    self::assertSame([2, 3, 1], $counts, 'Recipe + Article; + the WebPage of the page chosen; the Article disabled on the URL.');
    self::assertSame(3, $count(), 'One query by page.');
    foreach ($pages as $page)
    {
      $kit->provider->nodes($page);
    }
    self::assertSame(3, $count(), 'Kept for the request.');

    $kit->resetRequest();
    $kit->provider->nodes($pages[0]);
    self::assertSame(4, $count());
  }
}

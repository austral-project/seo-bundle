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

use Austral\SeoBundle\Attribute\JsonLd;
use Austral\SeoBundle\Enum\JsonLdMappingTarget;
use Austral\SeoBundle\JsonLd\Mapping\MappingResolver;
use Austral\SeoBundle\JsonLd\Mapping\MappingRow;
use Austral\SeoBundle\JsonLd\Mapping\PropertyValue;
use Austral\SeoBundle\JsonLd\Mapping\ValueSource;
use Austral\SeoBundle\Tests\Fixtures\ElasticSearch\RecordingLogger;
use Austral\SeoBundle\Tests\Fixtures\Entity\JsonLdMapping;
use Austral\SeoBundle\Tests\Fixtures\Entity\Page;
use Austral\SeoBundle\Tests\Fixtures\Entity\UrlParameter;
use Austral\SeoBundle\Tests\Fixtures\JsonLd\Entity\Recipe;
use Austral\SeoBundle\Tests\Fixtures\JsonLdKit;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The mappings of a page, in this order: the attributes #[JsonLd] of the class, the lines of the site (which replace
 * the attribute), the general line of the type of page (which replaces the site), the lines of the pages chosen that
 * include the page (all its languages), then the lines of the URL (the pages chosen and the URL replace properties,
 * disable a type or add one); at each level, the line of the domain replaces the general line of the same type; a type
 * disabled in the configuration or a mapping disabled is not given. A page without object has the lines of the site
 * only. The lines of a page (the site, its class, its pages chosen, its URLs) are read in one query once by request
 * (kernel.reset).
 */
#[CoversClass(MappingResolver::class)]
#[CoversClass(MappingRow::class)]
#[CoversClass(PropertyValue::class)]
#[CoversClass(JsonLd::class)]
final class MappingResolverTest extends TestCase
{
  /**
   * #[JsonLd] on the class: a mapping by default (an unknown type is ignored); the template of a property gives its
   * source (a variable alone, else a text), the sub-properties of a list ("list.child") its items.
   */
  public function testTheAttributesOfTheClass(): void
  {
    $kit = new JsonLdKit();

    $rows = $kit->mappingResolver->attributeRows(Recipe::class);

    self::assertSame(['recipe'], array_keys($rows));
    $row = $rows['recipe'];
    self::assertNull($row->subType);
    self::assertTrue($row->enabled);
    self::assertEquals(new PropertyValue(ValueSource::Variable, 'object.name'), $row->getValue('name'));
    self::assertEquals(new PropertyValue(ValueSource::Text, null, 'Recipe: %object.summary%'), $row->getValue('description'));
    self::assertEquals(new PropertyValue(ValueSource::Variable, 'object.steps', null, ['text' => new PropertyValue(ValueSource::Variable, 'item.text')]), $row->getValue('recipeInstructions'));
    self::assertNull($row->getValue('recipeInstructions.text'));
    self::assertSame([], $kit->mappingResolver->attributeRows(Page::class));
    self::assertSame([], $kit->mappingResolver->attributeRows('App\\Unknown'));
  }

  /**
   * #[JsonLd] with a sub-type, nested properties ("offers.price") and the sub-properties of a list with a dot
   * ("mainEntity.suggestedAnswer.text"); several attributes, the first one of a type wins; the attributes of the
   * parents are read.
   */
  public function testAnAttributeWithASubTypeAndNestedProperties(): void
  {
    $kit = new JsonLdKit();
    $parent = new #[JsonLd('Product', ['offers.price' => '%object.rating%', 'unknownProperty' => 'x'])] #[JsonLd('Article', ['headline' => 'Parent'])] class {
    };
    $child = new #[JsonLd('NewsArticle', ['headline' => '%object.name%'], false)] #[JsonLd('QAPage', ['mainEntity.name' => '%object.name%', 'mainEntity.suggestedAnswer' => '%object.steps%', 'mainEntity.suggestedAnswer.text' => '%item.text%'])] class extends Recipe {
    };

    $rows = $kit->mappingResolver->attributeRows($child::class);
    self::assertSame(['article', 'qa_page', 'recipe'], array_keys($rows));
    self::assertSame('NewsArticle', $rows['article']->subType);
    self::assertFalse($rows['article']->enabled, 'enabled: false.');
    self::assertEquals(new PropertyValue(ValueSource::Variable, 'object.name'), $rows['article']->getValue('headline'), 'The attribute of the class wins over its parent.');
    self::assertEquals(new PropertyValue(ValueSource::Variable, 'object.name'), $rows['qa_page']->getValue('mainEntity.name'));
    self::assertEquals(new PropertyValue(ValueSource::Variable, 'object.steps', null, ['text' => new PropertyValue(ValueSource::Variable, 'item.text')]), $rows['qa_page']->getValue('mainEntity.suggestedAnswer'));

    $rows = $kit->mappingResolver->attributeRows($parent::class);
    self::assertEquals(new PropertyValue(ValueSource::Variable, 'object.rating'), $rows['product']->getValue('offers.price'));
    self::assertNull($rows['product']->getValue('unknownProperty'), 'A property that the type does not have is ignored.');
  }

  /**
   * The general line of the type of page replaces the attribute of the same type; the types are added.
   */
  public function testTheGeneralLineReplacesTheAttribute(): void
  {
    $kit = new JsonLdKit();
    $kit->mapping('recipe', Recipe::class, ['name' => ['source' => 'text']], ['en' => ['name' => 'From the module']]);
    $kit->mapping('breadcrumb_list', Recipe::class);
    $kit->mapping('article', Page::class);

    $rows = $kit->mappingResolver->resolveClass(Recipe::class, null, 'en');

    self::assertSame(['recipe', 'breadcrumb_list'], array_keys($rows));
    self::assertEquals(new PropertyValue(ValueSource::Text, null, 'From the module'), $rows['recipe']->getValue('name'));
    self::assertNull($rows['recipe']->getValue('description'), 'The line replaces the attribute entirely.');
  }

  /**
   * The line of a domain replaces the general line of the same type on that domain only (never two Article); a type
   * of the domain only is added on the domain.
   */
  public function testTheLineOfTheDomainReplacesTheGeneralLine(): void
  {
    $kit = new JsonLdKit();
    $kit->mapping('article', Recipe::class, ['headline' => ['source' => 'text']], ['en' => ['headline' => 'General']]);
    $kit->mapping('article', Recipe::class, ['headline' => ['source' => 'text']], ['en' => ['headline' => 'Domain A']], domainId: 'a');
    $kit->mapping('faq_page', Recipe::class, domainId: 'a');
    $kit->mapping('person', Recipe::class, domainId: 'b');

    $general = $kit->mappingResolver->resolveClass(Recipe::class, null, 'en');
    $domainA = $kit->mappingResolver->resolveClass(Recipe::class, 'a', 'en');
    $domainC = $kit->mappingResolver->resolveClass(Recipe::class, 'c', 'en');

    self::assertSame(['recipe', 'article'], array_keys($general));
    self::assertSame('General', $general['article']->getValue('headline')?->text);
    self::assertSame(['recipe', 'article', 'faq_page'], array_keys($domainA));
    self::assertSame('Domain A', $domainA['article']->getValue('headline')?->text);
    self::assertSame(['recipe', 'article'], array_keys($domainC));
    self::assertSame('General', $domainC['article']->getValue('headline')?->text);
  }

  /**
   * The lines of a page: a property replaced (the others of the type of page kept), a type disabled, a type added.
   */
  public function testTheLinesOfAPage(): void
  {
    $kit = new JsonLdKit();
    [$pancakes, $waffles] = $this->recipes($kit, 'Pancakes', 'Waffles');
    $kit->mapping('article', Recipe::class, ['headline' => ['source' => 'text'], 'author' => ['source' => 'text']], ['en' => ['headline' => 'General', 'author' => 'Ann']]);
    $kit->mapping('article', null, ['headline' => ['source' => 'text']], ['en' => ['headline' => 'Only on pancakes']], $pancakes);
    $kit->mapping('recipe', null, [], [], $pancakes, enabled: false);
    $kit->mapping('faq_page', null, [], [], $pancakes);
    $kit->resetRequest();

    $rows = $kit->mappingResolver->resolve($kit->page($pancakes));
    self::assertSame(['article', 'faq_page'], array_keys($rows));
    self::assertSame('Only on pancakes', $rows['article']->getValue('headline')?->text);
    self::assertSame('Ann', $rows['article']->getValue('author')?->text, 'The other properties of the type of page are kept.');

    $other = $kit->mappingResolver->resolve($kit->page($waffles));
    self::assertSame(['recipe', 'article'], array_keys($other), 'The lines of a page change that page only.');
    self::assertSame('General', $other['article']->getValue('headline')?->text);
  }

  /**
   * The lines of the pages chosen of a type of page (all their languages and URLs at once: one Organization on a
   * multilingual homepage) and the lines of a URL (one language), in this order: the default (#[JsonLd]), the line of
   * every page of the type (the domain, else the general one), the line of the pages chosen (the domain, else the
   * general one), the line of the URL. A lower level replaces only the properties it sets and the state of the type;
   * the fixed values that are not texts (a date) are for every language; the texts are the ones of the language of the
   * page, never another language.
   */
  public function testTheLinesOfThePagesChosenAndOfTheUrls(): void
  {
    $kit = new JsonLdKit(['languages' => ['en', 'fr']]);
    $pancakes = $kit->recipe('Pancakes');
    $waffles = $kit->recipe('Waffles');
    $english = $kit->seo->url($pancakes, $kit->seo->context('en'));
    $french = $kit->seo->url($pancakes, $kit->seo->context('fr'));
    $otherEnglish = $kit->seo->url($waffles, $kit->seo->context('en'));
    self::assertNotNull($english);
    self::assertNotNull($french);
    self::assertNotNull($otherEnglish);
    $text = ['source' => 'text'];
    $kit->mapping('article', Recipe::class, ['headline' => $text, 'author' => $text], ['en' => ['headline' => 'Class', 'author' => 'Ann'], 'fr' => ['headline' => 'Classe']]);
    $kit->mapping('article', Recipe::class, ['headline' => $text], ['en' => ['headline' => 'Class of the domain A']], domainId: 'a');
    $kit->mapping('article', Recipe::class, ['headline' => $text, 'datePublished' => ['source' => 'text', 'value' => '2026-12-31']], ['en' => ['headline' => 'Object'], 'fr' => ['headline' => 'Objet']], objectIds: [$pancakes->getId()]);
    $kit->mapping('article', Recipe::class, ['headline' => $text], ['en' => ['headline' => 'Object of the domain A']], domainId: 'a', objectIds: [$pancakes->getId()]);
    $kit->mapping('recipe', Recipe::class, [], [], enabled: false, objectIds: [$pancakes->getId()]);
    $kit->mapping('article', null, ['headline' => $text], ['fr' => ['headline' => 'URL française']], $french);
    $kit->mapping('recipe', null, [], [], $english);
    $kit->mapping('faq_page', Recipe::class, objectIds: [$pancakes->getId()]);
    $kit->resetRequest();

    $englishRows = $kit->mappingResolver->resolve($kit->page($english));
    self::assertSame(['recipe', 'article', 'faq_page'], array_keys($englishRows), 'The Recipe disabled on the page chosen, enabled again on the English URL; the FAQPage added to the page chosen.');
    self::assertSame('Object', $englishRows['article']->getValue('headline')?->text, 'The pages chosen over every page of the type.');
    self::assertSame('Ann', $englishRows['article']->getValue('author')?->text, 'A property that the pages chosen do not set: every page of the type.');
    self::assertEquals(new PropertyValue(ValueSource::Text, null, '2026-12-31', [], true), $englishRows['article']->getValue('datePublished'));
    self::assertEquals(new PropertyValue(ValueSource::Variable, 'object.name'), $englishRows['recipe']->getValue('name'), 'The Recipe of the attribute.');

    $frenchRows = $kit->mappingResolver->resolve($kit->page($french));
    self::assertSame(['article', 'faq_page'], array_keys($frenchRows), 'The Recipe stays disabled on the French URL.');
    self::assertSame('URL française', $frenchRows['article']->getValue('headline')?->text, 'The URL over the pages chosen.');
    self::assertSame('2026-12-31', $frenchRows['article']->getValue('datePublished')?->text, 'A fixed date: every language.');
    self::assertNull($frenchRows['article']->getValue('author')?->text, 'No French text: empty, never the English one.');

    $otherRows = $kit->mappingResolver->resolve($kit->page($otherEnglish));
    self::assertSame(['recipe', 'article'], array_keys($otherRows), 'The lines of the pages chosen change those pages only.');
    self::assertSame('Class', $otherRows['article']->getValue('headline')?->text);
    self::assertNull($otherRows['article']->getValue('datePublished'));

    // The lines of the domain, at each level
    self::assertSame('Object of the domain A', $kit->mappingResolver->resolveObject(Recipe::class, $pancakes->getId(), 'a', 'en')['article']->getValue('headline')?->text);
    self::assertSame('Class of the domain A', $kit->mappingResolver->resolveObject(Recipe::class, $waffles->getId(), 'a', 'en')['article']->getValue('headline')?->text);
    self::assertSame('Object', $kit->mappingResolver->resolveObject(Recipe::class, $pancakes->getId(), 'b', 'en')['article']->getValue('headline')?->text);
    self::assertSame('Class', $kit->mappingResolver->resolveObject(Recipe::class, null, null, 'en')['article']->getValue('headline')?->text, 'Without object: every page of the type.');

    // The built node on the French page: the page chosen and the URL together
    $node = $kit->nodes($french)['Article'] ?? null;
    self::assertIsArray($node);
    self::assertSame('URL française', $node['headline'] ?? null);
    self::assertSame('2026-12-31T00:00:00+00:00', $node['datePublished'] ?? null, 'A date in ISO 8601.');
    self::assertSame('fr', $node['inLanguage'] ?? null);
    self::assertArrayNotHasKey('author', $node);
  }

  /**
   * The lines of the site: on every page (every type of page and the pages without object), after the attribute
   * #[JsonLd] of the class (a line of the site replaces the attribute of its type everywhere) and before the type of
   * page (which replaces the site); the line of the site of a domain replaces the general one on that domain only.
   */
  public function testTheLinesOfTheSite(): void
  {
    $kit = new JsonLdKit();
    [$pancakes] = $this->recipes($kit, 'Pancakes');
    $text = ['source' => 'text'];
    $kit->mapping('website', null, ['name' => $text], ['en' => ['name' => 'General site']]);
    $kit->mapping('website', null, ['name' => $text], ['en' => ['name' => 'Site of the domain A']], domainId: 'a');
    $kit->mapping('organization', null, domainId: 'b');
    $kit->mapping('recipe', null, ['name' => $text], ['en' => ['name' => 'Recipe of the site']]);
    $kit->mapping('article', null, ['headline' => $text], ['en' => ['headline' => 'Article of the site']]);
    $kit->mapping('article', Recipe::class, ['headline' => $text], ['en' => ['headline' => 'Article of the type']]);
    $kit->resetRequest();

    $rows = $kit->mappingResolver->resolve($kit->page($pancakes));
    self::assertSame(['recipe', 'website', 'article'], array_keys($rows));
    self::assertSame('Recipe of the site', $rows['recipe']->getValue('name')?->text, 'The site replaces the attribute.');
    self::assertNull($rows['recipe']->getValue('recipeInstructions'), 'Entirely.');
    self::assertSame('General site', $rows['website']->getValue('name')?->text);
    self::assertSame('Article of the type', $rows['article']->getValue('headline')?->text, 'The type of page replaces the site.');

    $domainA = $kit->mappingResolver->resolveClass(Recipe::class, 'a', 'en');
    self::assertSame('Site of the domain A', $domainA['website']->getValue('name')?->text);
    self::assertArrayNotHasKey('organization', $domainA);
    self::assertArrayHasKey('organization', $kit->mappingResolver->resolveClass(Recipe::class, 'b', 'en'), 'A type of the site of a domain only.');

    self::assertTrue($rows['website']->isOfSite(), 'The target of the row: the site (its variables without object).');
    self::assertSame(JsonLdMappingTarget::Site, $rows['recipe']->target, 'The attribute replaced by the site: the target of the site.');
    self::assertSame(JsonLdMappingTarget::ObjectClass, $rows['article']->target, 'The type of page replaces the site: its target.');
    self::assertFalse($rows['article']->isOfSite());
    self::assertNull($kit->mappingResolver->attributeRows(Recipe::class)['recipe']->target, 'An attribute #[JsonLd]: no target.');

    $withoutObject = $kit->mappingResolver->resolve($kit->page(null));
    self::assertSame(['website', 'recipe', 'article'], array_keys($withoutObject), 'A page without object: the site only.');
    self::assertSame('Article of the site', $withoutObject['article']->getValue('headline')?->text);
  }

  /**
   * The priority of the targets on a page: #[JsonLd], the site, every page of the type, the pages chosen, the URL; the
   * most precise line of a type wins (a line enabled on the pages chosen enables again a type disabled on the type); a
   * line of a URL to choose applies to no page; the pages chosen of a line are several pages.
   */
  public function testThePriorityOfTheTargets(): void
  {
    $kit = new JsonLdKit();
    [$pancakes, $waffles, $crepes] = $this->recipes($kit, 'Pancakes', 'Waffles', 'Crepes');
    $text = ['source' => 'text'];
    $kit->mapping('article', null, ['headline' => $text, 'author' => $text], ['en' => ['headline' => 'Site', 'author' => 'Ann']]);
    $kit->mapping('article', Recipe::class, ['headline' => $text], ['en' => ['headline' => 'Type']]);
    $kit->mapping('faq_page', Recipe::class, enabled: false);
    $kit->mapping('faq_page', Recipe::class, objectIds: [(string) $pancakes->getObjectId(), (string) $waffles->getObjectId()]);
    $kit->mapping('article', Recipe::class, ['headline' => $text], ['en' => ['headline' => 'Pages chosen']], objectIds: [(string) $pancakes->getObjectId(), (string) $waffles->getObjectId()]);
    $kit->mapping('article', null, ['headline' => $text], ['en' => ['headline' => 'URL']], $pancakes);
    $kit->mapping('person', Recipe::class, objectIds: [(string) $crepes->getObjectId()], target: JsonLdMappingTarget::Url);
    $kit->resetRequest();

    $rows = $kit->mappingResolver->resolve($kit->page($pancakes));
    self::assertSame(['recipe', 'article', 'faq_page'], array_keys($rows));
    self::assertSame('URL', $rows['article']->getValue('headline')?->text);
    self::assertSame(JsonLdMappingTarget::Url, $rows['article']->target, 'The target of the most precise line.');
    self::assertNull($rows['article']->getValue('author'), 'The type of page replaces the site entirely.');
    self::assertSame('Pages chosen', $kit->mappingResolver->resolve($kit->page($waffles))['article']->getValue('headline')?->text, 'Several pages chosen in one line.');
    self::assertArrayHasKey('faq_page', $kit->mappingResolver->resolve($kit->page($waffles)), 'Disabled on the type, enabled on the pages chosen.');
    $other = $kit->mappingResolver->resolve($kit->page($crepes));
    self::assertSame(['recipe', 'article'], array_keys($other), 'A URL to choose applies to no page; the FAQPage disabled on the type.');
    self::assertSame('Type', $other['article']->getValue('headline')?->text);
  }

  /**
   * A type disabled in the configuration, a line disabled, a line of a type that no longer exists: not given (the
   * lines are kept in the database).
   */
  public function testTheDisabledTypesAndLinesAreNotGiven(): void
  {
    $kit = new JsonLdKit(['json_ld' => ['types' => ['faq_page' => false]]]);
    [$pancakes] = $this->recipes($kit, 'Pancakes');
    $kit->mapping('faq_page', Recipe::class);
    $kit->mapping('article', Recipe::class, enabled: false);
    $kit->mapping('removed_type', Recipe::class);
    $kit->resetRequest();

    self::assertSame(['recipe'], array_keys($kit->mappingResolver->resolve($kit->page($pancakes))));
    self::assertCount(3, $kit->mappings->selectByObjectClass(Recipe::class), 'Kept in the database.');
  }

  /**
   * A page without URL (a search, a controller of the application): the lines of the site only, in one query (even
   * without line of the site), kept for the request; a URL not saved yet: the lines of the site and of its class only,
   * no line of the page read.
   */
  public function testAPageWithoutUrl(): void
  {
    $kit = new JsonLdKit();
    $kit->seo->queries->clear();

    self::assertSame([], $kit->mappingResolver->resolve($kit->page(null)));
    self::assertCount(1, $this->mappingQueries($kit), 'The query of the lines of the site.');
    $kit->mappingResolver->resolve($kit->page(null));
    self::assertCount(1, $this->mappingQueries($kit), 'Kept for the request.');

    $kit->mapping('website', null);
    $kit->mapping('article', Recipe::class);
    $kit->resetRequest();
    $kit->seo->queries->clear();
    self::assertSame(['website'], array_keys($kit->mappingResolver->resolve($kit->page(null))), 'The site only: never the lines of a type of page.');
    self::assertCount(1, $this->mappingQueries($kit));

    $kit->seo->queries->clear();
    $notSaved = new UrlParameter();
    $notSaved->setObjectClass(Recipe::class);
    self::assertTrue($notSaved->getIsCreate());
    self::assertSame(['recipe', 'website', 'article'], array_keys($kit->mappingResolver->resolve($kit->page($notSaved))));
    self::assertCount(1, $this->mappingQueries($kit), 'The query of the class only.');
  }

  /**
   * Performance, at the display: one query by page, aimed at the class, the object shown and its URLs (never the
   * lines of the other objects of the class), kept until kernel.reset; once the whole class is read (the admin:
   * resolveClass(), resolveObject()), the pages of the class cost no query. resolveObjectPage() (the summary of the
   * form of an object) reads the object as a page.
   */
  public function testOneQueryByPage(): void
  {
    $kit = new JsonLdKit();
    $urls = $this->recipes($kit, 'Pancakes', 'Waffles', 'Crepes');
    $class = $kit->mapping('article', Recipe::class)->getId();
    $url = $kit->mapping('faq_page', null, [], [], $urls[1])->getId();
    $object = $kit->mapping('web_page', Recipe::class, objectIds: [(string) $urls[2]->getObjectId()])->getId();
    $kit->resetRequest();
    $pages = array_map(static fn (UrlParameter $url) => $kit->page($url), $urls);
    $kit->seo->queries->clear();

    self::assertSame(['recipe', 'article'], array_keys($kit->mappingResolver->resolve($pages[0])));
    self::assertCount(1, $this->mappingQueries($kit), 'One query for the first page.');
    self::assertSame([$class], $this->loadedMappings($kit), 'Only the line of the class: not the lines of the pages chosen of the other objects and URLs.');

    $rows = [];
    foreach ($pages as $page)
    {
      $rows[] = array_keys($kit->mappingResolver->resolve($page));
    }
    self::assertSame([['recipe', 'article'], ['recipe', 'article', 'faq_page'], ['recipe', 'article', 'web_page']], $rows);
    self::assertCount(3, $this->mappingQueries($kit), 'One query by page, the first one kept for the request.');
    self::assertEqualsCanonicalizing([$class, $url, $object], $this->loadedMappings($kit));

    $kit->mappingResolver->reset();
    $kit->seo->doctrine->clear();
    $kit->seo->queries->clear();
    $kit->mappingResolver->resolve($kit->page($urls[1]));
    self::assertCount(1, $this->mappingQueries($kit), 'Read again after kernel.reset.');
    self::assertEqualsCanonicalizing([$class, $url], $this->loadedMappings($kit), 'The page of Waffles: the class and its URL.');

    // The admin reads the whole class once: the pages of the class cost no query anymore
    $kit->mappingResolver->reset();
    $kit->seo->queries->clear();
    $kit->mappingResolver->resolveClass(Recipe::class, null, 'en');
    self::assertCount(1, $this->mappingQueries($kit));
    foreach ($pages as $page)
    {
      $kit->mappingResolver->resolve($page);
    }
    self::assertCount(1, $this->mappingQueries($kit), 'The class already read.');

    // resolveObjectPage(): one query, as a page, kept for the request
    $kit->mappingResolver->reset();
    $kit->seo->doctrine->clear();
    $kit->seo->queries->clear();
    $objectId = (string) $urls[2]->getObjectId();
    self::assertSame(['recipe', 'article', 'web_page'], array_keys($kit->mappingResolver->resolveObjectPage(Recipe::class, $objectId, null, 'en')));
    $kit->mappingResolver->resolveObjectPage(Recipe::class, $objectId, null, 'en');
    self::assertCount(1, $this->mappingQueries($kit));
    self::assertEqualsCanonicalizing([$class, $object], $this->loadedMappings($kit));
    $kit->mappingResolver->resolve($pages[2]);
    self::assertCount(1, $this->mappingQueries($kit), 'The page of the object: the same query.');
  }

  /**
   * A #[JsonLd] with an unknown type, property or variable: a warning in the log (once by class), the rest of the
   * attribute kept.
   */
  public function testAnUnknownAttributeIsLogged(): void
  {
    $logger = new RecordingLogger();
    $kit = new JsonLdKit([], [], null, null, $logger);
    $class = new #[JsonLd('Article', ['headlin' => 'x', 'headline' => '%object.unknown%', 'author' => 'Ann'])] class {
    };

    $rows = $kit->mappingResolver->attributeRows($class::class);
    $kit->mappingResolver->attributeRows($class::class);
    $kit->mappingResolver->attributeRows(Recipe::class);

    self::assertSame(['article'], array_keys($rows));
    self::assertSame('Ann', $rows['article']->getValue('author')?->text);
    $warnings = array_values(array_filter($logger->messages, static fn (string $message): bool => str_starts_with($message, 'warning:')));
    self::assertCount(2, $warnings, 'Once for the anonymous class, once for Recipe (its type "unknown_type").');
  }

  /**
   * The identifiers of the mappings loaded in the entity manager (hydrated).
   *
   * @return list<string>
   */
  private function loadedMappings(JsonLdKit $kit): array
  {
    $map = $kit->seo->doctrine->getUnitOfWork()->getIdentityMap();
    $ids = [];
    foreach ($map as $class => $entities)
    {
      if (is_a($class, JsonLdMapping::class, true))
      {
        foreach ($entities as $entity)
        {
          $ids[] = $entity->getId();
        }
      }
    }

    return $ids;
  }

  /**
   * The queries on the table of the mappings.
   *
   * @return list<string>
   */
  private function mappingQueries(JsonLdKit $kit): array
  {
    return array_values(array_filter($kit->seo->queries->selects(), static fn (string $sql): bool => str_contains($sql, 'austral_seo_json_ld_mapping')));
  }

  /**
   * Recipes saved: their URLs.
   *
   * @return list<UrlParameter>
   */
  private function recipes(JsonLdKit $kit, string ...$names): array
  {
    $recipes = [];
    foreach ($names as $name)
    {
      $recipes[] = $recipe = new Recipe($name);
      $kit->seo->doctrine->persist($recipe);
    }
    $kit->seo->save();
    $urls = [];
    foreach ($recipes as $recipe)
    {
      $url = $kit->seo->url($recipe);
      self::assertInstanceOf(UrlParameter::class, $url);
      $urls[] = $url;
    }

    return $urls;
  }
}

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

namespace Austral\SeoBundle\Tests\Repository;

use Austral\SeoBundle\Entity\Interfaces\JsonLdMappingInterface;
use Austral\SeoBundle\EntityManager\JsonLdMappingEntityManager;
use Austral\SeoBundle\Enum\JsonLdMappingTarget;
use Austral\SeoBundle\Repository\JsonLdMappingRepository;
use Austral\SeoBundle\Tests\Fixtures\Entity\JsonLdMapping;
use Austral\SeoBundle\Tests\Fixtures\JsonLd\Entity\Chef;
use Austral\SeoBundle\Tests\Fixtures\JsonLd\Entity\Recipe;
use Austral\SeoBundle\Tests\Fixtures\JsonLdKit;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The queries of the mappings of the module "Structured data" by target: the site, a type of page (every page or the
 * pages chosen), a URL (a URL to choose applies to no page); one query for a page; the doubles by target, domain and
 * type, a page chosen in two mappings of the same type and domain named.
 */
#[CoversClass(JsonLdMappingRepository::class)]
#[CoversClass(JsonLdMappingEntityManager::class)]
final class JsonLdMappingRepositoryTest extends TestCase
{
  /**
   * @var JsonLdKit
   */
  private JsonLdKit $kit;

  /**
   * @var Recipe
   */
  private Recipe $pancakes;

  /**
   * @var Recipe
   */
  private Recipe $crepes;

  /**
   * @var array<string, JsonLdMapping>
   */
  private array $mappings = [];

  protected function setUp(): void
  {
    $this->kit = new JsonLdKit(['languages' => ['en', 'fr']]);
    $this->pancakes = $this->kit->recipe('Pancakes');
    $this->crepes = $this->kit->recipe('Crepes');
    $french = $this->kit->seo->url($this->pancakes, $this->kit->seo->context('fr'));
    self::assertNotNull($french);

    $this->mappings = [
      'site' => $this->kit->mapping('website', null),
      'siteOfA' => $this->kit->mapping('website', null, domainId: 'a'),
      'class' => $this->kit->mapping('article', Recipe::class),
      'pancakes' => $this->kit->mapping('faq_page', Recipe::class, objectIds: [$this->pancakes->getId()]),
      'crepes' => $this->kit->mapping('faq_page', Recipe::class, objectIds: [$this->crepes->getId()]),
      'url' => $this->kit->mapping('recipe', null, [], [], $french),
      'urlToChoose' => $this->kit->mapping('recipe', Recipe::class, objectIds: [$this->pancakes->getId()], target: JsonLdMappingTarget::Url),
      'otherClass' => $this->kit->mapping('article', Chef::class),
    ];
    $this->kit->seo->doctrine->clear();
  }

  /**
   * The mappings of a page in one query: the site, every page of its type, the pages chosen that include it (named in
   * "chosen"), its URLs; never the pages chosen of another object, a URL to choose, another type.
   */
  public function testTheMappingsOfAPage(): void
  {
    $this->kit->seo->queries->clear();
    $result = $this->kit->mappings->selectForPage(Recipe::class, $this->pancakes->getId());

    self::assertCount(1, $this->kit->seo->queries->selects(), 'One query by page.');
    self::assertEqualsCanonicalizing(['site', 'siteOfA', 'class', 'pancakes', 'url'], $this->names($result['mappings']));
    self::assertArrayHasKey($this->mappings['pancakes']->getId(), $result['chosen'], 'The pages chosen that include the page.');
    foreach (['site', 'siteOfA', 'class', 'crepes'] as $name)
    {
      self::assertArrayNotHasKey($this->mappings[$name]->getId(), $result['chosen'], $name);
    }

    $crepes = $this->kit->mappings->selectForPage(Recipe::class, $this->crepes->getId());
    self::assertEqualsCanonicalizing(['site', 'siteOfA', 'class', 'crepes'], $this->names($crepes['mappings']), 'The URL of the pancakes is not a URL of the crepes.');
    self::assertArrayHasKey($this->mappings['crepes']->getId(), $crepes['chosen']);
    self::assertArrayNotHasKey($this->mappings['pancakes']->getId(), $crepes['chosen']);
  }

  /**
   * A page without object (a search, a controller of the application): the mappings of the site only, one query.
   */
  public function testTheMappingsOfAPageWithoutObject(): void
  {
    $this->kit->seo->queries->clear();
    $result = $this->kit->mappings->selectForPage(null, null);

    self::assertCount(1, $this->kit->seo->queries->selects());
    self::assertEqualsCanonicalizing(['site', 'siteOfA'], $this->names($result['mappings']));
    self::assertSame([], $result['chosen']);
  }

  /**
   * The defaults of a class (JsonLdDefaults): every page of the type only; the admin: the site, the type, its pages
   * chosen read with the mappings (fetch-join), its URLs, the URLs to choose.
   */
  public function testTheMappingsOfAClass(): void
  {
    self::assertSame(['class'], $this->names($this->kit->mappings->selectByObjectClass(Recipe::class)));
    self::assertSame(['otherClass'], $this->names($this->kit->mappings->selectByObjectClass(Chef::class)));

    $this->kit->seo->queries->clear();
    $all = $this->kit->mappings->selectAllByObjectClass(Recipe::class);
    self::assertEqualsCanonicalizing(['site', 'siteOfA', 'class', 'pancakes', 'crepes', 'url', 'urlToChoose'], $this->names($all));
    foreach ($all as $mapping)
    {
      $mapping->getObjectIds();
    }
    self::assertCount(1, $this->kit->seo->queries->selects(), 'The pages chosen are read with the mappings.');
  }

  /**
   * A double: the same type, the same domain and the same target (the site, every page of a type, a URL); a page
   * chosen in another mapping of the same type and domain; a URL to choose is never a double.
   */
  public function testTheDoublesByTarget(): void
  {
    $mappings = $this->kit->mappings;

    self::assertSame(1, $mappings->countSameTarget($this->mapping('website', JsonLdMappingTarget::Site)));
    self::assertSame(1, $mappings->countSameTarget($this->mapping('website', JsonLdMappingTarget::Site, domainId: 'a')));
    self::assertSame(0, $mappings->countSameTarget($this->mapping('website', JsonLdMappingTarget::Site, domainId: 'b')));
    self::assertSame(0, $mappings->countSameTarget($this->mapping('article', JsonLdMappingTarget::Site)), 'Another target.');
    self::assertSame(1, $mappings->countSameTarget($this->mapping('article', JsonLdMappingTarget::ObjectClass, Recipe::class)));
    self::assertSame(0, $mappings->countSameTarget($this->mapping('faq_page', JsonLdMappingTarget::ObjectClass, Recipe::class)), 'Every page of the type: not a double of pages chosen.');
    self::assertSame(1, $mappings->countSameTarget($this->mapping('faq_page', JsonLdMappingTarget::ObjectClass, Recipe::class, [$this->pancakes->getId(), 'other'])));
    self::assertSame(0, $mappings->countSameTarget($this->mapping('faq_page', JsonLdMappingTarget::ObjectClass, Recipe::class, ['other'])));
    self::assertSame(0, $mappings->countSameTarget($this->mapping('faq_page', JsonLdMappingTarget::ObjectClass, Recipe::class, [$this->pancakes->getId()], 'a')), 'A mapping of a domain replaces the general one.');

    $url = $this->kit->mappings->getRepository()?->find($this->mappings['url']->getId());
    self::assertInstanceOf(JsonLdMapping::class, $url);
    $sameUrl = $this->mapping('recipe', JsonLdMappingTarget::Url, Recipe::class)->setUrlParameter($url->getUrlParameter());
    self::assertSame(1, $mappings->countSameTarget($sameUrl));
    self::assertSame(0, $mappings->countSameTarget($this->mapping('recipe', JsonLdMappingTarget::Url, Recipe::class)), 'A URL to choose.');
    self::assertSame(0, $mappings->countSameTarget($url), 'Never itself.');
  }

  /**
   * The pages chosen in another mapping of the same class, type and domain: the doubles of a mapping of pages chosen.
   */
  public function testThePagesChosenInAnotherMapping(): void
  {
    $mappings = $this->kit->mappings;
    $pancakes = $this->pancakes->getId();
    $crepes = $this->crepes->getId();

    self::assertEqualsCanonicalizing([$pancakes, $crepes], $mappings->sameObjectIds($this->mapping('faq_page', JsonLdMappingTarget::ObjectClass, Recipe::class, [$pancakes, $crepes, 'other'])));
    self::assertSame([], $mappings->sameObjectIds($this->mapping('article', JsonLdMappingTarget::ObjectClass, Recipe::class, [$pancakes])), 'Another type.');
    self::assertSame([], $mappings->sameObjectIds($this->mapping('faq_page', JsonLdMappingTarget::ObjectClass, Chef::class, [$pancakes])), 'Another class.');
    self::assertSame([], $mappings->sameObjectIds($this->mapping('faq_page', JsonLdMappingTarget::ObjectClass, Recipe::class, [$pancakes], 'a')), 'Another domain.');
    self::assertSame([], $mappings->sameObjectIds($this->mapping('faq_page', JsonLdMappingTarget::ObjectClass, Recipe::class)), 'No page chosen.');
    self::assertSame([], $mappings->sameObjectIds($this->mapping('recipe', JsonLdMappingTarget::Url, Recipe::class, [$pancakes])), 'A URL: its page is not a page chosen.');
    $saved = $mappings->getRepository()?->find($this->mappings['pancakes']->getId());
    self::assertInstanceOf(JsonLdMapping::class, $saved);
    self::assertSame([], $mappings->sameObjectIds($saved), 'Never itself.');
  }

  /**
   * The keys of the targets (the switch of the list): one key by page chosen, a URL to choose has a key of its own;
   * countByTargetKey() counts the mappings of each key in one query.
   */
  public function testTheKeysOfTheTargets(): void
  {
    $second = $this->kit->mapping('recipe', Recipe::class, objectIds: [$this->crepes->getId()], target: JsonLdMappingTarget::Url);
    $copy = $this->kit->mapping('faq_page', Recipe::class, objectIds: [$this->pancakes->getId(), 'other']);
    $this->kit->seo->doctrine->clear();
    $mappings = $this->kit->mappings;
    $read = function (string $id) use ($mappings): JsonLdMapping {
      $mapping = $mappings->getRepository()?->find($id);
      self::assertInstanceOf(JsonLdMapping::class, $mapping);

      return $mapping;
    };

    self::assertSame(['website||site'], $mappings->targetKeys($read($this->mappings['site']->getId())));
    self::assertSame(['website|a|site'], $mappings->targetKeys($read($this->mappings['siteOfA']->getId())));
    self::assertSame(['article||class:'.Recipe::class], $mappings->targetKeys($read($this->mappings['class']->getId())));
    self::assertEqualsCanonicalizing(['faq_page||page:'.Recipe::class.':'.$this->pancakes->getId(), 'faq_page||page:'.Recipe::class.':other'], $mappings->targetKeys($read($copy->getId())));
    $url = $read($this->mappings['url']->getId());
    self::assertSame(['recipe||url:'.$url->getUrlParameter()?->getId()], $mappings->targetKeys($url));
    self::assertSame(['recipe||mapping:'.$this->mappings['urlToChoose']->getId()], $mappings->targetKeys($read($this->mappings['urlToChoose']->getId())));

    $counts = $mappings->countByTargetKey();
    self::assertSame(1, $counts['website||site'] ?? null);
    self::assertSame(1, $counts['website|a|site'] ?? null);
    self::assertSame(2, $counts['faq_page||page:'.Recipe::class.':'.$this->pancakes->getId()] ?? null, 'The page chosen twice.');
    self::assertSame(1, $counts['faq_page||page:'.Recipe::class.':other'] ?? null);
    self::assertSame(1, $counts['recipe||mapping:'.$this->mappings['urlToChoose']->getId()] ?? null, 'Each URL to choose has its own key.');
    self::assertSame(1, $counts['recipe||mapping:'.$second->getId()] ?? null, 'Each URL to choose has its own key.');
  }

  /**
   * mapping
   * A mapping not saved, to compare with those of the database.
   *
   * @param string              $typeKey
   * @param JsonLdMappingTarget $target
   * @param string|null         $objectClass
   * @param list<string>        $objectIds
   * @param string|null         $domainId
   *
   * @return JsonLdMapping
   */
  private function mapping(string $typeKey, JsonLdMappingTarget $target, ?string $objectClass = null, array $objectIds = [], ?string $domainId = null): JsonLdMapping
  {
    $mapping = new JsonLdMapping();
    $mapping->setTarget($target)->setObjectClass($objectClass)->setTypeKey($typeKey)->setDomainId($domainId);
    $this->kit->mappings->setObjectIds($mapping, $objectIds);

    return $mapping;
  }

  /**
   * names
   * The names of the mappings of setUp().
   *
   * @param list<JsonLdMappingInterface> $mappings
   *
   * @return list<string>
   */
  private function names(array $mappings): array
  {
    $names = array_flip(array_map(static fn (JsonLdMapping $mapping): string => $mapping->getId(), $this->mappings));

    return array_map(static fn (JsonLdMappingInterface $mapping): string => $names[$mapping->getId()] ?? $mapping->getId(), $mappings);
  }
}

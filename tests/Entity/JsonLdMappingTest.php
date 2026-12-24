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

namespace Austral\SeoBundle\Tests\Entity;

use Austral\SeoBundle\Entity\Interfaces\JsonLdMappingInterface;
use Austral\SeoBundle\Entity\Interfaces\JsonLdMappingObjectInterface;
use Austral\SeoBundle\Entity\JsonLdMapping as BaseJsonLdMapping;
use Austral\SeoBundle\Entity\JsonLdMappingObject as BaseJsonLdMappingObject;
use Austral\SeoBundle\Entity\JsonLdMappingTranslate as BaseJsonLdMappingTranslate;
use Austral\SeoBundle\EntityManager\JsonLdMappingEntityManager;
use Austral\SeoBundle\Enum\JsonLdMappingTarget;
use Austral\SeoBundle\JsonLd\Mapping\MappingRow;
use Austral\SeoBundle\JsonLd\Mapping\PropertyValue;
use Austral\SeoBundle\JsonLd\Mapping\ValueSource;
use Austral\SeoBundle\Repository\JsonLdMappingRepository;
use Austral\SeoBundle\Tests\Fixtures\Entity\JsonLdMapping;
use Austral\SeoBundle\Tests\Fixtures\Entity\JsonLdMappingObject;
use Austral\SeoBundle\Tests\Fixtures\Entity\JsonLdMappingTranslate;
use Austral\SeoBundle\Tests\Fixtures\JsonLd\Entity\Recipe;
use Austral\SeoBundle\Tests\Fixtures\JsonLdKit;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A mapping of the JSON-LD (entity-translate, as EmailTemplate): the type, the target and the sources of the properties
 * on the master (the sub-type kept in the JSON of the values), the fixed texts by language on the translations; a
 * page in a language reads the texts of its language only. The target is saved (the site, a type of page, a URL), the
 * pages chosen of a type of page (or the page of a URL) are children of the mapping (JsonLdMappingObject).
 */
#[CoversClass(BaseJsonLdMapping::class)]
#[CoversClass(BaseJsonLdMappingTranslate::class)]
#[CoversClass(BaseJsonLdMappingObject::class)]
#[CoversClass(JsonLdMappingTarget::class)]
#[CoversClass(JsonLdMappingEntityManager::class)]
#[CoversClass(JsonLdMappingRepository::class)]
final class JsonLdMappingTest extends TestCase
{
  public function testTheFixedTextsByLanguage(): void
  {
    $kit = new JsonLdKit(['languages' => ['en', 'fr']]);
    $mapping = $kit->mapping('article', Recipe::class, ['headline' => ['source' => 'text'], 'author' => ['source' => 'text']], [
      'en' => ['headline' => 'Our recipe %object.name%', 'author' => 'Ann'],
      'fr' => ['headline' => 'Notre recette %object.name%'],
    ]);
    $kit->seo->doctrine->clear();

    $saved = $kit->mappings->getRepository()?->find($mapping->getId());
    self::assertInstanceOf(JsonLdMapping::class, $saved);
    self::assertSame(['en', 'fr'], $saved->getLanguages());
    $english = MappingRow::fromEntity($saved, 'en');
    $french = MappingRow::fromEntity($saved, 'fr');
    self::assertEquals(new PropertyValue(ValueSource::Text, null, 'Our recipe %object.name%'), $english->getValue('headline'));
    self::assertEquals(new PropertyValue(ValueSource::Text, null, 'Notre recette %object.name%'), $french->getValue('headline'));
    self::assertSame('Ann', $english->getValue('author')?->text);
    self::assertNull($french->getValue('author')?->text, 'A text not translated: no value (never the text of another language).');
    self::assertNull(MappingRow::fromEntity($saved, 'de')->getValue('headline')?->text, 'No translation in the language.');

    $saved->setCurrentLanguage('fr');
    self::assertSame('Notre recette %object.name%', $saved->getText('headline'));
    self::assertNull($saved->getText('author'), 'The form in French never shows the English text.');
    $saved->setCurrentLanguage('en');
    self::assertSame('Ann', $saved->getText('author'));
    $saved->setCurrentLanguage('de');
    self::assertNull($saved->getText('headline'), 'No translation in the current language: no text (never the referent).');
    $saved->setText('headline', null);
    self::assertSame(['en', 'fr'], $saved->getLanguages(), 'An empty text creates no translation.');
    $saved->setText('headline', 'Unser Rezept');
    self::assertSame('Unser Rezept', $saved->getText('headline'));
    self::assertSame('Our recipe %object.name%', $this->translate($saved, 'en')->getText('headline'), 'The other languages are kept.');
  }

  /**
   * The target of a mapping, saved: a type of page by default, the site, a type of page with or without pages chosen,
   * a URL (its class and its page given by the URL, the URL chosen after the creation); a URL removed keeps the target
   * (a URL to choose, never a type of page).
   */
  public function testTheTargetOfAMapping(): void
  {
    $kit = new JsonLdKit(['languages' => ['en', 'fr']]);
    $recipe = $kit->recipe('Pancakes');
    $french = $kit->seo->url($recipe, $kit->seo->context('fr'));
    self::assertNotNull($french);

    self::assertSame(JsonLdMappingTarget::ObjectClass, new JsonLdMapping()->getTarget(), 'A new mapping: a type of page.');
    $site = $kit->mapping('website', null);
    $class = $kit->mapping('article', Recipe::class);
    $pages = $kit->mapping('faq_page', Recipe::class, objectIds: [$recipe->getId()]);
    $url = $kit->mapping('recipe', null, [], [], $french);
    self::assertSame(['site', 'class', 'url'], array_column(JsonLdMappingTarget::cases(), 'value'), 'No target "object": a type of page with pages chosen.');
    self::assertSame('choices.jsonLdTarget.site', JsonLdMappingTarget::Site->label());
    self::assertSame('choices.jsonLdTarget.class', JsonLdMappingTarget::ObjectClass->label());
    self::assertSame('choices.jsonLdTarget.url', JsonLdMappingTarget::Url->label());
    self::assertSame(Recipe::class, $url->getObjectClass(), 'The class of the URL.');
    self::assertSame([$recipe->getId()], $url->getObjectIds(), 'The page of the URL.');
    $kit->seo->doctrine->clear();

    $repository = $kit->mappings->getRepository();
    self::assertNotNull($repository);
    $read = static function (JsonLdMapping $mapping) use ($repository): JsonLdMapping {
      $saved = $repository->find($mapping->getId());
      self::assertInstanceOf(JsonLdMapping::class, $saved);

      return $saved;
    };
    self::assertSame(JsonLdMappingTarget::Site, $read($site)->getTarget());
    self::assertNull($read($site)->getObjectClass());
    self::assertSame([], $read($site)->getObjectIds());
    self::assertSame(JsonLdMappingTarget::ObjectClass, $read($class)->getTarget());
    self::assertSame([], $read($class)->getObjectIds(), 'No page chosen: every page of the type.');
    self::assertSame(JsonLdMappingTarget::ObjectClass, $read($pages)->getTarget());
    self::assertSame([$recipe->getId()], $read($pages)->getObjectIds());
    $savedUrl = $read($url);
    self::assertSame(JsonLdMappingTarget::Url, $savedUrl->getTarget());
    self::assertSame($french->getId(), $savedUrl->getUrlParameter()?->getId());
    $savedUrl->setUrlParameter(null);
    self::assertSame(JsonLdMappingTarget::Url, $savedUrl->getTarget(), 'Without URL: still a URL (to choose).');
    self::assertSame(Recipe::class, $savedUrl->getObjectClass(), 'The class is kept.');
    self::assertSame([$recipe->getId()], $savedUrl->getObjectIds(), 'The page is kept.');
  }

  /**
   * The pages chosen, by the entity manager: the pages no longer chosen removed from the database (orphans), the new
   * ones created, the others kept (same rows); empty identifiers and doubles ignored.
   */
  public function testThePagesChosen(): void
  {
    $kit = new JsonLdKit();
    $mapping = $kit->mapping('article', Recipe::class, objectIds: ['a', 'b', '', 'b']);
    self::assertSame(['a', 'b'], $mapping->getObjectIds());
    $kept = $mapping->getObjects()->filter(static fn (JsonLdMappingObjectInterface $object): bool => 'b' === $object->getObjectId())->first();
    self::assertInstanceOf(JsonLdMappingObject::class, $kept);
    self::assertSame($mapping, $kept->getMapping());
    self::assertSame('b', (string) $kept);

    $kit->mappings->setObjectIds($mapping, ['b', 'c']);
    $kit->mappings->update($mapping);
    $kit->seo->doctrine->clear();

    $saved = $kit->mappings->getRepository()?->find($mapping->getId());
    self::assertInstanceOf(JsonLdMapping::class, $saved);
    self::assertEqualsCanonicalizing(['b', 'c'], $saved->getObjectIds());
    $ids = [];
    foreach ($saved->getObjects() as $object)
    {
      $ids[$object->getObjectId()] = $object->getId();
    }
    self::assertSame($kept->getId(), $ids['b'] ?? null, 'A page still chosen keeps its row.');
    self::assertSame(2, $kit->seo->doctrine->getRepository(JsonLdMappingObject::class)->count([]), 'The page no longer chosen is removed.');

    $kit->mappings->setObjectIds($saved, []);
    $kit->mappings->update($saved);
    $kit->seo->doctrine->clear();
    self::assertSame(0, $kit->seo->doctrine->getRepository(JsonLdMappingObject::class)->count([]), 'No page chosen: every page of the type.');
  }

  /**
   * addObject() and removeObject() keep the two sides of the relation; a mapping removed removes its pages chosen.
   */
  public function testThePagesChosenFollowTheirMapping(): void
  {
    $mapping = new JsonLdMapping();
    $object = new JsonLdMappingObject()->setObjectId('a');
    $mapping->addObject($object)->addObject($object);
    self::assertCount(1, $mapping->getObjects(), 'A page added twice is one page.');
    self::assertSame($mapping, $object->getMapping());
    $mapping->removeObject($object);
    self::assertCount(0, $mapping->getObjects());
    self::assertNull($object->getMapping());

    $kit = new JsonLdKit();
    $saved = $kit->mapping('article', Recipe::class, objectIds: ['a', 'b']);
    $kit->mappings->delete($saved);
    $kit->seo->doctrine->clear();
    self::assertSame(0, $kit->seo->doctrine->getRepository(JsonLdMappingObject::class)->count([]));
  }

  /**
   * The pages chosen need the entity of the application (austral.entity.json_ld_mapping_object.class).
   */
  public function testThePagesChosenNeedTheEntityOfTheApplication(): void
  {
    $kit = new JsonLdKit();
    $manager = new JsonLdMappingEntityManager($kit->seo->doctrine, $kit->seo->dispatcher, JsonLdMapping::class, null, 'en');
    $mapping = new JsonLdMapping();

    $manager->setObjectIds($mapping, []);
    self::assertSame([], $mapping->getObjectIds(), 'Nothing to create: no entity needed.');
    $this->expectException(\LogicException::class);
    $manager->setObjectIds($mapping, ['a']);
  }

  /**
   * A copy ("Duplicate") has its own pages chosen (new rows, same pages), never the rows of its source.
   */
  public function testTheCopyHasItsOwnPagesChosen(): void
  {
    $kit = new JsonLdKit();
    $source = $kit->mapping('article', Recipe::class, objectIds: ['a', 'b']);
    $copy = clone $source;

    self::assertSame($source->getObjectIds(), $copy->getObjectIds());
    foreach ($copy->getObjects() as $object)
    {
      self::assertSame($copy, $object->getMapping());
      self::assertFalse($source->getObjects()->contains($object));
      foreach ($source->getObjects() as $sourceObject)
      {
        self::assertNotSame($sourceObject->getId(), $object->getId());
      }
    }
    $copy->setId('copy');
    $kit->mappings->update($copy);
    $kit->seo->doctrine->clear();
    self::assertSame(4, $kit->seo->doctrine->getRepository(JsonLdMappingObject::class)->count([]));
    $saved = $kit->mappings->getRepository()?->find($source->getId());
    self::assertInstanceOf(JsonLdMapping::class, $saved);
    self::assertSame(['a', 'b'], $saved->getObjectIds());
  }

  /**
   * The JSON of the values: the sub-type kept under "@type" but never given as a property, a value of "@type" never
   * written by setPropertyValue(); setPropertyValues() keeps the sub-type.
   */
  public function testTheValuesAndTheSubType(): void
  {
    $mapping = new JsonLdMapping();
    // @phpstan-ignore argument.type (an invalid value, as read from the database)
    $mapping->setSubType('NewsArticle')->setPropertyValues(['headline' => ['source' => 'variable', 'variable' => 'object.name'], 'invalid' => 'not an array']);

    self::assertSame('NewsArticle', $mapping->getSubType());
    self::assertSame(['headline' => ['source' => 'variable', 'variable' => 'object.name']], $mapping->getPropertyValues());
    $mapping->setPropertyValue(JsonLdMappingInterface::SUB_TYPE_KEY, ['source' => 'text']);
    self::assertSame('NewsArticle', $mapping->getSubType());
    $mapping->setPropertyValue('headline', null)->setPropertyValue('author', ['source' => 'text']);
    self::assertSame(['author' => ['source' => 'text']], $mapping->getPropertyValues());
    self::assertNull($mapping->getPropertyValue('headline'));
    $mapping->setSubType('');
    self::assertNull($mapping->getSubType());

    $mapping->setObjectClass('\\'.Recipe::class)->setDomainId('')->setListSource([]);
    self::assertSame(Recipe::class, $mapping->getObjectClass());
    self::assertNull($mapping->getDomainId());
    self::assertNull($mapping->getListSource());
  }

  /**
   * Saved and read again: the columns JSON, the translations created by the entity manager in the language asked.
   */
  public function testTheMappingIsSavedWithItsTranslation(): void
  {
    $kit = new JsonLdKit();
    $mapping = $kit->mappings->createByLanguage('fr');
    self::assertInstanceOf(JsonLdMapping::class, $mapping);
    self::assertInstanceOf(JsonLdMappingTranslate::class, $mapping->getTranslateCurrent());
    self::assertSame('fr', $mapping->getTranslateCurrent()->getLanguage());
    $mapping->setTypeKey('event')->setObjectClass(Recipe::class)->setSubType('FoodEvent')->setPropertyValues(['location.name' => ['source' => 'text']])->setText('location.name', 'Mairie')->setPosition(3);
    $kit->mappings->update($mapping);
    $kit->seo->doctrine->clear();

    $saved = $kit->mappings->selectByObjectClass(Recipe::class)[0] ?? null;
    self::assertInstanceOf(JsonLdMapping::class, $saved);
    self::assertSame('event', $saved->getTypeKey());
    self::assertSame('FoodEvent', $saved->getSubType());
    self::assertSame(3, $saved->getPosition());
    self::assertTrue($saved->getIsEnabled());
    self::assertSame(['location.name' => ['source' => 'text']], $saved->getPropertyValues());
    self::assertSame(['location.name' => 'Mairie'], $this->translate($saved, 'fr')->getTexts());
    self::assertSame('event', (string) $saved);
  }

  /**
   * translate
   * The translation of a mapping in a language.
   *
   * @param JsonLdMapping $mapping
   * @param string        $language
   *
   * @return JsonLdMappingTranslate
   */
  private function translate(JsonLdMapping $mapping, string $language): JsonLdMappingTranslate
  {
    $translate = $mapping->getTranslateByLanguage($language);
    self::assertInstanceOf(JsonLdMappingTranslate::class, $translate);

    return $translate;
  }
}

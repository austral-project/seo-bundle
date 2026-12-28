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

namespace Austral\SeoBundle\Tests\Bridge\Admin;

use Austral\FormBundle\Layout\Group;
use Austral\FormBundle\Mapper\FormMapper;
use Austral\SeoBundle\Bridge\Admin\JsonLdMappingFields;
use Austral\SeoBundle\JsonLd\Catalog\JsonLdTypeInterface;
use Austral\SeoBundle\JsonLd\Mapping\ListSource;
use Austral\SeoBundle\JsonLd\Mapping\OrderDirection;
use Austral\SeoBundle\Tests\Fixtures\Entity\JsonLdMapping;
use Austral\SeoBundle\Tests\Fixtures\Entity\News;
use Austral\SeoBundle\Tests\Fixtures\Entity\Page;
use Austral\SeoBundle\Tests\Fixtures\Entity\UrlParameter;
use Austral\SeoBundle\Tests\Fixtures\JsonLd\Entity\Chef;
use Austral\SeoBundle\Tests\Fixtures\JsonLd\Entity\Recipe;
use Austral\SeoBundle\Tests\Fixtures\JsonLd\Entity\RecipeStep;
use Austral\SeoBundle\Tests\Fixtures\JsonLdKit;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\IdentityTranslator;
use Symfony\Component\Translation\Loader\YamlFileLoader;
use Symfony\Component\Translation\Translator;
use Symfony\Component\Yaml\Yaml;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The choices of the module "Structured data": the types suggested for a type of page first (its #[JsonLd], then the
 * types whose required properties without default can be filled by a variable of the object), then the whole catalog
 * by group; a type disabled in the configuration is not proposed.
 */
#[CoversClass(JsonLdMappingFields::class)]
final class JsonLdMappingFieldsTest extends TestCase
{
  public function testTheTypesSuggestedForATypeOfPage(): void
  {
    $fields = $this->fields(new JsonLdKit());

    $suggested = array_keys($fields->suggestedTypes(Recipe::class));
    self::assertSame('recipe', $suggested[0], 'The type of its #[JsonLd] first.');
    self::assertContains('event', $suggested, 'startDate (a date of the object) and location.name (a text).');
    self::assertContains('faq_page', $suggested, 'mainEntity: a collection of the object.');
    self::assertNotContains('person', $suggested, 'Its only required property has a default (%page.name%).');
    self::assertNotContains('website', $suggested);
    self::assertNotContains('breadcrumb_list', $suggested, 'Automatic.');
    self::assertSame([], $fields->suggestedTypes(null));
    self::assertSame([], $fields->suggestedTypes('App\\Unknown'));
    self::assertNotContains('faq_page', array_keys($fields->suggestedTypes(Page::class)), 'No collection on a page.');
  }

  /**
   * The select of the types: the suggested group, then the groups of the catalog without the suggested types; a type
   * disabled in the configuration is in no group.
   */
  public function testTheChoicesOfTheTypes(): void
  {
    $fields = $this->fields(new JsonLdKit(['json_ld' => ['types' => ['how_to' => false]]]));

    $choices = $fields->typeChoices(Recipe::class);
    self::assertSame('json_ld.groups.suggested', array_key_first($choices));
    self::assertSame(['json_ld.groups.google', 'json_ld.groups.base'], \array_slice(array_keys($choices), 1, 2), 'Then the groups of the catalog in their order (a group whose types are all suggested is not shown).');
    self::assertSame('recipe', reset($choices['json_ld.groups.suggested']));
    $all = array_merge(...array_values(array_map(static fn (array $group): array => array_values($group), $choices)));
    self::assertCount(34, $all);
    self::assertSame($all, array_unique($all), 'A type once.');
    self::assertNotContains('how_to', $all);
    self::assertNotContains('recipe', $choices['json_ld.groups.google']);

    $withoutClass = $fields->typeChoices(null);
    self::assertArrayNotHasKey('json_ld.groups.suggested', $withoutClass);
    self::assertCount(34, array_merge(...array_values(array_map(static fn (array $group): array => array_values($group), $withoutClass))));
  }

  /**
   * The types of page: the classes with a URL, by their key of internal link (or their short name).
   */
  public function testTheTypesOfPage(): void
  {
    $fields = $this->fields(new JsonLdKit());

    $choices = $fields->classChoices();
    self::assertSame(News::class, $choices['Actuality'] ?? null);
    self::assertSame(Recipe::class, $choices['Recipe'] ?? null);
    self::assertSame('Page', $fields->classLabel(Page::class));
    self::assertSame('', $fields->classLabel(null));
  }

  /**
   * The labels, translated (json_ld.labels.*): the template of a variable, the relation of a field, a star on a
   * required property.
   */
  public function testTheLabels(): void
  {
    $kit = new JsonLdKit();
    $translator = new Translator('en');
    $translator->addLoader('yaml', new YamlFileLoader());
    $translator->addResource('yaml', \dirname(__DIR__, 3).'/translations/austral.en.yaml', 'en', 'austral');
    $fields = $this->fields($kit, $translator);
    $variables = $kit->catalog->getVariables(Recipe::class);
    $type = $kit->type('event');
    self::assertInstanceOf(JsonLdTypeInterface::class, $type);

    self::assertSame('fields.name.entitled (%object.name%)', $fields->variableLabel($variables['object.name']));
    self::assertSame('fields.chef.entitled › fields.name.entitled (%object.chef.name%)', $fields->variableLabel($variables['object.chef.name']));
    self::assertStringEndsWith(' *', $fields->propertyLabel($type->getProperty('startDate') ?? self::fail()));
    self::assertStringEndsNotWith(' *', $fields->propertyLabel($type->getProperty('endDate') ?? self::fail()));
    self::assertSame($translator->trans('json_ld.properties.endDate', [], 'austral'), $fields->propertyLabel($type->getProperty('endDate')));
  }

  /**
   * The objects of the filter "Page" of the list of the module, keyed by their value "class#identifier" (value =>
   * label): one choice by object (all its languages), the label without the identifier; two objects of the same name
   * are two choices, their labels with the identifier; the object asked always kept.
   */
  public function testTheChoicesOfTheObjects(): void
  {
    $kit = new JsonLdKit(['languages' => ['en', 'fr']]);
    $fields = $this->fields($kit, $this->translator());
    $recipe = $kit->recipe('Pancakes');
    self::assertNotNull($kit->seo->url($recipe, $kit->seo->context('fr')));

    $choices = $fields->objectChoices();
    $value = $fields->objectValue(Recipe::class, $recipe->getId());
    self::assertSame(Recipe::class.JsonLdMappingFields::OBJECT_SEPARATOR.$recipe->getId(), $value);
    self::assertSame([$value], array_keys($choices), 'One choice for the object, whatever its languages.');
    self::assertSame('Recipe - Pancakes', $choices[$value], 'The label without the identifier.');

    $choices = $fields->objectChoices(Recipe::class, 'removed-id');
    self::assertArrayHasKey($fields->objectValue(Recipe::class, 'removed-id'), $choices, 'The object of the mapping is kept, even without URL.');

    // Two objects with the same name: two choices, two labels
    $twin = $kit->recipe('Pancakes');
    $twinValue = $fields->objectValue(Recipe::class, $twin->getId());
    $choices = $fields->objectChoices();
    self::assertArrayHasKey($value, $choices, 'The first "Pancakes".');
    self::assertArrayHasKey($twinValue, $choices, 'The second "Pancakes".');
    self::assertNotSame($choices[$value], $choices[$twinValue]);
    self::assertSame('Recipe - Pancakes ('.$recipe->getId().')', $choices[$value], 'A homonym: the label with the identifier.');
    self::assertSame('Recipe - Pancakes ('.$twin->getId().')', $choices[$twinValue]);
  }

  /**
   * The pages of a type of page (the pages chosen of a mapping, the page of a URL), keyed by their identifier
   * (identifier => label): one choice by object with a URL (all its languages), the identifier added to the label of
   * homonyms only, the objects of another class never proposed; the pages of the mapping always kept (without URL: their identifier as
   * label); existingObjectIds() keeps the objects of the class with a URL only.
   */
  public function testTheChoicesOfThePagesOfAType(): void
  {
    $kit = new JsonLdKit(['languages' => ['en', 'fr']]);
    $fields = $this->fields($kit, $this->translator());
    $pancakes = $kit->recipe('Pancakes');
    $twin = $kit->recipe('Pancakes');
    $page = $kit->seo->page('About');
    $kit->seo->save();
    self::assertNotNull($kit->seo->url($pancakes, $kit->seo->context('fr')));

    $choices = $fields->classObjectChoices(Recipe::class);
    self::assertEqualsCanonicalizing([$pancakes->getId(), $twin->getId()], array_keys($choices), 'One choice by object, whatever its languages; never a page of another type.');
    self::assertSame('Pancakes ('.$pancakes->getId().')', $choices[$pancakes->getId()], 'A homonym: the label with the identifier.');
    self::assertNotSame($choices[$pancakes->getId()], $choices[$twin->getId()], 'Two objects of the same name: two labels.');
    self::assertSame([$page->getId() => 'About'], $fields->classObjectChoices(Page::class), 'Without homonym: the label without the identifier.');

    $choices = $fields->classObjectChoices(Recipe::class, [$pancakes->getId(), 'removed-id', '']);
    self::assertSame('removed-id', $choices['removed-id'] ?? null, 'A page of the mapping without URL: its identifier.');
    self::assertCount(3, $choices);

    self::assertEqualsCanonicalizing([$pancakes->getId(), $twin->getId()], $fields->existingObjectIds(Recipe::class, [$pancakes->getId(), $twin->getId(), 'removed-id', $page->getId()]));
    self::assertSame([], $fields->existingObjectIds(Recipe::class, []));
    self::assertSame([], $fields->existingObjectIds(Page::class, [$pancakes->getId()]), 'A page of another type.');
  }

  /**
   * The selects of the objects and of the pages of a type are limited (CHOICES_LIMIT), the objects of the mapping are
   * added after the limit.
   */
  public function testTheChoicesOfTheObjectsAreLimited(): void
  {
    $kit = new JsonLdKit();
    $fields = $this->fields($kit, $this->translator());
    for ($index = 0; $index <= JsonLdMappingFields::CHOICES_LIMIT; ++$index)
    {
      $kit->seo->doctrine->persist(new Recipe(\sprintf('Recipe %04d', $index)));
    }
    $kit->seo->save();
    $last = $kit->seo->doctrine->getRepository(Recipe::class)->findOneBy(['name' => \sprintf('Recipe %04d', JsonLdMappingFields::CHOICES_LIMIT)]);
    self::assertInstanceOf(Recipe::class, $last);
    $lastValue = $fields->objectValue(Recipe::class, $last->getId());

    self::assertCount(JsonLdMappingFields::CHOICES_LIMIT, $fields->objectChoices());
    self::assertArrayNotHasKey($lastValue, $fields->objectChoices());
    $choices = $fields->objectChoices(Recipe::class, $last->getId());
    self::assertCount(JsonLdMappingFields::CHOICES_LIMIT + 1, $choices);
    self::assertArrayHasKey($lastValue, $choices);

    self::assertCount(JsonLdMappingFields::CHOICES_LIMIT, $fields->classObjectChoices(Recipe::class));
    self::assertArrayNotHasKey($last->getId(), $fields->classObjectChoices(Recipe::class));
    $choices = $fields->classObjectChoices(Recipe::class, [$last->getId()]);
    self::assertCount(JsonLdMappingFields::CHOICES_LIMIT + 1, $choices);
    self::assertArrayHasKey($last->getId(), $choices);
  }

  /**
   * The value of an object read back: a class with URLs (a type of page) and an identifier; anything else is null.
   */
  public function testTheValueOfAnObjectIsParsed(): void
  {
    $fields = $this->fields(new JsonLdKit());

    self::assertSame([Recipe::class, '42'], $fields->parseObjectValue(Recipe::class.'#42'));
    self::assertSame([Recipe::class, 'a#b'], $fields->parseObjectValue(Recipe::class.'#a#b'), 'The identifier after the first separator.');
    self::assertNull($fields->parseObjectValue(Recipe::class.'#'), 'No identifier.');
    self::assertNull($fields->parseObjectValue(Recipe::class), 'No separator.');
    self::assertNull($fields->parseObjectValue(''));
    self::assertNull($fields->parseObjectValue(RecipeStep::class.'#1'), 'A class without URL.');
    self::assertNull($fields->parseObjectValue('App\\Unknown#1'));
  }

  /**
   * The value of an existing object: parseObjectValue() first (an invalid value is null without any query), then the
   * object must have at least one URL (one query): unknown or deleted, it is null.
   */
  public function testTheValueOfAnExistingObjectIsParsed(): void
  {
    $kit = new JsonLdKit();
    $fields = $this->fields($kit);
    $recipe = $kit->recipe('Pancakes');
    $id = (string) $recipe->getId();
    self::assertNotNull($kit->seo->url($recipe), 'The recipe has a URL.');
    $count = static fn (): int => \count(array_filter($kit->seo->queries->selects(), static fn (string $sql): bool => str_contains($sql, 'austral_seo_url_parameter')));
    $kit->seo->queries->clear();

    foreach (['', Recipe::class, Recipe::class.'#', RecipeStep::class.'#'.$id, 'App\\Unknown#'.$id] as $invalid)
    {
      self::assertNull($fields->parseExistingObjectValue($invalid), $invalid);
    }
    self::assertSame(0, $count(), 'An invalid value: no query.');

    self::assertSame([Recipe::class, $id], $fields->parseExistingObjectValue(Recipe::class.'#'.$id), 'An object with a URL.');
    self::assertSame(1, $count(), 'One query.');
    self::assertNull($fields->parseExistingObjectValue(Recipe::class.'#999999'), 'An unknown object.');
    self::assertNull($fields->parseExistingObjectValue(Recipe::class.'#'.$id.'#1'), 'An identifier that is not the one of the object.');
    self::assertSame(3, $count());
    self::assertSame([Recipe::class, '999999'], $fields->parseObjectValue(Recipe::class.'#999999'), 'parseObjectValue() does not read the database.');

    $kit->seo->doctrine->remove($kit->seo->doctrine->find(Recipe::class, $recipe->getId()) ?? $recipe);
    $kit->seo->save();
    $kit->seo->doctrine->clear();
    self::assertNull($fields->parseExistingObjectValue(Recipe::class.'#'.$id), 'A deleted object (its URLs deleted with it).');
  }

  /**
   * The Callback of the values of the filter by a relation (defense in depth: the select already refuses a value out
   * of its choices): every value must be an object of the target of the relation; a relation out of the closed list,
   * an unknown value or an identifier that cannot be one is refused. Its message exists in en and fr.
   */
  public function testTheValuesOfTheFilterMustExist(): void
  {
    $kit = new JsonLdKit();
    $fields = $this->fields($kit);
    $chef = new Chef('Ann');
    $kit->seo->doctrine->persist($chef);
    $kit->seo->save();
    $exist = new \ReflectionMethod($fields, 'filterValuesExist');
    $source = static fn (?string $field, array $values): ListSource => new ListSource(Recipe::class, null, OrderDirection::Desc, 10, $field, $values);

    self::assertTrue($exist->invoke($fields, null), 'No source.');
    self::assertTrue($exist->invoke($fields, $source('chef', [])), 'No value.');
    self::assertTrue($exist->invoke($fields, $source('chef', [(string) $chef->getId()])));
    self::assertTrue($exist->invoke($fields, $source('chef', [(string) $chef->getId(), (string) $chef->getId()])), 'A value twice.');
    self::assertFalse($exist->invoke($fields, $source('chef', [(string) $chef->getId(), '999999'])), 'An unknown value.');
    self::assertFalse($exist->invoke($fields, $source('owner', [(string) $chef->getId()])), 'A relation out of the closed list.');
    self::assertFalse($exist->invoke($fields, $source('name', ['Ann'])), 'Not a relation.');

    foreach (['en', 'fr'] as $language)
    {
      $messages = Yaml::parseFile(\dirname(__DIR__, 3)."/translations/validators.{$language}.yaml");
      self::assertNotEmpty($messages['austral_seo']['json_ld']['filter_value_unknown'] ?? null, $language);
      self::assertSame('austral_seo.json_ld.filter_value_unknown', JsonLdMappingFields::MESSAGE_FILTER_VALUE_UNKNOWN);
    }
  }

  /**
   * The class of the items of the lists of a mapping (the collection chosen for a list of nodes or of values), the
   * label of a type.
   */
  public function testTheClassesOfTheItemsAndTheLabelOfAType(): void
  {
    $kit = new JsonLdKit();
    $fields = $this->fields($kit);
    $row = $kit->mappingResolver->attributeRows(Recipe::class)['recipe'];

    self::assertSame(['recipeInstructions' => RecipeStep::class], $fields->itemClasses($kit->type('recipe'), $row, Recipe::class));
    self::assertSame([], $fields->itemClasses($kit->type('recipe'), $row, null), 'Without class: no collection.');
    self::assertSame('json_ld.types.recipe', $fields->typeLabel('recipe'));
    self::assertSame('unknown_type', $fields->typeLabel('unknown_type'));
  }

  /**
   * A list whose source is a collection: its source, then a group by sub-property, one under the other. Side by side,
   * their fields overlap. A property without collection keeps its fields in a row.
   */
  public function testTheSubPropertiesOfAListAreOneUnderTheOther(): void
  {
    $kit = new JsonLdKit();
    $type = $kit->type('recipe');
    self::assertInstanceOf(JsonLdTypeInterface::class, $type);
    $mapping = new JsonLdMapping();
    $mapping->setTypeKey('recipe')->setObjectClass(Recipe::class)->setPropertyValues(['recipeInstructions' => ['source' => 'variable', 'variable' => 'object.steps']]);
    $container = new FormMapper()->addFieldset('properties');

    $this->fields($kit)->propertyGroups($container, $type, $mapping, Recipe::class);

    $list = $container->addGroup('jsonLd_recipeInstructions');
    self::assertSame(Group::DIRECTION_COLUMN, $list->getDirection());
    self::assertNull($list->getStyle());
    $groups = $list->getChildNodes();
    self::assertGreaterThan(1, \count($groups));
    self::assertCount(\count($list->getChildren()), $groups, 'Only groups: no field beside them.');
    foreach ($groups as $group)
    {
      self::assertInstanceOf(Group::class, $group);
      self::assertSame(Group::DIRECTION_ROW, $group->getDirection());
      self::assertSame(Group::STYLE_CARD, $group->getStyle());
    }
    self::assertContains('jsonLdSource_recipeInstructions', reset($groups)->getFieldNames());

    $name = $container->addGroup('jsonLd_name');
    self::assertSame(Group::DIRECTION_ROW, $name->getDirection());
    self::assertContains('jsonLdSource_name', $name->getFieldNames());
  }

  /**
   * The translator of the admin with the translations of the bundle (domain austral) in English.
   */
  private function translator(): TranslatorInterface
  {
    $translator = new Translator('en');
    $translator->addLoader('yaml', new YamlFileLoader());
    $translator->addResource('yaml', \dirname(__DIR__, 3).'/translations/austral.en.yaml', 'en', 'austral');

    return $translator;
  }

  private function fields(JsonLdKit $kit, ?TranslatorInterface $translator = null): JsonLdMappingFields
  {
    return new JsonLdMappingFields($kit->registry, $kit->catalog, $kit->mappingResolver, $kit->seo->registry, $translator ?? new IdentityTranslator(), $kit->itemListLoader, $kit->seo->doctrine, UrlParameter::class);
  }
}

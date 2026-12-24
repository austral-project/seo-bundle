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

namespace Austral\SeoBundle\Tests\JsonLd\Variable;

use Austral\Contracts\Enum\PublicationStatus;
use Austral\EntityFileBundle\File\Link\Generator as FileLinkGenerator;
use Austral\SeoBundle\JsonLd\Catalog\PropertyType;
use Austral\SeoBundle\JsonLd\Mapping\ListSource;
use Austral\SeoBundle\JsonLd\Variable\VariableCatalog;
use Austral\SeoBundle\JsonLd\Variable\VariableGroup;
use Austral\SeoBundle\JsonLd\Variable\VariableResolver;
use Austral\SeoBundle\JsonLd\Variable\VariableScope;
use Austral\SeoBundle\Tests\Fixtures\Entity\UrlParameter;
use Austral\SeoBundle\Tests\Fixtures\JsonLd\Entity\Chef;
use Austral\SeoBundle\Tests\Fixtures\JsonLd\Entity\Recipe;
use Austral\SeoBundle\Tests\Fixtures\JsonLd\Entity\RecipeStep;
use Austral\SeoBundle\Tests\Fixtures\JsonLdKit;
use Austral\SeoBundle\Tests\Fixtures\TestSiteVariableProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The values of the variables: read with PropertyAccess on the path of a variable of the closed list only (a field
 * that is not in the list is never read, even when it has a getter), the files by their absolute URL, the variables of
 * the page and of the site; the list of the variables of a type of page and the variables accepted by a property.
 */
#[CoversClass(VariableResolver::class)]
#[CoversClass(VariableCatalog::class)]
#[CoversClass(VariableScope::class)]
final class VariableResolverTest extends TestCase
{
  public function testTheVariablesOfThePage(): void
  {
    $kit = new JsonLdKit([], [new TestSiteVariableProvider([], 'Austral')]);
    $url = $this->recipeUrl($kit);
    $url->setSeoTitle('Best pancakes')->setSeoDescription('  How to make them.  ');
    $scope = $kit->scope($url);

    self::assertSame('https://www.site.test/pancakes', $kit->resolver->value('page.url', $scope));
    self::assertSame('Best pancakes', $kit->resolver->value('page.title', $scope));
    self::assertSame('How to make them.', $kit->resolver->value('page.description', $scope));
    self::assertSame('Pancakes', $kit->resolver->value('page.name', $scope));
    self::assertSame('en', $kit->resolver->value('page.language', $scope));
    self::assertSame('https://www.site.test/', $kit->resolver->value('page.homepageUrl', $scope));
    self::assertNull($kit->resolver->value('page.image', $scope), 'No social image.');
    self::assertSame('Austral', $kit->resolver->value('site.name', $scope));

    $url->setSeoTitle(null);
    self::assertSame('Pancakes', $kit->resolver->value('page.title', $kit->scope($url)), 'The name of the page without title.');
  }

  /**
   * The fields of the object, of its relation (null when the relation is empty, no error) and its collection.
   */
  public function testTheVariablesOfTheObject(): void
  {
    $kit = new JsonLdKit();
    $url = $this->recipeUrl($kit, static function (Recipe $recipe, JsonLdKit $kit): void {
      $chef = new Chef('Ann', 'chef-secret');
      $kit->seo->doctrine->persist($chef);
      $recipe->setChef($chef)->setRating(4.5)->setIsFree(false)->setPublishedAt(new \DateTimeImmutable('2026-12-01 10:00:00'));
    });
    $scope = $kit->scope($url);

    self::assertSame('Pancakes', $kit->resolver->value('object.name', $scope));
    self::assertSame(4.5, $kit->resolver->value('object.rating', $scope));
    self::assertFalse($kit->resolver->value('object.isFree', $scope));
    self::assertSame('Ann', $kit->resolver->value('object.chef.name', $scope));
    self::assertSame('2026-12-01T10:00:00+00:00', $kit->resolver->text('object.publishedAt', $scope));
    self::assertSame('false', $kit->resolver->text('object.isFree', $scope));
    $steps = $kit->resolver->value('object.steps', $scope);
    self::assertIsArray($steps);
    self::assertCount(2, $steps);
    self::assertContainsOnlyInstancesOf(RecipeStep::class, $steps);
    self::assertSame('Mix', $kit->resolver->value('item.text', $scope->withItem($steps[0], RecipeStep::class)));
    self::assertSame('Pancakes', $kit->resolver->value('item.recipe.name', $scope->withItem($steps[0], RecipeStep::class)));
    self::assertNull($kit->resolver->value('item.text', $scope), 'No element outside of a list.');

    $without = $kit->scope($this->recipeUrl($kit, null, 'Waffles'));
    self::assertNull($kit->resolver->value('object.chef.name', $without), 'No chef: no value, no error.');
    self::assertNull($kit->resolver->value('object.name', new VariableScope($kit->page(null))), 'No object.');
  }

  /**
   * Security: only the paths of the closed list are read. A field with a getter that is not in the list, a secret, a
   * relation of a relation or a name that is not a variable give nothing, even when PropertyAccess could read them.
   */
  public function testAFieldOutsideOfTheListIsNeverRead(): void
  {
    $kit = new JsonLdKit();
    $url = $this->recipeUrl($kit, static function (Recipe $recipe, JsonLdKit $kit): void {
      $chef = new Chef('Ann', 'chef-secret');
      $kit->seo->doctrine->persist($chef);
      $recipe->setChef($chef)->setApiToken('api-token')->setPasswordHash('hash');
    });
    $scope = $kit->scope($url);

    foreach (['object.internalCode', 'object.apiToken', 'object.passwordHash', 'object.id', 'object.chef.secretKey', 'object.chef.id', 'object.chef.recipes', 'object.steps.0.text', 'object.chef.favorite.name', 'object', 'object.', 'object.Name', 'site.secret', 'page.secret', 'item.text', 'urlParameter.keywords'] as $name)
    {
      self::assertNull($kit->resolver->value($name, $scope), $name);
      self::assertNull($kit->resolver->text($name, $scope), $name);
    }
    $text = $kit->parser->render('%object.apiToken%|%object.internalCode%|%object.chef.secretKey%|%object.name%', fn (string $name): ?string => $kit->resolver->text($name, $scope));
    self::assertSame('|||Pancakes', $text);
  }

  /**
   * A collection is read with a limit of 100 elements (a Doctrine collection with a Criteria: never hydrated
   * entirely).
   */
  public function testACollectionIsLimited(): void
  {
    $kit = new JsonLdKit();
    $url = $this->recipeUrl($kit, static function (Recipe $recipe): void {
      for ($index = 2; $index < 130; ++$index)
      {
        $recipe->addStep("Step {$index}");
      }
    });
    $kit->seo->queries->clear();

    $steps = $kit->resolver->value('object.steps', $kit->scope($url));

    self::assertIsArray($steps);
    self::assertCount(ListSource::MAX_LIMIT, $steps);
    $select = array_values(array_filter($kit->seo->queries->selects(), static fn (string $sql): bool => str_contains($sql, 'test_json_ld_recipe_step')));
    self::assertNotSame([], $select);
    self::assertStringContainsString('LIMIT 100', $select[\count($select) - 1], 'The limit in the query.');
  }

  /**
   * The elements of a list and the related objects that have a URL are read only when it is published and public in
   * the context of the page: a draft or a protected page is left out.
   */
  public function testTheObjectsNotPublishedAreNotRead(): void
  {
    $kit = new JsonLdKit();
    $draft = new Recipe('Draft recipe');
    $protected = new Recipe('Protected recipe');
    $published = new Recipe('Published recipe');
    foreach ([$draft, $protected, $published] as $one)
    {
      $kit->seo->doctrine->persist($one);
    }
    $kit->seo->save();
    $draftUrl = $kit->seo->url($draft);
    self::assertNotNull($draftUrl);
    $draftUrl->setStatus(PublicationStatus::Draft);
    $kit->seo->save();
    $kit->seo->protect($protected);
    $url = $this->recipeUrl($kit, static function (Recipe $recipe, JsonLdKit $kit) use ($draft, $protected, $published): void {
      foreach ([$draft, $protected, $published] as $one)
      {
        $managed = $kit->seo->doctrine->find(Recipe::class, $one->getId());
        self::assertInstanceOf(Recipe::class, $managed);
        $recipe->addRelated($managed);
      }
      $recipe->setVariantOf($kit->seo->doctrine->find(Recipe::class, $draft->getId()));
    });
    $kit->seo->index->reset();
    $scope = $kit->scope($url);

    $related = $kit->resolver->value('object.related', $scope);
    self::assertIsArray($related);
    self::assertSame(['Published recipe'], array_map(static fn (Recipe $recipe): string => $recipe->getName(), $related));
    self::assertNull($kit->resolver->value('object.variantOf.name', $scope), 'A related draft is not read.');
  }

  /**
   * A private file of entity-file is never read: neither its URL nor the raw value of its column.
   */
  public function testAPrivateFileIsNeverRead(): void
  {
    $kit = new JsonLdKit();
    $url = $this->recipeUrl($kit, static function (Recipe $recipe): void {
      $recipe->setPrivateDocument('contract-2026.pdf');
    });

    self::assertNull($kit->resolver->value('object.privateDocument', $kit->scope($url)));
  }

  /**
   * A public file: its path given by the link generator of entity-file (an image for a picture) on the host of the
   * context of the page; without generator, nothing; an error of the generator gives nothing.
   */
  public function testAFileGivesItsAbsoluteUrl(): void
  {
    $generator = $this->createMock(FileLinkGenerator::class);
    $generator->expects(self::once())->method('image')
      ->with(self::isInstanceOf(Recipe::class), 'image', 'original', 'resize', null, null, ['urlType' => UrlGeneratorInterface::ABSOLUTE_PATH])
      ->willReturn('/uploads/recipe/pancakes.jpg');
    $kit = new JsonLdKit([], [], null, $generator);
    $url = $this->recipeUrl($kit, static function (Recipe $recipe): void {
      $recipe->setImage('pancakes.jpg');
    });

    self::assertSame('https://www.site.test/uploads/recipe/pancakes.jpg', $kit->resolver->value('object.image', $kit->scope($url)));

    $withoutGenerator = new JsonLdKit();
    self::assertNull($withoutGenerator->resolver->value('object.image', $withoutGenerator->scope($this->recipeUrl($withoutGenerator, static function (Recipe $recipe): void {
      $recipe->setImage('pancakes.jpg');
    }))));

    $failing = $this->createStub(FileLinkGenerator::class);
    $failing->method('image')->willThrowException(new \RuntimeException('No file.'));
    $kit = new JsonLdKit([], [], null, $failing);
    self::assertNull($kit->resolver->value('object.image', $kit->scope($this->recipeUrl($kit))));
  }

  /**
   * The text of a value: a date in ISO 8601, a boolean, a list joined, nothing for an object or an empty value.
   */
  public function testTheTextOfAValue(): void
  {
    $resolver = new JsonLdKit()->resolver;

    self::assertSame('2026-12-23T00:00:00+00:00', $resolver->toText(new \DateTimeImmutable('2026-12-23')));
    self::assertSame('true', $resolver->toText(true));
    self::assertSame('4.5', $resolver->toText(4.5));
    self::assertSame('a, b', $resolver->toText(['a', '', null, 'b']));
    self::assertSame('Ann', $resolver->toText(new Chef('Ann')));
    self::assertNull($resolver->toText(new \stdClass()));
    self::assertNull($resolver->toText(''));
    self::assertNull($resolver->toText(null));
  }

  /**
   * The closed list of a type of page: the page, the object (when the type of page is known), the site, the elements
   * of a list; read once by class.
   */
  public function testTheListOfTheVariables(): void
  {
    $kit = new JsonLdKit([], [new TestSiteVariableProvider()]);

    $withoutObject = $kit->catalog->getVariables();
    self::assertSame(['page.url', 'page.title', 'page.description', 'page.name', 'page.language', 'page.homepageUrl', 'page.image', 'site.name', 'site.url', 'site.logo', 'site.sameAs'], array_keys($withoutObject));
    self::assertSame(VariableGroup::Page, $withoutObject['page.url']->group);
    self::assertSame('json_ld.variables.page.url', $withoutObject['page.url']->label);

    $recipe = $kit->catalog->getVariables(Recipe::class);
    self::assertArrayHasKey('object.name', $recipe);
    self::assertArrayNotHasKey('item.text', $recipe);
    $withItems = $kit->catalog->getVariables(Recipe::class, RecipeStep::class);
    self::assertArrayHasKey('item.text', $withItems);
    self::assertSame($recipe, $kit->catalog->getVariables(Recipe::class), 'Kept by class.');
    self::assertNull($kit->catalog->getVariable('object.apiToken', Recipe::class));
    self::assertNull($kit->catalog->getVariable('object.name'), 'No object without type of page.');
  }

  /**
   * The variables proposed for a property: only those of its type, by group (a date for a date, a picture for an
   * image, a URL or an image for a URL, a collection for a list).
   */
  public function testTheVariablesOfTheTypeOfAProperty(): void
  {
    $kit = new JsonLdKit();
    $variables = $kit->catalog->getVariables(Recipe::class);
    $names = static fn (array $groups): array => array_map(static fn (array $group): array => array_keys($group), $groups);

    self::assertSame(['object' => ['object.publishedAt', 'object.variantOf.publishedAt']], $names($kit->catalog->compatible($variables, PropertyType::Date)));
    self::assertSame(['page' => ['page.image'], 'object' => ['object.image', 'object.variantOf.image'], 'site' => ['site.logo']], $names($kit->catalog->compatible($variables, PropertyType::Image)));
    self::assertSame(['page' => ['page.url', 'page.homepageUrl', 'page.image'], 'object' => ['object.image', 'object.variantOf.image'], 'site' => ['site.url', 'site.logo']], $names($kit->catalog->compatible($variables, PropertyType::Url)));
    self::assertSame(['object' => ['object.rating', 'object.variantOf.rating']], $names($kit->catalog->compatible($variables, PropertyType::Number)));
    self::assertSame(['object' => ['object.isFree', 'object.variantOf.isFree']], $names($kit->catalog->compatible($variables, PropertyType::Boolean)));
    self::assertSame(['object' => ['object.related', 'object.steps']], $names($kit->catalog->compatible($variables, PropertyType::List)));
    self::assertSame(['page' => ['page.url', 'page.homepageUrl'], 'site' => ['site.url', 'site.sameAs']], $names($kit->catalog->compatible($variables, PropertyType::UrlList)));
    self::assertSame(['page.title', 'page.description', 'page.name', 'page.language'], array_keys($kit->catalog->compatible($variables, PropertyType::Person)['page'] ?? []));
  }

  /**
   * A recipe saved with two steps: its URL.
   *
   * @param (\Closure(Recipe, JsonLdKit): void)|null $change
   */
  private function recipeUrl(JsonLdKit $kit, ?\Closure $change = null, string $name = 'Pancakes'): UrlParameter
  {
    $recipe = new Recipe($name);
    $recipe->addStep('Mix')->addStep('Cook');
    if (null !== $change)
    {
      $change($recipe, $kit);
    }
    $kit->seo->doctrine->persist($recipe);
    $kit->seo->save();
    $url = $kit->seo->url($recipe);
    self::assertInstanceOf(UrlParameter::class, $url);

    return $url;
  }
}

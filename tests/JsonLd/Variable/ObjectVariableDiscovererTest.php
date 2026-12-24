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

use Austral\SeoBundle\Event\JsonLdVariablesEvent;
use Austral\SeoBundle\JsonLd\Variable\ObjectVariableDiscoverer;
use Austral\SeoBundle\JsonLd\Variable\Variable;
use Austral\SeoBundle\JsonLd\Variable\VariableGroup;
use Austral\SeoBundle\JsonLd\Variable\VariableType;
use Austral\SeoBundle\Tests\Fixtures\Entity\Product;
use Austral\SeoBundle\Tests\Fixtures\JsonLd\Entity\Chef;
use Austral\SeoBundle\Tests\Fixtures\JsonLd\Entity\Recipe;
use Austral\SeoBundle\Tests\Fixtures\JsonLd\Entity\RecipeStep;
use Austral\SeoBundle\Tests\Fixtures\JsonLdKit;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The variables of an object found in the metadata of Doctrine: its fields of text, date, number and boolean, the
 * fields of its translation, its public files of entity-file (picture: image, other: URL), the fields of its relations
 * on one level, its collections; never an identifier, a secret, a private file nor a relation of a relation. The event
 * austral.seo.json_ld_variables adds or removes variables.
 */
#[CoversClass(ObjectVariableDiscoverer::class)]
#[CoversClass(JsonLdVariablesEvent::class)]
#[CoversClass(Variable::class)]
final class ObjectVariableDiscovererTest extends TestCase
{
  public function testTheVariablesOfAnObjectByType(): void
  {
    $variables = new JsonLdKit()->discoverer->discover(Recipe::class);

    self::assertSame([
      'object.name' => VariableType::Text,
      'object.summary' => VariableType::Text,
      'object.publishedAt' => VariableType::Date,
      'object.rating' => VariableType::Number,
      'object.isFree' => VariableType::Boolean,
      'object.image' => VariableType::Image,
      'object.chef.name' => VariableType::Text,
      'object.chef.postalCode' => VariableType::Text,
      'object.chef.typeKey' => VariableType::Text,
      'object.variantOf.name' => VariableType::Text,
      'object.variantOf.summary' => VariableType::Text,
      'object.variantOf.publishedAt' => VariableType::Date,
      'object.variantOf.rating' => VariableType::Number,
      'object.variantOf.isFree' => VariableType::Boolean,
      'object.variantOf.image' => VariableType::Image,
      'object.related' => VariableType::Collection,
      'object.steps' => VariableType::Collection,
    ], $this->types($variables));

    $name = $variables['object.name'];
    self::assertSame(VariableGroup::Object, $name->group);
    self::assertSame('name', $name->path);
    self::assertSame('fields.name.entitled', $name->label);
    self::assertNull($name->parentLabel);
    self::assertFalse($name->file);
    self::assertSame('%object.name%', $name->getTemplate());
    self::assertTrue($variables['object.image']->file);
    self::assertSame('chef.name', $variables['object.chef.name']->path);
    self::assertSame('fields.chef.entitled', $variables['object.chef.name']->parentLabel);
    self::assertSame(RecipeStep::class, $variables['object.steps']->itemClass);
  }

  /**
   * No identifier, no field named as a secret (password, token, secret, salt, hash, API key, credential), on the
   * object and on its relations; no relation of a relation (only one level).
   */
  public function testNoIdentifierNoSecretNoSecondLevel(): void
  {
    $variables = new JsonLdKit()->discoverer->discover(Recipe::class);

    foreach (['object.id', 'object.apiToken', 'object.passwordHash', 'object.chef.id', 'object.chef.secretKey', 'object.chef.favorite', 'object.chef.favorite.name', 'object.chef.recipes', 'object.internalCode'] as $name)
    {
      self::assertArrayNotHasKey($name, $variables, $name);
    }
    self::assertSame(1, preg_match(ObjectVariableDiscoverer::SECRET_FIELD_PATTERN, 'userPassword'));
    self::assertSame(1, preg_match(ObjectVariableDiscoverer::SECRET_FIELD_PATTERN, 'API_KEY'));
    self::assertSame(0, preg_match(ObjectVariableDiscoverer::SECRET_FIELD_PATTERN, 'name'));
  }

  /**
   * Personal data are not variables by default: a relation to an account (UserInterface of Symfony), simple or a
   * collection, is never read; an email, a user name, a phone, a mobile, an IP address are left out, as the new
   * secrets (reset code, OTP); a postal code or a key of type stay.
   */
  public function testNoPersonalData(): void
  {
    $variables = new JsonLdKit()->discoverer->discover(Recipe::class);

    foreach (['object.owner', 'object.owner.displayName', 'object.members', 'object.chef.contactEmail', 'object.chef.username', 'object.chef.telephone', 'object.chef.mobile', 'object.chef.clientIp', 'object.chef.resetCode', 'object.chef.otpSeed'] as $name)
    {
      self::assertArrayNotHasKey($name, $variables, $name);
    }
    self::assertArrayHasKey('object.chef.postalCode', $variables);
    self::assertArrayHasKey('object.chef.typeKey', $variables);

    foreach (['email', 'contactEmail', 'e_mail', 'userName', 'phone', 'telephone', 'mobilePhone'] as $field)
    {
      self::assertSame(1, preg_match(ObjectVariableDiscoverer::PERSONAL_FIELD_PATTERN, $field), $field);
    }
    foreach (['ip', 'clientIp', 'lastIP', 'last_ip', 'ipAddress'] as $field)
    {
      self::assertSame(1, preg_match(ObjectVariableDiscoverer::IP_FIELD_PATTERN, $field), $field);
    }
    foreach (['shipping', 'membership', 'description', 'zip'] as $field)
    {
      self::assertSame(0, preg_match(ObjectVariableDiscoverer::IP_FIELD_PATTERN, $field), $field);
    }
    foreach (['otp', 'userOtp', 'apiKey', 'private_key', 'resetCode', 'code', 'key', 'selector', 'fingerprint'] as $field)
    {
      self::assertSame(1, preg_match(ObjectVariableDiscoverer::SECRET_FIELD_PATTERN, $field), $field);
    }
    foreach (['postalCode', 'countryCode', 'typeKey', 'keywords', 'spotPrice', 'footprint'] as $field)
    {
      self::assertSame(0, preg_match(ObjectVariableDiscoverer::SECRET_FIELD_PATTERN, $field), $field);
    }
  }

  /**
   * An excluded field is published only when the application adds it back by the event.
   */
  public function testAnExcludedFieldIsAddedBackByTheEvent(): void
  {
    $kit = new JsonLdKit();
    $kit->seo->dispatcher->addListener(JsonLdVariablesEvent::NAME, static function (JsonLdVariablesEvent $event): void {
      if (Recipe::class === $event->getClass() && VariableGroup::Object === $event->getGroup())
      {
        $event->add(new Variable('object.chef.telephone', VariableType::Text, VariableGroup::Object, 'fields.telephone.entitled', 'fields.chef.entitled', 'chef.telephone'));
      }
    });
    $chef = new Chef('Ann');
    $chef->setContact('44470', 'ann@site.test', '+33 2 00 00 00 00');
    $recipe = new Recipe('Pancakes');
    $recipe->setChef($chef);
    $kit->seo->doctrine->persist($chef);
    $kit->seo->doctrine->persist($recipe);
    $kit->seo->save();
    $scope = $kit->scope($kit->seo->url($recipe));

    self::assertSame('+33 2 00 00 00 00', $kit->resolver->value('object.chef.telephone', $scope));
    self::assertNull($kit->resolver->value('object.chef.contactEmail', $scope));
    self::assertSame('44470', $kit->resolver->value('object.chef.postalCode', $scope));
  }

  /**
   * A private file of entity-file (PrivateFileVoter) is never a variable: neither its URL nor the raw value of its
   * column.
   */
  public function testAPrivateFileIsNotAVariable(): void
  {
    $variables = new JsonLdKit()->discoverer->discover(Recipe::class);

    self::assertArrayNotHasKey('object.privateDocument', $variables);
  }

  /**
   * The fields of the translation of a master are variables of the master (read in the language of the page), but not
   * its language nor whether it is the referent.
   */
  public function testTheFieldsOfTheTranslation(): void
  {
    $variables = new JsonLdKit()->discoverer->discover(Product::class);

    self::assertArrayHasKey('object.title', $variables);
    self::assertSame('title', $variables['object.title']->path);
    self::assertArrayNotHasKey('object.language', $variables);
    self::assertArrayNotHasKey('object.isReferent', $variables);
    self::assertArrayNotHasKey('object.translates', $variables);
    self::assertArrayNotHasKey('object.master', $variables);
  }

  /**
   * The variables of the elements of a list (group "item"), and nothing for a class that is not an entity.
   */
  public function testTheVariablesOfTheElementsAndOfAClassThatIsNotAnEntity(): void
  {
    $discoverer = new JsonLdKit()->discoverer;

    $items = $discoverer->discover(RecipeStep::class, VariableGroup::Item);
    self::assertSame(VariableType::Text, $items['item.text']->type ?? null);
    self::assertSame(VariableType::Number, $items['item.position']->type ?? null);
    self::assertSame(VariableGroup::Item, $items['item.text']->group);
    self::assertSame('recipe.name', $items['item.recipe.name']->path ?? null, 'Its relation, on one level.');
    self::assertArrayNotHasKey('item.recipe.steps', $items);
    self::assertArrayNotHasKey('item.recipe.chef.name', $items);
    self::assertSame([], $discoverer->discover(\stdClass::class));
    // @phpstan-ignore argument.type (a class that does not exist)
    self::assertSame([], $discoverer->discover('App\\Unknown'));
  }

  /**
   * The event adds or removes variables of its group; a variable of another group is refused; the variables are found
   * once by class and group.
   */
  public function testTheEventChangesTheVariables(): void
  {
    $kit = new JsonLdKit();
    $calls = 0;
    $kit->seo->dispatcher->addListener(JsonLdVariablesEvent::NAME, static function (JsonLdVariablesEvent $event) use (&$calls): void {
      ++$calls;
      if (Recipe::class !== $event->getClass() || VariableGroup::Object !== $event->getGroup())
      {
        return;
      }
      $event->remove('object.rating')
        ->add(new Variable('object.internalCode', VariableType::Text, VariableGroup::Object, 'fields.internalCode.entitled', path: 'internalCode'));
    });

    $variables = $kit->discoverer->discover(Recipe::class);
    self::assertArrayNotHasKey('object.rating', $variables);
    self::assertSame('internalCode', $variables['object.internalCode']->path ?? null);
    $kit->discoverer->discover(Recipe::class);
    self::assertSame(1, $calls, 'Found once.');
    $kit->discoverer->discover(Chef::class);
    self::assertSame(2, $calls);

    $event = new JsonLdVariablesEvent(Recipe::class, VariableGroup::Object, []);
    $this->expectException(\InvalidArgumentException::class);
    $event->add(new Variable('site.secret', VariableType::Text, VariableGroup::Site, 'x'));
  }

  /**
   * @param array<string, Variable> $variables
   *
   * @return array<string, VariableType>
   */
  private function types(array $variables): array
  {
    return array_map(static fn (Variable $variable): VariableType => $variable->type, $variables);
  }
}

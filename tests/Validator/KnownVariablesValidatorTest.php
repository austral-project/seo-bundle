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

namespace Austral\SeoBundle\Tests\Validator;

use Austral\SeoBundle\Tests\Fixtures\JsonLd\Entity\Recipe;
use Austral\SeoBundle\Tests\Fixtures\JsonLd\Entity\RecipeStep;
use Austral\SeoBundle\Tests\Fixtures\JsonLdKit;
use Austral\SeoBundle\Validator\KnownVariables;
use Austral\SeoBundle\Validator\KnownVariablesValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\ConstraintValidatorInterface;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;

/**
 * A text of the JSON-LD typed in the admin uses the variables of the closed list of its type of page only: an unknown
 * variable ("%object.titre%", a secret, a field that is not a variable) is refused when it is saved.
 *
 * @extends ConstraintValidatorTestCase<KnownVariablesValidator>
 */
#[CoversClass(KnownVariablesValidator::class)]
#[CoversClass(KnownVariables::class)]
final class KnownVariablesValidatorTest extends ConstraintValidatorTestCase
{
  /**
   * @return iterable<string, array{string|null}>
   */
  public static function validValues(): iterable
  {
    yield 'null' => [null];
    yield 'empty' => [''];
    yield 'no variable' => ['A fixed text'];
    yield 'a percent sign' => ['100 % pure, 50%% off'];
    yield 'variables of the page, of the object and of the site' => ['%page.title% - %object.name% by %object.chef.name% (%site.name%)'];
  }

  #[DataProvider('validValues')]
  public function testAKnownVariable(?string $value): void
  {
    $this->validator->validate($value, new KnownVariables(Recipe::class));

    $this->assertNoViolation();
  }

  /**
   * @return iterable<string, array{string, string}>
   */
  public static function unknownVariables(): iterable
  {
    yield 'a misspelled field' => ['%object.titre%', '%object.titre%'];
    yield 'a secret' => ['Token %object.apiToken%', '%object.apiToken%'];
    yield 'a getter that is not a field' => ['%object.internalCode%', '%object.internalCode%'];
    yield 'a relation of a relation' => ['%object.chef.favorite.name%', '%object.chef.favorite.name%'];
    yield 'a private file' => ['%object.privateDocument%', '%object.privateDocument%'];
    yield 'an element outside of a list' => ['%item.text%', '%item.text%'];
    yield 'an unknown group' => ['%user.password%', '%user.password%'];
  }

  #[DataProvider('unknownVariables')]
  public function testAnUnknownVariableIsRefused(string $value, string $variable): void
  {
    $this->validator->validate($value, new KnownVariables(Recipe::class));

    $this->buildViolation('austral_seo.json_ld.unknown_variable')
      ->setParameter('{{ variable }}', $variable)
      ->setInvalidValue($value)
      ->assertRaised();
  }

  /**
   * A violation by unknown variable; the type of page and the class of the elements can be given by a closure (read
   * when the form is validated).
   */
  public function testEveryUnknownVariableAndTheClassesByClosure(): void
  {
    $value = '%object.titre% %item.text% %item.unknown%';
    $this->validator->validate($value, new KnownVariables(static fn (): string => Recipe::class, static fn (): string => RecipeStep::class));

    $this->buildViolation('austral_seo.json_ld.unknown_variable')
      ->setParameter('{{ variable }}', '%object.titre%')
      ->setInvalidValue($value)
      ->buildNextViolation('austral_seo.json_ld.unknown_variable')
      ->setParameter('{{ variable }}', '%item.unknown%')
      ->setInvalidValue($value)
      ->assertRaised();
  }

  /**
   * Without type of page (or a class that does not exist), only the variables of the page and of the site exist.
   */
  public function testWithoutTypeOfPage(): void
  {
    $this->validator->validate('%page.url% %object.name%', new KnownVariables('App\\Unknown'));

    $this->buildViolation('austral_seo.json_ld.unknown_variable')
      ->setParameter('{{ variable }}', '%object.name%')
      ->setInvalidValue('%page.url% %object.name%')
      ->assertRaised();
  }

  public function testAnotherConstraintIsRefused(): void
  {
    $this->expectException(UnexpectedTypeException::class);

    $this->validator->validate('x', new NotBlank());
  }

  public function testAValueThatIsNotAStringIsRefused(): void
  {
    $this->expectException(UnexpectedValueException::class);

    $this->validator->validate(['%object.name%'], new KnownVariables(Recipe::class));
  }

  protected function createValidator(): ConstraintValidatorInterface
  {
    $kit = new JsonLdKit();

    return new KnownVariablesValidator($kit->catalog, $kit->parser);
  }
}

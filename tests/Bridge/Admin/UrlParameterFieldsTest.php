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

use Austral\FormBundle\Field\TextareaField;
use Austral\FormBundle\Field\TextField;
use Austral\SeoBundle\Bridge\Admin\UrlParameterFields;
use Austral\SeoBundle\Tests\Fixtures\Entity\PasswordList;
use Austral\SeoBundle\Tests\Fixtures\SeoKit;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * The fields of a URL shared by its form and the page "SEO optimization": the last segment of the path, the browser
 * title and the description with the counter of their characters (nb_characters).
 */
#[CoversClass(UrlParameterFields::class)]
final class UrlParameterFieldsTest extends TestCase
{
  public function testTheFieldOfTheLastSegmentOfThePath(): void
  {
    $field = $this->fields()->pathLastField();

    self::assertInstanceOf(TextField::class, $field);
    self::assertSame('pathLast', $field->getName());
    self::assertSame('off', $field->getOption('attr')['autocomplete'] ?? null);
    self::assertFalse($field->getOption('auto_constraints'));
    self::assertSame('', $field->getOption('form_options')['empty_data'] ?? null);
  }

  /**
   * The options given are added to the field, and replace its own options.
   */
  public function testTheOptionsOfTheFieldOfTheLastSegment(): void
  {
    $before = ['template' => 'prefix.html.twig', 'parameters' => ['prefixes' => []]];

    $field = $this->fields()->pathLastField(['before' => $before, 'attr' => ['placeholder' => 'segment']]);

    self::assertSame($before, self::slot($field->getOption('before')));
    self::assertSame(['placeholder' => 'segment'], $field->getOption('attr'));
    self::assertFalse($field->getOption('auto_constraints'));
  }

  public function testTheTitleAndTheDescriptionHaveTheirCounter(): void
  {
    $fields = $this->fields();

    $title = $fields->seoTitleField();
    $description = $fields->seoDescriptionField();

    self::assertInstanceOf(TextField::class, $title);
    self::assertSame('seoTitle', $title->getName());
    self::assertSame('off', $title->getOption('attr')['autocomplete'] ?? null);
    self::assertSame($fields->counter(70), self::slot($title->getOption('after')));
    self::assertInstanceOf(TextareaField::class, $description);
    self::assertSame('seoDescription', $description->getName());
    self::assertSame($fields->counter(150), self::slot($description->getOption('after')));
  }

  public function testTheCountersFollowTheConfiguration(): void
  {
    $fields = $this->fields(['nb_characters' => ['ref_title' => 60, 'ref_description' => 120]]);

    self::assertSame(['template' => UrlParameterFields::TEMPLATE_COUNTER, 'parameters' => ['max' => 60]], self::slot($fields->seoTitleField()->getOption('after')));
    self::assertSame(['template' => UrlParameterFields::TEMPLATE_COUNTER, 'parameters' => ['max' => 120]], self::slot($fields->seoDescriptionField()->getOption('after')));
  }

  public function testTheCounterOfTheCharacters(): void
  {
    self::assertSame(['template' => UrlParameterFields::TEMPLATE_COUNTER, 'parameters' => ['max' => 42]], $this->fields()->counter(42));
  }

  /**
   * A new field at each call: a field changed by a form does not change the next one.
   */
  public function testEachCallGivesANewField(): void
  {
    $fields = $this->fields();

    self::assertNotSame($fields->seoTitleField(), $fields->seoTitleField());
    self::assertNotSame($fields->pathLastField(), $fields->pathLastField());
  }

  public function testTheStatusesWithTheirColorAndTheConfirmationToUnpublish(): void
  {
    self::assertSame([
      'published' => ['label' => 'choices.status.published', 'status' => 'success', 'confirm' => false],
      'unpublished' => ['label' => 'choices.status.unpublished', 'status' => 'neutral', 'confirm' => true],
      'draft' => ['label' => 'choices.status.draft', 'status' => 'warning', 'confirm' => false],
    ], $this->fields()->statusChoices());
  }

  /**
   * The template and the parameters of a slot of a field (the field adds its other keys, empty).
   *
   * @return array{template: mixed, parameters: mixed}
   */
  private static function slot(mixed $slot): array
  {
    self::assertIsArray($slot);

    return ['template' => $slot['template'] ?? null, 'parameters' => $slot['parameters'] ?? null];
  }

  /**
   * @param array<string, mixed> $config Configuration of the bundle
   */
  private function fields(array $config = []): UrlParameterFields
  {
    $kit = new SeoKit($config);

    return new UrlParameterFields($kit->configuration, $kit->contextProvider, $this->createStub(AuthorizationCheckerInterface::class), PasswordList::class);
  }
}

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

use Austral\SeoBundle\JsonLd\Variable\TemplateParser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The templates of the JSON-LD: "%a.b%" replaced by the value of the variable (an unknown or empty variable by an empty
 * string), "%%" for a "%", every other "%" kept; never Twig nor an expression.
 */
#[CoversClass(TemplateParser::class)]
final class TemplateParserTest extends TestCase
{
  /**
   * @return iterable<string, array{string, list<string>}>
   */
  public static function templates(): iterable
  {
    yield 'one variable' => ['%object.name%', ['object.name']];
    yield 'text and variables' => ['%object.name% by %object.author.name% - %site.name%', ['object.name', 'object.author.name', 'site.name']];
    yield 'a variable once' => ['%page.title% %page.title%', ['page.title']];
    yield 'a percent sign' => ['%% of %object.name%', ['object.name']];
    yield 'a percent sign alone' => ['100 % pure', []];
    yield 'two percent signs around text' => ['50 % or 60 %', []];
    yield 'not a name' => ['%object name% %1.a% %object.% %.name%', []];
    yield 'no Twig' => ['{{ object.password }} {% if true %}', []];
    yield 'no expression' => ['%object.name ~ object.password%', []];
  }

  /**
   * @param list<string> $variables
   */
  #[DataProvider('templates')]
  public function testTheVariablesOfATemplate(string $template, array $variables): void
  {
    self::assertSame($variables, new TemplateParser()->variables($template));
  }

  /**
   * The variables of a template that are not in the list given (validation: "Unknown variable").
   */
  public function testTheUnknownVariables(): void
  {
    $parser = new TemplateParser();

    self::assertSame(['object.titre'], $parser->unknownVariables('%object.name% %object.titre% %% %site.name%', ['object.name', 'site.name']));
    self::assertSame([], $parser->unknownVariables('No variable, 10 %.', []));
  }

  /**
   * A template that is a variable only (white spaces around): the source "variable" of a property; otherwise null.
   */
  public function testASingleVariable(): void
  {
    $parser = new TemplateParser();

    self::assertSame('object.publishedAt', $parser->singleVariable('%object.publishedAt%'));
    self::assertSame('site.sameAs', $parser->singleVariable("  %site.sameAs%\n"));
    self::assertNull($parser->singleVariable('%object.name% %object.name%'));
    self::assertNull($parser->singleVariable('By %object.name%'));
    self::assertNull($parser->singleVariable('%%'));
    self::assertNull($parser->singleVariable(''));
  }

  /**
   * The rendering: the value of each variable, an empty string for an unknown or empty variable, "%%" gives "%", the
   * other "%" are kept; the value is never parsed again (no variable in a value).
   */
  public function testTheRendering(): void
  {
    $parser = new TemplateParser();
    $values = ['object.name' => 'Pancakes 100%', 'site.name' => '%object.secret%', 'object.empty' => null];
    $asked = [];
    $text = static function (string $name) use ($values, &$asked): ?string {
      $asked[] = $name;

      return $values[$name] ?? null;
    };

    self::assertSame('Pancakes 100% - 50% off, %object.secret% ', $parser->render('%object.name% - 50%% off, %site.name% %object.empty%', $text));
    self::assertSame(['object.name', 'site.name', 'object.empty'], $asked);
    self::assertSame(' / 10 % / ', $parser->render('%object.titre% / 10 % / %object.empty%', $text));
    self::assertSame('{{ object.name }}', $parser->render('{{ object.name }}', $text), 'No Twig.');
  }
}

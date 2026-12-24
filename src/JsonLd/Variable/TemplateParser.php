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

namespace Austral\SeoBundle\JsonLd\Variable;

/**
 * Austral Template Parser.
 *
 * The templates of the JSON-LD: a text with variables "%group.path%" ("%page.title% - %site.name%"), "%%" for a
 * literal "%". A simple replacement, without Twig nor expression: a variable is a name of letters, digits and "_",
 * its segments separated by "."; any other "%" is kept as it is ("50% off"). The values are given by a closure
 * (VariableResolver), the parser never reads an object.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class TemplateParser
{
  /**
   * A variable or an escaped "%".
   */
  private const string PATTERN = '/%%|%([A-Za-z_][A-Za-z0-9_]*(?:\.[A-Za-z_][A-Za-z0-9_]*)*)%/';

  /**
   * variables
   * The names of the variables of a template, once each, in their order.
   *
   * @param string $template
   *
   * @return list<string>
   */
  public function variables(string $template): array
  {
    preg_match_all(self::PATTERN, $template, $matches);
    $names = [];
    foreach ($matches[1] as $name)
    {
      if ('' !== $name && !\in_array($name, $names, true))
      {
        $names[] = $name;
      }
    }

    return $names;
  }

  /**
   * unknownVariables
   * The variables of a template that are not in a list of names.
   *
   * @param string       $template
   * @param list<string> $known
   *
   * @return list<string>
   */
  public function unknownVariables(string $template, array $known): array
  {
    return array_values(array_diff($this->variables($template), $known));
  }

  /**
   * singleVariable
   * The name of the variable when the whole template is one variable ("%object.image%", white spaces around
   * ignored), null otherwise: its value is then kept with its type (a date, an image...).
   *
   * @param string $template
   *
   * @return string|null
   */
  public function singleVariable(string $template): ?string
  {
    return 1 === preg_match('/^\s*%([A-Za-z_][A-Za-z0-9_]*(?:\.[A-Za-z_][A-Za-z0-9_]*)*)%\s*$/', $template, $matches) ? $matches[1] : null;
  }

  /**
   * render
   * The template with its variables replaced by their texts ("" for an empty variable) and "%%" by "%".
   *
   * @param string                    $template
   * @param \Closure(string): ?string $text     The text of a variable by its name
   *
   * @return string
   */
  public function render(string $template, \Closure $text): string
  {
    return (string) preg_replace_callback(
      self::PATTERN,
      static fn (array $matches): string => '%%' === $matches[0] ? '%' : ($text($matches[1] ?? '') ?? ''),
      $template,
    );
  }
}

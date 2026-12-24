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

namespace Austral\SeoBundle\JsonLd\Mapping;

/**
 * Austral Value Source.
 *
 * Where the value of a property of a mapping comes from (PropertyValue):
 * - Variable: a variable of the closed list (VariableCatalog), its value kept with its type;
 * - Text: a fixed text, translated, with variables "%…%" for the properties of text (a fixed value for the other
 *   ones);
 * - Automatic: built by the bundle (JsonLdTypeInterface::automaticValue());
 * - Empty: not written (refused for a required property).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
enum ValueSource: string
{
  case Variable = 'variable';
  case Text = 'text';
  case Automatic = 'automatic';
  case Empty = 'empty';

  /**
   * label
   * Translation key of the source (domain austral).
   *
   * @return string
   */
  public function label(): string
  {
    return "json_ld.sources.{$this->value}";
  }
}

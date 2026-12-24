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

namespace Austral\SeoBundle\JsonLd\Catalog;

/**
 * Austral Json Ld Type Group.
 *
 * The groups of the catalog of the JSON-LD types, in the order of the selects of the admin, with a label that says
 * what the type brings:
 * - Google: a rich result of the gallery of Google;
 * - Base: the base types of a site (WebSite, WebPage...);
 * - Ai: read by Bing and the AI engines, not shown by Google.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
enum JsonLdTypeGroup: string
{
  case Google = 'google';
  case Base = 'base';
  case Ai = 'ai';

  /**
   * label
   * Translation key of the group (domain austral).
   *
   * @return string
   */
  public function label(): string
  {
    return "json_ld.groups.{$this->value}";
  }

  /**
   * position
   * Position of the group in the selects.
   *
   * @return int
   */
  public function position(): int
  {
    return match ($this)
    {
      self::Google => 10,
      self::Base => 20,
      self::Ai => 30,
    };
  }
}

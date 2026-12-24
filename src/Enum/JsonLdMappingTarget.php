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

namespace Austral\SeoBundle\Enum;

/**
 * Austral Json Ld Mapping Target.
 *
 * Target of a mapping of the module "Structured data" (JsonLdMappingInterface::getTarget()):
 * - Site: every page of the site (of one domain or of every domain), the pages without object included;
 * - ObjectClass: a type of page (a class), every page of the class or only the pages chosen (its objects, all their
 *   languages and URLs); "class" being reserved in PHP;
 * - Url: one URL (one page, one language).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
enum JsonLdMappingTarget: string
{
  case Site = 'site';
  case ObjectClass = 'class';
  case Url = 'url';

  /**
   * label
   * The translation key of the label of the target (domain austral).
   *
   * @return string
   */
  public function label(): string
  {
    return "choices.jsonLdTarget.{$this->value}";
  }
}

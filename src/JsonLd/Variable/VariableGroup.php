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
 * Austral Variable Group.
 *
 * The groups of the variables "%<group>.…%" (VariableCatalog), in the order of the selects of the admin:
 * - Page: the URL of the page (%page.url%, %page.title%...);
 * - Object: the fields of the object of the page and of its direct relations (%object.name%, %object.author.name%);
 * - Site: the variables of the site of the context (%site.name%, %site.logo%...), SiteVariableProviderInterface;
 * - Item: the fields of an object of a list, in the sub-properties of a list (%item.question%).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
enum VariableGroup: string
{
  case Page = 'page';
  case Object = 'object';
  case Site = 'site';
  case Item = 'item';

  /**
   * label
   * Translation key of the group (domain austral).
   *
   * @return string
   */
  public function label(): string
  {
    return "json_ld.variable_groups.{$this->value}";
  }
}

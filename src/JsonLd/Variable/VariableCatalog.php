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

use Austral\SeoBundle\JsonLd\Catalog\PropertyType;

/**
 * Austral Variable Catalog.
 *
 * The closed list of the variables of the JSON-LD for a type of page (a class of object), by group:
 * - Page: %page.url% (absolute canonical URL), %page.title% (SEO title, else the name of the URL),
 *   %page.description% (SEO description), %page.name% (name of the URL), %page.language% (language of the
 *   context, "fr-FR"), %page.homepageUrl% (absolute URL of the homepage of the context), %page.image% (social image);
 * - Object: the variables of the class found by ObjectVariableDiscoverer;
 * - Site: the variables of SiteVariables;
 * - Item: in the sub-properties of a list, the variables of the class of the objects of the list.
 * Only these variables are resolved (VariableResolver) and accepted by the admin (KnownVariables).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class VariableCatalog
{
  /**
   * Variables of the page.
   */
  public const string PAGE_URL = 'page.url';
  public const string PAGE_TITLE = 'page.title';
  public const string PAGE_DESCRIPTION = 'page.description';
  public const string PAGE_NAME = 'page.name';
  public const string PAGE_LANGUAGE = 'page.language';
  public const string PAGE_HOMEPAGE_URL = 'page.homepageUrl';
  public const string PAGE_IMAGE = 'page.image';

  /**
   * @var array<string, array<string, Variable>> variables by classes of the type of page and of the items
   */
  private array $variables = [];

  /**
   * VariableCatalog constructor
   *
   * @param ObjectVariableDiscoverer $objectVariableDiscoverer
   * @param SiteVariables            $siteVariables
   */
  public function __construct(
    private readonly ObjectVariableDiscoverer $objectVariableDiscoverer,
    private readonly SiteVariables $siteVariables,
  ) {
  }

  /**
   * getPageVariables
   *
   * @return array<string, Variable> by name
   */
  public function getPageVariables(): array
  {
    $variables = [];
    foreach ([
      self::PAGE_URL => VariableType::Url,
      self::PAGE_TITLE => VariableType::Text,
      self::PAGE_DESCRIPTION => VariableType::Text,
      self::PAGE_NAME => VariableType::Text,
      self::PAGE_LANGUAGE => VariableType::Text,
      self::PAGE_HOMEPAGE_URL => VariableType::Url,
      self::PAGE_IMAGE => VariableType::Image,
    ] as $name => $type)
    {
      $variables[$name] = new Variable($name, $type, VariableGroup::Page, "json_ld.variables.{$name}");
    }

    return $variables;
  }

  /**
   * getVariables
   * The variables of a type of page: page, object (none without class), site; with the variables of the objects of
   * a list when the class of its items is given.
   *
   * @param class-string|null $objectClass
   * @param class-string|null $itemClass
   *
   * @return array<string, Variable> by name
   */
  public function getVariables(?string $objectClass = null, ?string $itemClass = null): array
  {
    $key = ($objectClass ?? '').'|'.($itemClass ?? '');
    if (isset($this->variables[$key]))
    {
      return $this->variables[$key];
    }
    $variables = $this->getPageVariables();
    if (null !== $objectClass)
    {
      $variables += $this->objectVariableDiscoverer->discover($objectClass, VariableGroup::Object);
    }
    $variables += $this->siteVariables->getVariables();
    if (null !== $itemClass)
    {
      $variables += $this->objectVariableDiscoverer->discover($itemClass, VariableGroup::Item);
    }

    return $this->variables[$key] = $variables;
  }

  /**
   * getVariable
   * A variable of the list of a type of page, null when it is unknown.
   *
   * @param string            $name
   * @param class-string|null $objectClass
   * @param class-string|null $itemClass
   *
   * @return Variable|null
   */
  public function getVariable(string $name, ?string $objectClass = null, ?string $itemClass = null): ?Variable
  {
    return $this->getVariables($objectClass, $itemClass)[$name] ?? null;
  }

  /**
   * compatible
   * The variables a property of a type accepts, by group (the selects of the admin).
   *
   * @param array<string, Variable> $variables
   * @param PropertyType            $type
   *
   * @return array<string, array<string, Variable>> by value of VariableGroup, then by name
   */
  public function compatible(array $variables, PropertyType $type): array
  {
    $groups = [];
    foreach ($variables as $name => $variable)
    {
      if ($type->accepts($variable->type))
      {
        $groups[$variable->group->value][$name] = $variable;
      }
    }

    return $groups;
  }
}

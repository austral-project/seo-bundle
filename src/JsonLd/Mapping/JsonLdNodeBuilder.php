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

use Austral\SeoBundle\JsonLd\Catalog\JsonLdProperty;
use Austral\SeoBundle\JsonLd\Catalog\JsonLdTypeInterface;
use Austral\SeoBundle\JsonLd\Variable\TemplateParser;
use Austral\SeoBundle\JsonLd\Variable\VariableCatalog;
use Austral\SeoBundle\JsonLd\Variable\VariableResolver;
use Austral\SeoBundle\JsonLd\Variable\VariableScope;
use Austral\SeoBundle\JsonLd\Variable\VariableType;

/**
 * Austral Json Ld Node Builder.
 *
 * The JSON-LD node of a mapping on a page (MappedJsonLdProvider, preview of the admin): {"@type": <the sub-type or
 * the type, with the additional types of the type: ["MathSolver", "LearningResource"]>, "@id": <URL of the page, or
 * of the homepage for a type of the site> + <fragment of the type>, ...}, a value by property of the type:
 * - the value of the mapping, else the default of the property (automatic, or its default template);
 * - Variable: the value of the variable, kept with its type; for a list, its collection, one node by object (at most
 *   ListSource::MAX_LIMIT, the objects with a URL that are not published left out: VariableResolver; the other items
 *   have no status known by seo-bundle, see VariableResolver), one value by object for a list of simple values (its
 *   sub-property JsonLdProperty::ITEM_VALUE; a variable of text or of image gives the list itself), never for a
 *   property chosen in a closed list;
 * - Text: the text with its variables replaced (properties of text), a fixed value otherwise; a property chosen in a
 *   closed list (JsonLdProperty::nodeType()) only takes one of its choices;
 * - Automatic: the value built by the type;
 * - Empty: not written.
 * A node whose required automatic property is empty is not written at all (an ItemList without item, a BreadcrumbList
 * without element): its node is null, the property is in the missing properties (preview of the admin).
 * The value is written as PropertyType::normalize() gives it; an empty value is not written, and when the property
 * is required, its name is in the missing properties (BuiltNode::$missing: "mainEntity.name" for a sub-property).
 * A property "a.b" writes {"a": {"@type": <JsonLdTypeInterface::getNestedTypes()["a"]>, "b": ...}}, a property
 * "a.@type" replaces the type of the node "a"; a nested node left with its "@type" only is not written.
 * The values that come from a mapping of the site (MappingRow::$siteValues: a mapping of the site overridden by a more
 * precise one) are read without the object of the page: only the variables of the page and of the site.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class JsonLdNodeBuilder
{
  /**
   * JsonLdNodeBuilder constructor
   *
   * @param VariableResolver $variableResolver
   * @param VariableCatalog  $variableCatalog
   * @param TemplateParser   $templateParser
   * @param ItemListLoader   $itemListLoader
   */
  public function __construct(
    private readonly VariableResolver $variableResolver,
    private readonly VariableCatalog $variableCatalog,
    private readonly TemplateParser $templateParser,
    private readonly ItemListLoader $itemListLoader,
  ) {
  }

  /**
   * build
   * The node of a mapping on a page; its node is null when no property has a value.
   *
   * @param JsonLdTypeInterface $type
   * @param MappingRow          $mapping
   * @param VariableScope       $scope
   *
   * @return BuiltNode
   */
  public function build(JsonLdTypeInterface $type, MappingRow $mapping, VariableScope $scope): BuiltNode
  {
    $subType = null !== $mapping->subType && \in_array($mapping->subType, $type->getSubTypes(), true) ? $mapping->subType : null;
    $context = new BuildContext($scope, $mapping, $this->itemListLoader->load(...));
    // The values of a mapping of the site: without the object (the objects of the list of the page are shared)
    $siteContext = [] !== $mapping->siteValues
      ? new BuildContext(new VariableScope($scope->page), $mapping, static fn (): array => $context->getItems())
      : null;
    $properties = [];
    $missing = [];
    $emptyAutomatic = false;
    foreach ($type->getProperties() as $property)
    {
      $value = $mapping->getValue($property->name) ?? PropertyValue::defaultOf($property, $this->templateParser);
      $valueContext = null !== $siteContext && \in_array($property->name, $mapping->siteValues, true) ? $siteContext : $context;
      $resolved = $this->propertyValue($type, $property, $value, $valueContext, $missing);
      if (null !== $resolved)
      {
        $properties = $this->setPath($properties, $property->name, $resolved, $type->getNestedTypes());
      }
      elseif ($property->required)
      {
        $missing[] = $property->name;
        $emptyAutomatic = $emptyAutomatic || ValueSource::Automatic === $value->source;
      }
    }
    $properties = $this->prune($properties);
    if ([] === $properties || $emptyAutomatic)
    {
      return new BuiltNode(null, array_values(array_unique($missing)));
    }
    $base = $type->isSiteWide() ? $scope->page->homepageUrl : $scope->page->url;
    $schemaType = $subType ?? $type->getSchemaType();
    $additionalTypes = array_values(array_diff($type->getAdditionalTypes(), [$schemaType]));
    $node = ['@type' => [] !== $additionalTypes ? [$schemaType, ...$additionalTypes] : $schemaType];
    if (null !== $base)
    {
      $node['@id'] = $base.$type->getIdFragment();
    }

    return new BuiltNode($node + $properties, array_values(array_unique($missing)));
  }

  /**
   * propertyValue
   * The value written for a property, null when it is empty.
   *
   * @param JsonLdTypeInterface $type
   * @param JsonLdProperty      $property
   * @param PropertyValue       $value
   * @param BuildContext        $context
   * @param list<string>        $missing  The required sub-properties without value are added
   *
   * @return mixed
   */
  private function propertyValue(JsonLdTypeInterface $type, JsonLdProperty $property, PropertyValue $value, BuildContext $context, array &$missing): mixed
  {
    return match ($value->source)
    {
      ValueSource::Variable => match (true)
      {
        $property->hasChoices() || null === $value->variable => null,
        $property->hasItems() && $this->isCollection($value->variable, $context->scope) => $this->listValue($property, $value, $context, $missing),
        $property->isList() => null,
        default => $property->type->normalize($this->variableValue($value->variable, $context->scope)),
      },
      ValueSource::Text => $this->textValue($property, $value->text, $context->scope),
      ValueSource::Automatic => $property->automatic ? $property->type->normalize($type->automaticValue($property, $context)) : null,
      ValueSource::Empty => null,
    };
  }

  /**
   * variableValue
   * The value of a variable; a collection is not a value of a property that is not a list.
   *
   * @param string        $name
   * @param VariableScope $scope
   *
   * @return mixed
   */
  private function variableValue(string $name, VariableScope $scope): mixed
  {
    $variable = $this->variableCatalog->getVariable($name, $scope->objectClass, $scope->itemClass);

    return null !== $variable && VariableType::Collection !== $variable->type ? $this->variableResolver->value($name, $scope) : null;
  }

  /**
   * isCollection
   * Whether a variable is a collection of objects (the source of the items of a list).
   *
   * @param string        $name
   * @param VariableScope $scope
   *
   * @return bool
   */
  private function isCollection(string $name, VariableScope $scope): bool
  {
    $variable = $this->variableCatalog->getVariable($name, $scope->objectClass, $scope->itemClass);

    return VariableType::Collection === $variable?->type && null !== $variable->itemClass;
  }

  /**
   * textValue
   * A text with its variables replaced (properties of text), a fixed value for the other types.
   *
   * @param JsonLdProperty $property
   * @param string|null    $text
   * @param VariableScope  $scope
   *
   * @return mixed
   */
  private function textValue(JsonLdProperty $property, ?string $text, VariableScope $scope): mixed
  {
    if (null === $text || '' === trim($text) || $property->isList())
    {
      return null;
    }
    if ($property->hasChoices())
    {
      return \in_array(trim($text), $property->choices, true) ? trim($text) : null;
    }
    if (!$property->type->allowsText())
    {
      return $property->type->normalize(trim($text));
    }

    return $property->type->normalize($this->templateParser->render($text, fn (string $name): ?string => $this->variableResolver->text($name, $scope)));
  }

  /**
   * listValue
   * The items of a list: one by object of the collection of the variable (at most ListSource::MAX_LIMIT: the
   * collection is read with a limit by VariableResolver), a node built from the sub-properties, or for a list of simple
   * values (texts, images) the value of its sub-property JsonLdProperty::ITEM_VALUE.
   *
   * @param JsonLdProperty $property
   * @param PropertyValue  $value
   * @param BuildContext   $context
   * @param list<string>   $missing
   *
   * @return list<mixed>|null
   */
  private function listValue(JsonLdProperty $property, PropertyValue $value, BuildContext $context, array &$missing): ?array
  {
    $scope = $context->scope;
    $variable = null !== $value->variable ? $this->variableCatalog->getVariable($value->variable, $scope->objectClass, $scope->itemClass) : null;
    if (null === $variable || VariableType::Collection !== $variable->type || null === $variable->itemClass)
    {
      return null;
    }
    $items = $this->variableResolver->value($variable->name, $scope);
    $nodes = [];
    foreach (\is_array($items) ? \array_slice($items, 0, ListSource::MAX_LIMIT) : [] as $item)
    {
      if (!\is_object($item))
      {
        continue;
      }
      $itemScope = $scope->withItem($item, $variable->itemClass);
      $node = [];
      foreach ($property->children as $child)
      {
        $childValue = $value->children[$child->name] ?? PropertyValue::defaultOf($child, $this->templateParser);
        $resolved = match ($childValue->source)
        {
          ValueSource::Variable => $child->hasChoices() || null === $childValue->variable ? null : $child->type->normalize($this->variableValue($childValue->variable, $itemScope)),
          ValueSource::Text => $this->textValue($child, $childValue->text, $itemScope),
          ValueSource::Automatic, ValueSource::Empty => null,
        };
        if (null === $resolved)
        {
          if ($child->required)
          {
            $missing[] = "{$property->name}.{$child->name}";
          }
          continue;
        }
        $node = $this->setPath($node, $child->name, $resolved, $property->nestedTypes);
      }
      if ($property->type->isValueList())
      {
        $itemValue = $node[JsonLdProperty::ITEM_VALUE] ?? null;
        if (null !== $itemValue && !\in_array($itemValue, $nodes, true))
        {
          $nodes[] = $itemValue;
        }
      }
      elseif ([] !== $node)
      {
        $nodes[] = ['@type' => (string) $property->itemType] + $node;
      }
    }

    return [] !== $nodes ? $nodes : null;
  }

  /**
   * prune
   * The properties without the nested nodes left with their "@type" only (a type chosen by "a.@type" without any
   * other value); the lists are kept as they are.
   *
   * @param array<string, mixed> $properties
   *
   * @return array<string, mixed>
   */
  private function prune(array $properties): array
  {
    foreach ($properties as $name => $value)
    {
      if ('@type' === $name || !\is_array($value) || array_is_list($value))
      {
        continue;
      }
      /** @var array<string, mixed> $value */
      $value = $this->prune($value);
      if ([] === array_diff(array_keys($value), ['@type']))
      {
        unset($properties[$name]);
      }
      else
      {
        $properties[$name] = $value;
      }
    }

    return $properties;
  }

  /**
   * setPath
   * Sets a value on the path of a sub-property ("acceptedAnswer.text"), the nested nodes typed by nestedTypes.
   *
   * @param array<string, mixed>  $node
   * @param string                $path
   * @param mixed                 $value
   * @param array<string, string> $nestedTypes
   * @param string                $prefix      Path of the node in the item
   *
   * @return array<string, mixed>
   */
  private function setPath(array $node, string $path, mixed $value, array $nestedTypes, string $prefix = ''): array
  {
    $segments = explode('.', $path, 2);
    if (!isset($segments[1]))
    {
      $node[$segments[0]] = $value;

      return $node;
    }
    $key = $prefix.$segments[0];
    $nested = \is_array($node[$segments[0]] ?? null) ? $node[$segments[0]] : (isset($nestedTypes[$key]) ? ['@type' => $nestedTypes[$key]] : []);
    $node[$segments[0]] = $this->setPath($nested, $segments[1], $value, $nestedTypes, $key.'.');

    return $node;
  }
}

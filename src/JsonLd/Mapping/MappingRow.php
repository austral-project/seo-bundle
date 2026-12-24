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

use Austral\SeoBundle\Attribute\JsonLd;
use Austral\SeoBundle\Entity\Interfaces\JsonLdMappingInterface;
use Austral\SeoBundle\Entity\Interfaces\JsonLdMappingTranslateInterface;
use Austral\SeoBundle\Enum\JsonLdMappingTarget;
use Austral\SeoBundle\JsonLd\Catalog\JsonLdTypeInterface;
use Austral\SeoBundle\JsonLd\Variable\TemplateParser;

/**
 * Austral Mapping Row.
 *
 * A mapping of a type of JSON-LD for a page, whatever its origin (MappingResolver): the attribute #[JsonLd] of the
 * class, a mapping of the module "Structured data" (every domain or one domain) for the site, for every page of the
 * class, for pages chosen that include the object of the page (all its languages and URLs) or for the URL of the page.
 * Its values by property (the properties left out keep the default of the type), its sub-type, its source of list,
 * whether it is enabled (a disabled mapping removes its type), its target (null for an attribute #[JsonLd]): a
 * mapping of the site is built without the variables of the object (isOfSite()), and so are the values that come
 * from a mapping of the site overridden by a more precise mapping (siteValues, withOverrides()).
 * The values of a mapping of the site are checked in its form (only the variables of the page and of the site); read
 * without the object, a variable of the object written outside of the form gives nothing.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class MappingRow
{
  /**
   * MappingRow constructor
   *
   * @param string                       $typeKey
   * @param string|null                  $subType    One of the sub-types of the type
   * @param array<string, PropertyValue> $values     By property
   * @param ListSource|null              $listSource
   * @param bool                         $enabled
   * @param JsonLdMappingTarget|null     $target     The target of a mapping of the module, null for an attribute
   * @param list<string>                 $siteValues The properties whose value comes from a mapping of the site
   */
  public function __construct(
    public string $typeKey,
    public ?string $subType = null,
    public array $values = [],
    public ?ListSource $listSource = null,
    public bool $enabled = true,
    public ?JsonLdMappingTarget $target = null,
    public array $siteValues = [],
  ) {
  }

  /**
   * fromEntity
   * A mapping saved, with the texts of its translation in a language (none without translation in this language: a
   * text is never written in another language).
   *
   * @param JsonLdMappingInterface $mapping
   * @param string|null            $language
   *
   * @return self
   */
  public static function fromEntity(JsonLdMappingInterface $mapping, ?string $language): self
  {
    $translate = null !== $language ? $mapping->getTranslateByLanguage($language) : null;
    $texts = $translate instanceof JsonLdMappingTranslateInterface ? $translate->getTexts() : [];
    $values = [];
    foreach ($mapping->getPropertyValues() as $name => $value)
    {
      $values[$name] = PropertyValue::fromArray($value, $texts, $name);
    }

    return new self(
      (string) $mapping->getTypeKey(),
      $mapping->getSubType(),
      $values,
      ListSource::fromArray($mapping->getListSource()),
      $mapping->getIsEnabled(),
      $mapping->getTarget(),
    );
  }

  /**
   * fromAttribute
   * The mapping of an attribute #[JsonLd] of a class: a template by property ("offers.price" for a property of a
   * nested node), "<list>.<sub-property>" for the sub-properties of a list (of nodes, or of simple values:
   * "<list>.value").
   *
   * @param JsonLd              $attribute
   * @param JsonLdTypeInterface $type
   * @param string|null         $subType
   * @param TemplateParser      $templateParser
   *
   * @return self
   */
  public static function fromAttribute(JsonLd $attribute, JsonLdTypeInterface $type, ?string $subType, TemplateParser $templateParser): self
  {
    $values = [];
    $children = [];
    foreach ($attribute->values as $name => $template)
    {
      if (null !== $type->getProperty($name))
      {
        $values[$name] = PropertyValue::fromTemplate($template, $templateParser);
        continue;
      }
      foreach ($type->getProperties() as $property)
      {
        if ($property->hasItems() && str_starts_with($name, $property->name.'.'))
        {
          $children[$property->name][substr($name, \strlen($property->name) + 1)] = PropertyValue::fromTemplate($template, $templateParser);
          break;
        }
      }
    }
    foreach ($children as $name => $items)
    {
      $value = $values[$name] ?? new PropertyValue(ValueSource::Empty);
      $values[$name] = new PropertyValue($value->source, $value->variable, $value->text, $items);
    }

    return new self($type->getKey(), $subType, $values, null, $attribute->enabled);
  }

  /**
   * withOverrides
   * This mapping with the values of a mapping of a lower level (the pages chosen, then the URL): its values
   * replace the ones of the same properties, its sub-type and its source of list replace the ones of this mapping
   * when they are set, its state (enabled or disabled) and its target replace the ones of this mapping. The values of
   * this mapping that are kept are still read without the object when they come from a mapping of the site.
   *
   * @param MappingRow $page
   *
   * @return self
   */
  public function withOverrides(MappingRow $page): self
  {
    return new self(
      $this->typeKey,
      $page->subType ?? $this->subType,
      array_replace($this->values, $page->values),
      $page->listSource ?? $this->listSource,
      $page->enabled,
      $page->target,
      array_values(array_diff($this->isOfSite() ? array_keys($this->values) : $this->siteValues, array_keys($page->values))),
    );
  }

  /**
   * isOfSite
   * The mapping is a mapping of the site: its variables are read without the object of the page (only the variables
   * of the page and of the site exist for it, a variable of the object gives nothing).
   *
   * @return bool
   */
  public function isOfSite(): bool
  {
    return JsonLdMappingTarget::Site === $this->target;
  }

  /**
   * getValue
   *
   * @param string $name
   *
   * @return PropertyValue|null
   */
  public function getValue(string $name): ?PropertyValue
  {
    return $this->values[$name] ?? null;
  }
}

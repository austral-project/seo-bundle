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

namespace Austral\SeoBundle\Bridge\Admin;

use Austral\SeoBundle\Entity\Interfaces\JsonLdMappingInterface;
use Austral\SeoBundle\EntityManager\JsonLdMappingEntityManager;
use Austral\SeoBundle\Enum\JsonLdMappingTarget;
use Austral\SeoBundle\JsonLd\Catalog\JsonLdTypeRegistry;
use Austral\SeoBundle\JsonLd\Mapping\MappingResolver;
use Austral\SeoBundle\JsonLd\Mapping\MappingRow;
use Austral\SeoBundle\JsonLd\Mapping\PropertyValue;
use Austral\SeoBundle\JsonLd\Mapping\ValueSource;
use Austral\SeoBundle\Mapping\UrlObjectRegistry;

/**
 * Austral Json Ld Defaults.
 *
 * The structured data by default of the module "Structured data": the mappings written by the developers on the
 * entities with a URL (#[JsonLd], MappingResolver::attributeRows()), the types unknown or disabled in the
 * configuration left out, each one with the mapping of the module for every page of its class and every domain that
 * replaces it (customized), null when there is none, and else the enabled mapping of the same type that replaces it
 * anyway (a mapping of the site, or of every page of its class for one domain), null when there is none.
 * - rows(): the defaults, by "<class>|<type>" (list of the module: the defaults not customized, shown "replaced" when
 *   another mapping replaces them, JsonLdMappingAdmin);
 * - customize(): copies a default as a mapping of the module for every page of its class and every domain, saved:
 *   its sub-type, its values, its free texts in the translation of a language, its other fixed values (URL, date,
 *   number) in the mapping (JsonLdCustomizeAdmin, POST).
 * One query by class with defaults, one query for the mappings of the site.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @phpstan-type DefaultRow array{
 *   class: class-string,
 *   row: MappingRow,
 *   mapping: JsonLdMappingInterface|null,
 *   replacedBy: JsonLdMappingInterface|null,
 * }
 */
class JsonLdDefaults
{
  /**
   * JsonLdDefaults constructor
   *
   * @param JsonLdTypeRegistry         $typeRegistry
   * @param MappingResolver            $mappingResolver
   * @param JsonLdMappingEntityManager $jsonLdMappingEntityManager
   * @param UrlObjectRegistry<object>  $urlObjectRegistry
   */
  public function __construct(
    private readonly JsonLdTypeRegistry $typeRegistry,
    private readonly MappingResolver $mappingResolver,
    private readonly JsonLdMappingEntityManager $jsonLdMappingEntityManager,
    private readonly UrlObjectRegistry $urlObjectRegistry,
  ) {
  }

  /**
   * rows
   * The defaults of the entities with a URL, by "<class>|<type>", with the mapping of the module that customizes each
   * one (every page of the class, every domain), null when it is not customized, and the enabled mapping that replaces
   * it otherwise (of the site, the one of every domain first; else of every page of the class for one domain), null
   * when there is none.
   *
   * @return array<string, DefaultRow>
   */
  public function rows(): array
  {
    $rows = [];
    $siteMappings = null;
    foreach ($this->urlObjectRegistry->getClasses() as $class)
    {
      $attributeRows = array_filter($this->mappingResolver->attributeRows($class), fn (MappingRow $row): bool => $this->typeRegistry->has($row->typeKey));
      if ([] === $attributeRows)
      {
        continue;
      }
      $mappings = [];
      $replacements = [];
      foreach ($this->jsonLdMappingEntityManager->selectByObjectClass($class) as $mapping)
      {
        if (null === $mapping->getDomainId())
        {
          $mappings[(string) $mapping->getTypeKey()] ??= $mapping;
        }
        elseif ($mapping->getIsEnabled())
        {
          $replacements[(string) $mapping->getTypeKey()] ??= $mapping;
        }
      }
      $siteMappings ??= $this->siteMappings();
      foreach ($attributeRows as $typeKey => $row)
      {
        $rows["{$class}|{$typeKey}"] = [
          'class' => $class,
          'row' => $row,
          'mapping' => $mappings[$typeKey] ?? null,
          'replacedBy' => $siteMappings[$typeKey] ?? $replacements[$typeKey] ?? null,
        ];
      }
    }

    return $rows;
  }

  /**
   * customize
   * A mapping of the module for the class of a default and every domain, copied from it, saved.
   *
   * @param class-string $class
   * @param MappingRow   $row
   * @param string       $language Language of the free texts
   *
   * @return JsonLdMappingInterface
   */
  public function customize(string $class, MappingRow $row, string $language): JsonLdMappingInterface
  {
    $type = $this->typeRegistry->get($row->typeKey);
    $mapping = $this->jsonLdMappingEntityManager->createByLanguage($language);
    $mapping->setTarget(JsonLdMappingTarget::ObjectClass)
      ->setObjectClass($class)
      ->setTypeKey($row->typeKey)
      ->setSubType($row->subType)
      ->setIsEnabled($row->enabled);
    foreach ($row->values as $name => $value)
    {
      $property = $type?->getProperty($name);
      $value = null !== $property ? $value->withFixedValues($property) : $value;
      $mapping->setPropertyValue($name, $value->toArray());
      $this->copyTexts($mapping, $name, $value);
    }
    $this->jsonLdMappingEntityManager->update($mapping);

    return $mapping;
  }

  /**
   * siteMappings
   * The enabled mappings of the site, by type (the one of every domain first), in one query.
   *
   * @return array<string, JsonLdMappingInterface>
   */
  private function siteMappings(): array
  {
    $general = [];
    $domain = [];
    foreach ($this->jsonLdMappingEntityManager->selectForPage(null, null)['mappings'] as $mapping)
    {
      if ($mapping->getIsEnabled())
      {
        if (null === $mapping->getDomainId())
        {
          $general[(string) $mapping->getTypeKey()] ??= $mapping;
        }
        else
        {
          $domain[(string) $mapping->getTypeKey()] ??= $mapping;
        }
      }
    }

    return $general + $domain;
  }

  /**
   * copyTexts
   * The free texts of a value (and of its sub-properties) copied to the current translation of a mapping; the fixed
   * values are already in the values of the mapping.
   *
   * @param JsonLdMappingInterface $mapping
   * @param string                 $path
   * @param PropertyValue          $value
   *
   * @return void
   */
  private function copyTexts(JsonLdMappingInterface $mapping, string $path, PropertyValue $value): void
  {
    if (ValueSource::Text === $value->source && null !== $value->text && !$value->fixed)
    {
      $mapping->setText($path, $value->text);
    }
    foreach ($value->children as $name => $child)
    {
      $this->copyTexts($mapping, "{$path}.{$name}", $child);
    }
  }
}

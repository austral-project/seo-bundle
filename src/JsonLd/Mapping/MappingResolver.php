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
use Austral\SeoBundle\EntityManager\JsonLdMappingEntityManager;
use Austral\SeoBundle\Enum\JsonLdMappingTarget;
use Austral\SeoBundle\JsonLd\Catalog\JsonLdTypeInterface;
use Austral\SeoBundle\JsonLd\Catalog\JsonLdTypeRegistry;
use Austral\SeoBundle\JsonLd\JsonLdContext;
use Austral\SeoBundle\JsonLd\Variable\TemplateParser;
use Austral\SeoBundle\JsonLd\Variable\VariableCatalog;
use Austral\SeoBundle\JsonLd\Variable\VariableType;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Austral Mapping Resolver.
 *
 * The mappings of the JSON-LD of a page, one by type at most (never two Article), from the least to the most precise
 * (JsonLdMappingTarget):
 * 1. the attributes #[JsonLd] of the class of its object (the default of the developer);
 * 2. the mappings of the module "Structured data" for the site (every page, the pages without object included): the
 *    mapping of the domain of the page, else the mapping for every domain; it replaces the attribute of the same type;
 * 3. the mappings for every page of its class, the same way; they replace the ones of the site of the same type;
 * 4. the mappings of the class whose pages chosen include its object (all its languages and URLs), the one of the
 *    domain else the one for every domain: for a type already mapped, its values replace the ones of the same
 *    properties and its state (enabled or disabled) replaces the state of the type; a new type is added to the object;
 * 5. the mapping of the URL of the page (one language), the same way over the result.
 * A disabled mapping (attribute or module) removes its type; the types unknown or disabled in the configuration are
 * left out. A page reads the mappings of the site, of its class (every page, or the pages chosen that include its
 * object) and of its URLs only (one query by page, once by request, kernel.reset: never the mappings of the other
 * objects of the class; resolveObjectPage() reads an object the same way in the admin); a page without object (a page
 * of search, a controller of the application) reads the mappings of the site only. The admin (resolveClass(),
 * resolveObject()) reads every mapping of the site, of a class, of its pages chosen and of their URLs together (one
 * query by class), and a page whose class is already read that way costs no query. The texts are the ones of the
 * language of the page (none in another language: the property is then empty).
 * An attribute #[JsonLd] with an unknown type, an unknown property or an unknown variable is logged (warning, once
 * by class): the rest of the attribute is still used, the unknown parts are ignored.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @phpstan-type MappingIndex array{
 *   site: list<JsonLdMappingInterface>,
 *   class: list<JsonLdMappingInterface>,
 *   pages: array<string, list<JsonLdMappingInterface>>,
 *   urls: array<string, list<JsonLdMappingInterface>>,
 * }
 */
class MappingResolver implements ResetInterface
{
  /**
   * @var array<string, MappingIndex> mappings of the site, of the classes, of their pages chosen and of their URLs, by
   *                                  class
   */
  private array $classMappings = [];

  /**
   * @var array<string, MappingIndex> mappings of a page (the site, its class, the pages chosen that include its object,
   *                                  its URLs), by class and identifier
   */
  private array $pageMappings = [];

  /**
   * @var array<string, array<string, MappingRow>> mappings of the attributes by class, then by type
   */
  private array $attributeRows = [];

  /**
   * MappingResolver constructor
   *
   * @param JsonLdTypeRegistry         $typeRegistry
   * @param JsonLdMappingEntityManager $jsonLdMappingEntityManager
   * @param TemplateParser             $templateParser
   * @param VariableCatalog|null       $variableCatalog            Checks the variables of the attributes #[JsonLd]
   * @param LoggerInterface|null       $logger
   */
  public function __construct(
    private readonly JsonLdTypeRegistry $typeRegistry,
    private readonly JsonLdMappingEntityManager $jsonLdMappingEntityManager,
    private readonly TemplateParser $templateParser,
    private readonly ?VariableCatalog $variableCatalog = null,
    private readonly ?LoggerInterface $logger = null,
  ) {
  }

  /**
   * resolve
   * The enabled mappings of a page, by type.
   *
   * @param JsonLdContext $context
   *
   * @return array<string, MappingRow>
   */
  public function resolve(JsonLdContext $context): array
  {
    $urlParameter = $context->urlParameter;
    $class = $urlParameter?->getObjectClass();
    $objectId = null !== $class ? $urlParameter->getObjectId() : null;
    $language = $context->urlContext->language;
    $mappings = $this->pageMappings($class, $objectId);
    $rows = $this->rows($mappings, $class, $objectId, $context->urlContext->domainId, $language);
    if (null !== $urlParameter && !$urlParameter->getIsCreate())
    {
      $rows = $this->override($rows, $this->levelRows($mappings['urls'][$urlParameter->getId()] ?? [], null, $language));
    }

    return array_filter($rows, fn (MappingRow $row): bool => $row->enabled && $this->typeRegistry->has($row->typeKey));
  }

  /**
   * resolveClass
   * The mappings of every page of a class for a domain (null: a single domain), by type: the attributes, the mappings
   * of the site and of the class; the disabled ones included (they hide the type of a lower level).
   *
   * @param string      $class
   * @param string|null $domainId
   * @param string|null $language Language of the texts
   *
   * @return array<string, MappingRow>
   */
  public function resolveClass(string $class, ?string $domainId, ?string $language): array
  {
    return $this->rows($this->classMappings($class), $class, null, $domainId, $language);
  }

  /**
   * resolveObject
   * The mappings of an object for a domain, by type: the mappings of every page of its class (resolveClass()), with
   * the mappings of the class whose pages chosen include the object over them; the disabled ones included.
   *
   * @param string      $class
   * @param string|null $objectId Identifier of the object, null: the mappings of every page of the class only
   * @param string|null $domainId
   * @param string|null $language Language of the texts
   *
   * @return array<string, MappingRow>
   */
  public function resolveObject(string $class, ?string $objectId, ?string $domainId, ?string $language): array
  {
    return $this->rows($this->classMappings($class), $class, $objectId, $domainId, $language);
  }

  /**
   * resolveObjectPage
   * The mappings of an object for a domain, by type, as resolveObject(), read as a page reads them (one query for the
   * site, the class, the object and its URLs, once by request, never the mappings of the other objects of the class):
   * the summary of the structured data in the form of the object (JsonLdObjectLink); with a URL of the object, the
   * mapping of this URL over them; the disabled ones included.
   *
   * @param string      $class
   * @param string      $objectId
   * @param string|null $domainId
   * @param string|null $language       Language of the texts
   * @param string|null $urlParameterId A URL of the object, null: the mappings of the object only
   *
   * @return array<string, MappingRow>
   */
  public function resolveObjectPage(string $class, string $objectId, ?string $domainId, ?string $language, ?string $urlParameterId = null): array
  {
    $mappings = $this->pageMappings($class, $objectId);
    $rows = $this->rows($mappings, $class, $objectId, $domainId, $language);

    return null !== $urlParameterId ? $this->override($rows, $this->levelRows($mappings['urls'][$urlParameterId] ?? [], null, $language)) : $rows;
  }

  /**
   * attributeRows
   * The mappings of the attributes #[JsonLd] of a class and of its parents (the class first), by type; the types
   * unknown or disabled are left out. The unknown types, properties and variables are logged once.
   *
   * @param string $class
   *
   * @return array<string, MappingRow>
   */
  public function attributeRows(string $class): array
  {
    if (!isset($this->attributeRows[$class]))
    {
      $rows = [];
      $reflection = class_exists($class) ? new \ReflectionClass($class) : null;
      while ($reflection instanceof \ReflectionClass)
      {
        foreach ($reflection->getAttributes(JsonLd::class) as $reflectionAttribute)
        {
          $attribute = $reflectionAttribute->newInstance();
          $resolved = $this->typeRegistry->resolve($attribute->type);
          if (null === $resolved)
          {
            $this->warn($reflection->getName(), $attribute, [$attribute->type]);
            continue;
          }
          if (!isset($rows[$resolved[0]->getKey()]))
          {
            $this->check($class, $reflection->getName(), $attribute, $resolved[0]);
            $rows[$resolved[0]->getKey()] = MappingRow::fromAttribute($attribute, $resolved[0], $resolved[1], $this->templateParser);
          }
        }
        $reflection = $reflection->getParentClass();
      }
      $this->attributeRows[$class] = $rows;
    }

    return $this->attributeRows[$class];
  }

  /**
   * {@inheritDoc}
   */
  public function reset(): void
  {
    $this->classMappings = [];
    $this->pageMappings = [];
  }

  /**
   * rows
   * The mappings of a page for a domain, by type: the attributes of its class, then the mappings of the site and of
   * every page of its class (each one replaces the type of the level above it), with the mappings of the class whose
   * pages chosen include its object over them; the disabled ones included. A page without class: the mappings of the
   * site only.
   *
   * @param MappingIndex $mappings
   * @param string|null  $class
   * @param string|null  $objectId
   * @param string|null  $domainId
   * @param string|null  $language
   *
   * @return array<string, MappingRow>
   */
  private function rows(array $mappings, ?string $class, ?string $objectId, ?string $domainId, ?string $language): array
  {
    $rows = array_replace(null !== $class ? $this->attributeRows($class) : [], $this->levelRows($mappings['site'], $domainId, $language));
    if (null === $class)
    {
      return $rows;
    }
    $rows = array_replace($rows, $this->levelRows($mappings['class'], $domainId, $language));
    if (null === $objectId || '' === $objectId)
    {
      return $rows;
    }

    return $this->override($rows, $this->levelRows($mappings['pages'][$objectId] ?? [], $domainId, $language));
  }

  /**
   * pageMappings
   * The mappings of a page: the ones of the site, of its class (every page, or the pages chosen that include its
   * object) and of the URLs of its object, read in one query once by request (the mappings of the whole class when
   * they are already read, classMappings()); a page without class: the mappings of the site.
   *
   * @param string|null $class
   * @param string|null $objectId
   *
   * @return MappingIndex
   */
  private function pageMappings(?string $class, ?string $objectId): array
  {
    if (null !== $class && (isset($this->classMappings[$class]) || null === $objectId || '' === $objectId))
    {
      return $this->classMappings($class);
    }
    $key = ($class ?? '')."\0".($objectId ?? '');
    if (!isset($this->pageMappings[$key]))
    {
      $result = $this->jsonLdMappingEntityManager->selectForPage($class, $objectId);
      $chosen = $result['chosen'];
      $this->pageMappings[$key] = $this->index(
        $result['mappings'],
        static fn (JsonLdMappingInterface $mapping): array => isset($chosen[(string) $mapping->getId()]) ? [(string) $objectId] : [],
      );
    }

    return $this->pageMappings[$key];
  }

  /**
   * classMappings
   * The mappings of the site, of a class (every page of the class), of its pages chosen by identifier of object and of
   * the URLs of its objects by URL, read in one query once by request (the admin).
   *
   * @param string $class
   *
   * @return MappingIndex
   */
  private function classMappings(string $class): array
  {
    return $this->classMappings[$class] ??= $this->index(
      $this->jsonLdMappingEntityManager->selectAllByObjectClass($class),
      static fn (JsonLdMappingInterface $mapping): array => $mapping->getObjectIds(),
    );
  }

  /**
   * index
   * Mappings sorted by level (by their target): the mappings of the site, of every page of the class, of the pages
   * chosen by identifier of object and of the URLs by URL (a mapping of a URL without URL yet is left out).
   *
   * @param list<JsonLdMappingInterface>                   $list
   * @param \Closure(JsonLdMappingInterface): list<string> $objectIds The pages chosen of a mapping of a class
   *
   * @return MappingIndex
   */
  private function index(array $list, \Closure $objectIds): array
  {
    $mappings = ['site' => [], 'class' => [], 'pages' => [], 'urls' => []];
    foreach ($list as $mapping)
    {
      $target = $mapping->getTarget();
      if (JsonLdMappingTarget::Url === $target)
      {
        // A mapping of a URL without URL yet applies to no page
        $urlParameter = $mapping->getUrlParameter();
        if (null !== $urlParameter)
        {
          $mappings['urls'][$urlParameter->getId()][] = $mapping;
        }
        continue;
      }
      if (JsonLdMappingTarget::Site === $target)
      {
        $mappings['site'][] = $mapping;
        continue;
      }
      if (null === $mapping->getObjectClass())
      {
        continue;
      }
      $ids = $objectIds($mapping);
      if ([] === $ids)
      {
        $mappings['class'][] = $mapping;
      }
      foreach ($ids as $id)
      {
        $mappings['pages'][$id][] = $mapping;
      }
    }

    return $mappings;
  }

  /**
   * levelRows
   * The mappings of one level (the site, a class, the pages chosen, a URL) by type: the mapping of the domain replaces
   * the mapping for every domain of the same type; the first one by position of each kind; the mappings of another
   * domain are left out (a URL has a single domain: null keeps the mappings for every domain only).
   *
   * @param list<JsonLdMappingInterface> $mappings
   * @param string|null                  $domainId
   * @param string|null                  $language Language of the texts
   *
   * @return array<string, MappingRow>
   */
  private function levelRows(array $mappings, ?string $domainId, ?string $language): array
  {
    $general = [];
    $domain = [];
    foreach ($mappings as $mapping)
    {
      $typeKey = (string) $mapping->getTypeKey();
      if (null === $mapping->getDomainId() || null !== $mapping->getUrlParameter())
      {
        $general[$typeKey] ??= MappingRow::fromEntity($mapping, $language);
      }
      elseif (null !== $domainId && $mapping->getDomainId() === $domainId)
      {
        $domain[$typeKey] ??= MappingRow::fromEntity($mapping, $language);
      }
    }

    return array_replace($general, $domain);
  }

  /**
   * override
   * The mappings of a level with the mappings of a lower level over them: a type already mapped gets the values and
   * the state of the lower level (MappingRow::withOverrides()), a new type is added.
   *
   * @param array<string, MappingRow> $rows
   * @param array<string, MappingRow> $overrides
   *
   * @return array<string, MappingRow>
   */
  private function override(array $rows, array $overrides): array
  {
    foreach ($overrides as $typeKey => $override)
    {
      $rows[$typeKey] = isset($rows[$typeKey]) ? $rows[$typeKey]->withOverrides($override) : $override;
    }

    return $rows;
  }

  /**
   * check
   * Logs the properties and the variables of an attribute #[JsonLd] unknown for its type and its class.
   *
   * @param string              $class         Class of the pages
   * @param string              $declaredClass Class that declares the attribute (the class or a parent)
   * @param JsonLd              $attribute
   * @param JsonLdTypeInterface $type
   *
   * @return void
   */
  private function check(string $class, string $declaredClass, JsonLd $attribute, JsonLdTypeInterface $type): void
  {
    $objectClass = class_exists($class) ? $class : null;
    $unknown = [];
    foreach ($attribute->values as $name => $template)
    {
      $property = $type->getProperty($name);
      $itemClass = null;
      if (null === $property)
      {
        foreach ($type->getProperties() as $list)
        {
          if ($list->hasItems() && str_starts_with($name, $list->name.'.'))
          {
            $property = $list->getChild(substr($name, \strlen($list->name) + 1));
            $listVariable = $this->templateParser->singleVariable($attribute->values[$list->name] ?? '');
            $collection = null !== $listVariable ? $this->variableCatalog?->getVariable($listVariable, $objectClass) : null;
            $itemClass = VariableType::Collection === $collection?->type ? $collection->itemClass : null;
            break;
          }
        }
      }
      if (null === $property)
      {
        $unknown[] = $name;
        continue;
      }
      if (null !== $this->variableCatalog)
      {
        $known = array_keys($this->variableCatalog->getVariables($objectClass, $itemClass));
        foreach ($this->templateParser->unknownVariables($template, $known) as $variable)
        {
          $unknown[] = "{$name}: %{$variable}%";
        }
      }
    }
    if ([] !== $unknown)
    {
      $this->warn($declaredClass, $attribute, $unknown);
    }
  }

  /**
   * warn
   * Logs the unknown parts of an attribute #[JsonLd] (a warning: the page is still rendered).
   *
   * @param string       $declaredClass
   * @param JsonLd       $attribute
   * @param list<string> $unknown       The type, the properties or the variables unknown
   *
   * @return void
   */
  private function warn(string $declaredClass, JsonLd $attribute, array $unknown): void
  {
    $this->logger?->warning('The attribute #[JsonLd("{type}")] of {class} has an unknown type, property or variable, ignored: {unknown}', [
      'type' => $attribute->type,
      'class' => $declaredClass,
      'unknown' => implode(', ', $unknown),
    ]);
  }
}

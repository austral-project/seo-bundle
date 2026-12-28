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

use Austral\FormBundle\Field\NumberField;
use Austral\FormBundle\Field\SelectField;
use Austral\FormBundle\Field\TextareaField;
use Austral\FormBundle\Field\TextField;
use Austral\FormBundle\Layout\Group;
use Austral\FormBundle\Layout\LayoutNode;
use Austral\SeoBundle\Entity\Interfaces\JsonLdMappingInterface;
use Austral\SeoBundle\JsonLd\Catalog\JsonLdProperty;
use Austral\SeoBundle\JsonLd\Catalog\JsonLdTypeInterface;
use Austral\SeoBundle\JsonLd\Catalog\JsonLdTypeRegistry;
use Austral\SeoBundle\JsonLd\Mapping\ItemListLoader;
use Austral\SeoBundle\JsonLd\Mapping\ListSource;
use Austral\SeoBundle\JsonLd\Mapping\MappingResolver;
use Austral\SeoBundle\JsonLd\Mapping\MappingRow;
use Austral\SeoBundle\JsonLd\Mapping\OrderDirection;
use Austral\SeoBundle\JsonLd\Mapping\ValueSource;
use Austral\SeoBundle\JsonLd\Variable\Variable;
use Austral\SeoBundle\JsonLd\Variable\VariableCatalog;
use Austral\SeoBundle\JsonLd\Variable\VariableGroup;
use Austral\SeoBundle\JsonLd\Variable\VariableType;
use Austral\SeoBundle\Mapping\UrlObjectRegistry;
use Austral\SeoBundle\Validator\KnownVariables;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Austral Json Ld Mapping Fields.
 *
 * The fields of a mapping of the JSON-LD, in the module "Structured data" (JsonLdMappingAdmin), the only place where
 * the structured data are set:
 * - the targets of the module: the site, the types of page (classChoices()), the pages of a type of page
 *   (classObjectChoices(), the objects of the class with a URL, all their languages and URLs: the pages chosen, the
 *   page of a URL; existingObjectIds()), the objects of every type of page (objectChoices(), filter of the list; their
 *   value "<class>#<identifier>", parseObjectValue(), parseExistingObjectValue()), the URLs (one language);
 * - the types of JSON-LD, the coherent ones first (typeChoices()): the types of the attributes #[JsonLd] of the class
 *   and the types whose required properties can all be filled by a variable of the class;
 * - a group by property of the type (propertyGroups()): its source (the default, a variable, a text, automatic, empty;
 *   "empty" is not proposed for a required property, "automatic" only for an automatic property), its variable (only
 *   the variables of a type the property accepts, by group page / object / site) and its value: a free text translated
 *   by language (its variables checked by KnownVariables; one value by line for a list of texts), or a fixed value
 *   kept in the mapping, the same in every language (checked by PropertyType::isValidFixedValue(); one URL by line for
 *   a list of images; a select of its choices for a property chosen in a closed list, "a.@type"); for a list, the
 *   collection of the object and a group by sub-property, on the variables of the objects of the collection
 *   ("%item.…%", once the collection is saved); a property left on its default is not saved in the mapping;
 * - the source of the list of the types that use one (listSourceFields()): class, relation that filters the objects
 *   and its values, field of the order, direction, maximum.
 * The labels are translated here, composed by translation keys (json_ld.labels: a variable of a relation is
 * "<relation> › <field> (%name%)", a required property "<label> *").
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class JsonLdMappingFields
{
  /**
   * Value of the source "default of the type" (the property is not set in the mapping).
   */
  public const string SOURCE_DEFAULT = 'default';

  /**
   * Message of a source "variable" without variable (domain validators).
   */
  public const string MESSAGE_VARIABLE_REQUIRED = 'austral_seo.json_ld.variable_required';

  /**
   * Messages of an invalid fixed value, by type of property (domain validators).
   */
  public const array MESSAGES_INVALID_FIXED_VALUE = [
    'url' => 'austral_seo.json_ld.invalid_url',
    'image' => 'austral_seo.json_ld.invalid_url',
    'url_list' => 'austral_seo.json_ld.invalid_url',
    'image_list' => 'austral_seo.json_ld.invalid_url',
    'date' => 'austral_seo.json_ld.invalid_date',
    'number' => 'austral_seo.json_ld.invalid_number',
    'boolean' => 'austral_seo.json_ld.invalid_boolean',
  ];

  /**
   * Message of a value of the filter of a source of list that is not an object of the relation (domain validators).
   */
  public const string MESSAGE_FILTER_VALUE_UNKNOWN = 'austral_seo.json_ld.filter_value_unknown';

  /**
   * Choices at most of a select of objects (objects of the module, values of the filter of a list).
   */
  public const int CHOICES_LIMIT = 500;

  /**
   * Separator of the class and of the identifier of an object in its value (objectChoices()).
   */
  public const string OBJECT_SEPARATOR = '#';

  /**
   * JsonLdMappingFields constructor
   *
   * @param JsonLdTypeRegistry        $typeRegistry
   * @param VariableCatalog           $variableCatalog
   * @param MappingResolver           $mappingResolver
   * @param UrlObjectRegistry<object> $urlObjectRegistry
   * @param TranslatorInterface       $translator
   * @param ItemListLoader            $itemListLoader    Relations that filter a source of list
   * @param EntityManagerInterface    $entityManager     Objects of the selects
   * @param class-string              $urlParameterClass Entity of the URLs of the application
   */
  public function __construct(
    private readonly JsonLdTypeRegistry $typeRegistry,
    private readonly VariableCatalog $variableCatalog,
    private readonly MappingResolver $mappingResolver,
    private readonly UrlObjectRegistry $urlObjectRegistry,
    private readonly TranslatorInterface $translator,
    private readonly ItemListLoader $itemListLoader,
    private readonly EntityManagerInterface $entityManager,
    private readonly string $urlParameterClass,
  ) {
  }

  /**
   * classChoices
   * The types of page: the entities with a URL, by their key of link.
   *
   * @return array<string, string> label => class
   */
  public function classChoices(): array
  {
    $choices = [];
    foreach ($this->urlObjectRegistry->getClasses() as $class)
    {
      $choices[$this->classLabel($class)] = $class;
    }
    ksort($choices);

    return $choices;
  }

  /**
   * classLabel
   * The label of a type of page: the key of the links of its class (its short name by default).
   *
   * @param string|null $class
   *
   * @return string
   */
  public function classLabel(?string $class): string
  {
    if (null === $class)
    {
      return '';
    }
    $key = $this->urlObjectRegistry->getMapping($class)?->getKeyForObjectLink();

    return null !== $key && '' !== $key ? $key : (string) substr((string) strrchr('\\'.$class, '\\'), 1);
  }

  /**
   * objectChoices
   * The objects with a URL (all their languages and URLs), CHOICES_LIMIT at most by path of their first URL, the
   * object of the filter always included, keyed by their value "<class>#<identifier>" (two objects with the same name
   * are two choices): the label "<type of page> - <name or path>" by value, followed by "(<identifier>)" only when
   * another choice has the same label (the filter of the list).
   *
   * @param string|null $currentClass Class of the object of the filter
   * @param string|null $currentId    Identifier of the object of the filter
   *
   * @return array<string, string> value => label
   */
  public function objectChoices(?string $currentClass = null, ?string $currentId = null): array
  {
    $queryBuilder = $this->entityManager->createQueryBuilder()
      ->select('root.objectClass AS objectClass', 'root.objectId AS objectId', 'MIN(root.path) AS path', 'MIN(root.name) AS name')
      ->from($this->urlParameterClass, 'root')
      ->groupBy('root.objectClass')
      ->addGroupBy('root.objectId')
      ->orderBy('path', 'ASC')
      ->setMaxResults(self::CHOICES_LIMIT);
    $rows = $queryBuilder->getQuery()->getScalarResult();
    if (null !== $currentClass && null !== $currentId)
    {
      $rows[] = $this->entityManager->createQueryBuilder()
        ->select('root.objectClass AS objectClass', 'root.objectId AS objectId', 'MIN(root.path) AS path', 'MIN(root.name) AS name')
        ->from($this->urlParameterClass, 'root')
        ->where('root.objectClass = :objectClass')
        ->andWhere('root.objectId = :objectId')
        ->setParameter('objectClass', $currentClass)
        ->setParameter('objectId', $currentId)
        ->groupBy('root.objectClass')
        ->addGroupBy('root.objectId')
        ->getQuery()
        ->getOneOrNullResult() ?? ['objectClass' => $currentClass, 'objectId' => $currentId, 'path' => null, 'name' => null];
    }
    $entries = [];
    foreach ($rows as $row)
    {
      $class = \is_array($row) && \is_string($row['objectClass'] ?? null) ? $row['objectClass'] : null;
      $id = \is_array($row) && \is_scalar($row['objectId'] ?? null) ? (string) $row['objectId'] : null;
      if (null === $class || null === $id)
      {
        continue;
      }
      $name = \is_string($row['name'] ?? null) && '' !== $row['name'] ? $row['name'] : '/'.(\is_string($row['path'] ?? null) ? $row['path'] : '');
      $entries[$this->objectValue($class, $id)] ??= [
        'label' => $this->trans('json_ld.labels.objectChoice', ['%type%' => $this->classLabel($class), '%name%' => $name]),
        'id' => $id,
      ];
    }

    return $this->labelsOfHomonyms($entries);
  }

  /**
   * classObjectChoices
   * The pages of a type of page: its objects with a URL (all their languages and URLs), CHOICES_LIMIT at most by path
   * of their first URL, the objects of a mapping always included (an object without URL keeps its identifier as label),
   * keyed by their identifier: the label "<name or path>" by identifier, followed by "(<identifier>)" only when
   * another choice has the same label (two objects with the same name are two choices).
   *
   * @param string       $class
   * @param list<string> $currentIds The objects of the mapping
   *
   * @return array<string, string> identifier => label
   */
  public function classObjectChoices(string $class, array $currentIds = []): array
  {
    $select = fn (): QueryBuilder => $this->entityManager->createQueryBuilder()
      ->select('root.objectId AS objectId', 'MIN(root.path) AS path', 'MIN(root.name) AS name')
      ->from($this->urlParameterClass, 'root')
      ->where('root.objectClass = :objectClass')
      ->setParameter('objectClass', $class)
      ->groupBy('root.objectId');
    $rows = $select()->orderBy('path', 'ASC')->setMaxResults(self::CHOICES_LIMIT)->getQuery()->getScalarResult();
    $currentIds = array_values(array_filter($currentIds, static fn (string $id): bool => '' !== $id));
    if ([] !== $currentIds)
    {
      $rows = array_merge($rows, $select()->andWhere('root.objectId IN (:objectIds)')->setParameter('objectIds', $currentIds)->getQuery()->getScalarResult());
    }
    $entries = [];
    foreach ($rows as $row)
    {
      $id = \is_array($row) && \is_scalar($row['objectId'] ?? null) ? (string) $row['objectId'] : null;
      if (null === $id)
      {
        continue;
      }
      $name = \is_string($row['name'] ?? null) && '' !== $row['name'] ? $row['name'] : '/'.(\is_string($row['path'] ?? null) ? $row['path'] : '');
      $entries[$id] ??= ['label' => $name, 'id' => $id];
    }
    $choices = $this->labelsOfHomonyms($entries);
    foreach ($currentIds as $id)
    {
      $choices[$id] ??= $id;
    }

    return $choices;
  }

  /**
   * existingObjectIds
   * The identifiers among a list that are objects of a class with at least one URL (one query).
   *
   * @param string       $class
   * @param list<string> $ids
   *
   * @return list<string>
   */
  public function existingObjectIds(string $class, array $ids): array
  {
    if ([] === $ids)
    {
      return [];
    }
    $rows = $this->entityManager->createQueryBuilder()
      ->select('DISTINCT root.objectId AS objectId')
      ->from($this->urlParameterClass, 'root')
      ->where('root.objectClass = :objectClass')
      ->andWhere('root.objectId IN (:objectIds)')
      ->setParameter('objectClass', $class)
      ->setParameter('objectIds', $ids)
      ->getQuery()
      ->getScalarResult();
    $existing = [];
    foreach ($rows as $row)
    {
      if (\is_array($row) && \is_scalar($row['objectId'] ?? null))
      {
        $existing[] = (string) $row['objectId'];
      }
    }

    return $existing;
  }

  /**
   * objectValue
   * The value of an object in objectChoices().
   *
   * @param string $class
   * @param string $id
   *
   * @return string
   */
  public function objectValue(string $class, string $id): string
  {
    return $class.self::OBJECT_SEPARATOR.$id;
  }

  /**
   * parseObjectValue
   * The class and the identifier of a value of objectChoices() ("<class>#<identifier>"), null when the value is not
   * one: a class that is not a type of page (an entity with a URL), or no identifier.
   *
   * @param string $value
   *
   * @return array{0: string, 1: string}|null [class, identifier]
   */
  public function parseObjectValue(string $value): ?array
  {
    $parts = explode(self::OBJECT_SEPARATOR, $value, 2);
    if (!isset($parts[1]) || '' === $parts[1] || !\in_array($parts[0], $this->urlObjectRegistry->getClasses(), true))
    {
      return null;
    }

    return [$parts[0], $parts[1]];
  }

  /**
   * parseExistingObjectValue
   * The class and the identifier of a value of objectChoices() when it is an object with at least one URL (one query),
   * null otherwise (parseObjectValue(), or an object without URL: unknown, deleted).
   *
   * @param string $value
   *
   * @return array{0: string, 1: string}|null [class, identifier]
   */
  public function parseExistingObjectValue(string $value): ?array
  {
    $object = $this->parseObjectValue($value);
    if (null === $object)
    {
      return null;
    }
    $count = $this->entityManager->createQueryBuilder()
      ->select('COUNT(root.id)')
      ->from($this->urlParameterClass, 'root')
      ->where('root.objectClass = :objectClass')
      ->andWhere('root.objectId = :objectId')
      ->setParameter('objectClass', $object[0])
      ->setParameter('objectId', $object[1])
      ->getQuery()
      ->getSingleScalarResult();

    return (int) $count > 0 ? $object : null;
  }

  /**
   * typeChoices
   * The enabled types of JSON-LD, grouped (optgroups, translated): the coherent ones for the class first, then by
   * group of the catalog.
   *
   * @param string|null $objectClass
   *
   * @return array<string, array<string, string>> group label => (type label => key)
   */
  public function typeChoices(?string $objectClass): array
  {
    $suggested = $this->suggestedTypes($objectClass);
    $choices = [];
    foreach ($suggested as $type)
    {
      $choices[$this->trans('json_ld.groups.suggested')][$this->trans($type->getLabel())] = $type->getKey();
    }
    foreach ($this->typeRegistry->byGroup() as $types)
    {
      foreach ($types as $type)
      {
        if (!isset($suggested[$type->getKey()]))
        {
          $choices[$this->trans($type->getGroup()->label())][$this->trans($type->getLabel())] = $type->getKey();
        }
      }
    }

    return $choices;
  }

  /**
   * suggestedTypes
   * The types coherent with a class: the types of its attributes #[JsonLd], and the types whose every required
   * property without default (not automatic) can be filled by a variable of the object of the class (the variables
   * of the page and of the site fill every class, they do not make a type coherent).
   *
   * @param string|null $objectClass
   *
   * @return array<string, JsonLdTypeInterface> by key
   */
  public function suggestedTypes(?string $objectClass): array
  {
    if (null === $objectClass || !class_exists($objectClass))
    {
      return [];
    }
    $suggested = [];
    foreach (array_keys($this->mappingResolver->attributeRows($objectClass)) as $key)
    {
      $type = $this->typeRegistry->get($key);
      if (null !== $type)
      {
        $suggested[$key] = $type;
      }
    }
    $variables = $this->variableCatalog->getVariables($objectClass);
    foreach ($this->typeRegistry->all() as $key => $type)
    {
      $required = array_filter($type->getProperties(), static fn (JsonLdProperty $property): bool => $property->required && !$property->automatic && null === $property->default);
      if ([] === $required || isset($suggested[$key]))
      {
        continue;
      }
      $fillable = true;
      foreach ($required as $property)
      {
        $fillable = $fillable && isset($this->variableCatalog->compatible($variables, $property->type)[VariableGroup::Object->value]);
      }
      if ($fillable)
      {
        $suggested[$key] = $type;
      }
    }

    return $suggested;
  }

  /**
   * subTypeField
   * The sub-type of a type ("NewsArticle"), null for the type itself.
   *
   * @param JsonLdTypeInterface $type
   *
   * @return SelectField
   */
  public function subTypeField(JsonLdTypeInterface $type): SelectField
  {
    $choices = [];
    foreach ($type->getSubTypes() as $subType)
    {
      $choices[$subType] = $subType;
    }

    return SelectField::create('subType', $choices, [
      'label' => 'fields.jsonLdSubType.entitled',
      'helper' => 'fields.jsonLdSubType.information',
      'placeholder' => $type->getSchemaType(),
      'form_options' => ['choice_translation_domain' => false],
      'getter' => static fn (JsonLdMappingInterface $mapping): ?string => $mapping->getSubType(),
      'setter' => static function (JsonLdMappingInterface $mapping, mixed $subType): void {
        $mapping->setSubType(\is_string($subType) ? $subType : null);
      },
    ]);
  }

  /**
   * propertyGroups
   * A group by property of a type in a container (fieldset or group), for the mapping of the module: its source, its
   * variable and its value (propertyFields()); for a list whose source is a collection of the object, a group by
   * sub-property under it, on the variables of the objects of the collection.
   *
   * @param LayoutNode             $container
   * @param JsonLdTypeInterface    $type
   * @param JsonLdMappingInterface $mapping
   * @param string|null            $objectClass Class of the type of page, null for a page without class
   *
   * @return void
   */
  public function propertyGroups(LayoutNode $container, JsonLdTypeInterface $type, JsonLdMappingInterface $mapping, ?string $objectClass): void
  {
    $objectClass = null !== $objectClass && class_exists($objectClass) ? $objectClass : null;
    $variables = $this->variableCatalog->getVariables($objectClass);
    $itemClasses = $this->itemClasses($type, MappingRow::fromEntity($mapping, null), $objectClass);
    foreach ($type->getProperties() as $property)
    {
      $group = $container->addGroup("jsonLd_{$this->key($property->name)}", $this->propertyLabel($property));
      $itemClass = $itemClasses[$property->name] ?? null;
      if ($property->hasItems() && null !== $itemClass)
      {
        // One under the other, on the whole width: side by side, the fields of the sub-properties overlap
        $group->setDirection(Group::DIRECTION_COLUMN);
        $sourceGroup = $group->addGroup("jsonLd_{$this->key($property->name)}__source", false)
          ->setStyle(Group::STYLE_CARD);
        $this->propertyFields($sourceGroup, $property, $mapping, $variables, $objectClass, null, null);
        $sourceGroup->end();
        $itemVariables = $this->variableCatalog->getVariables($objectClass, $itemClass);
        foreach ($property->children as $child)
        {
          $childGroup = $group->addGroup("jsonLd_{$this->key($property->name)}__{$this->key($child->name)}", $this->propertyLabel($child))
            ->setStyle(Group::STYLE_CARD);
          $this->propertyFields($childGroup, $child, $mapping, $itemVariables, $objectClass, $property, $itemClass);
          $childGroup->end();
        }
      }
      else
      {
        $group->setStyle(Group::STYLE_CARD);
        $this->propertyFields($group, $property, $mapping, $variables, $objectClass, null, null);
      }
      $group->end();
    }
  }

  /**
   * itemClasses
   * The class of the objects of each list of a type whose source is a collection in a mapping, by property.
   *
   * @param JsonLdTypeInterface $type
   * @param MappingRow          $row
   * @param string|null         $objectClass
   *
   * @return array<string, class-string>
   */
  public function itemClasses(JsonLdTypeInterface $type, MappingRow $row, ?string $objectClass): array
  {
    $objectClass = null !== $objectClass && class_exists($objectClass) ? $objectClass : null;
    $classes = [];
    foreach ($type->getProperties() as $property)
    {
      $variable = $property->hasItems() ? $row->getValue($property->name)?->variable : null;
      $variable = null !== $variable ? $this->variableCatalog->getVariable($variable, $objectClass) : null;
      if (VariableType::Collection === $variable?->type && null !== $variable->itemClass)
      {
        $classes[$property->name] = $variable->itemClass;
      }
    }

    return $classes;
  }

  /**
   * listSourceFields
   * The source of the list of a mapping (types that use one): class of the objects, relation that filters them and
   * its values (one is enough), field of the order, direction, maximum. The relations, the values and the fields of the
   * order are the ones of the class saved (relations: ItemListLoader::filterFields(); values: CHOICES_LIMIT objects of
   * the relation at most, the ones saved included; fields of the order: the variables of text, date and number).
   * The values of the filter are emptied when the class or the relation changes (in the same request too: the values
   * submitted were chosen for the relation saved), and each one must be an object of the class of the relation.
   *
   * @param LayoutNode             $container
   * @param JsonLdMappingInterface $mapping
   *
   * @return void
   */
  public function listSourceFields(LayoutNode $container, JsonLdMappingInterface $mapping): void
  {
    $source = ListSource::fromArray($mapping->getListSource());
    $orderChoices = [];
    $filterChoices = [];
    $filterValueChoices = [];
    if (null !== $source)
    {
      foreach ($this->variableCatalog->getVariables($source->class) as $variable)
      {
        if (VariableGroup::Object === $variable->group && null !== $variable->path && !str_contains($variable->path, '.') && !$variable->file
          && \in_array($variable->type, [VariableType::Text, VariableType::Date, VariableType::Number], true))
        {
          $orderChoices[$this->variableLabel($variable)] = $variable->path;
        }
      }
      foreach (array_keys($this->itemListLoader->filterFields($source->class)) as $field)
      {
        $filterChoices[$this->trans("fields.{$field}.entitled")] = $field;
      }
      $target = null !== $source->filterField ? $this->itemListLoader->filterFields($source->class)[$source->filterField] ?? null : null;
      $filterValueChoices = null !== $target ? $this->entityChoices($target, $source->filterValues) : [];
    }
    $setter = static function (JsonLdMappingInterface $mapping, string $key, mixed $value): void {
      $values = $mapping->getListSource() ?? [];
      // The values of the filter are identifiers of the objects of the relation of the class: they mean nothing for
      // another class or another relation, so they are emptied when one of them changes
      if (\in_array($key, ['class', 'filterField'], true) && ($values[$key] ?? null) !== $value)
      {
        $values['filterValues'] = [];
      }
      $values[$key] = $value;
      $mapping->setListSource(\is_string($values['class'] ?? null) && '' !== $values['class'] ? ListSource::fromArray($values)?->toArray() : null);
    };
    // The values submitted were chosen among the objects of the relation saved: kept only when the class and the
    // relation did not change in the same request
    $sameRelation = static function (JsonLdMappingInterface $mapping) use ($source): bool {
      $current = ListSource::fromArray($mapping->getListSource());

      return null !== $source && null !== $current && $current->class === $source->class && $current->filterField === $source->filterField;
    };
    $container->add(SelectField::create('listSourceClass', $this->classChoices(), [
      'label' => 'fields.jsonLdListSourceClass.entitled',
      'helper' => 'fields.jsonLdListSourceClass.information',
      'form_options' => ['choice_translation_domain' => false],
      'getter' => static fn (JsonLdMappingInterface $mapping): ?string => $source?->class,
      'setter' => static fn (JsonLdMappingInterface $mapping, mixed $value) => $setter($mapping, 'class', \is_string($value) ? $value : null),
    ]))
      ->add(SelectField::create('listSourceFilterField', $filterChoices, [
        'label' => 'fields.jsonLdListSourceFilterField.entitled',
        'helper' => 'fields.jsonLdListSourceFilterField.information',
        'form_options' => ['choice_translation_domain' => false],
        'getter' => static fn (JsonLdMappingInterface $mapping): ?string => $source?->filterField,
        'setter' => static fn (JsonLdMappingInterface $mapping, mixed $value) => $setter($mapping, 'filterField', \is_string($value) ? $value : null),
      ]))
      ->add(SelectField::create('listSourceFilterValues', $filterValueChoices, [
        'label' => 'fields.jsonLdListSourceFilterValues.entitled',
        'helper' => 'fields.jsonLdListSourceFilterValues.information',
        'multiple' => true,
        'form_options' => ['choice_translation_domain' => false],
        'getter' => static fn (JsonLdMappingInterface $mapping): array => $source->filterValues ?? [],
        'setter' => static fn (JsonLdMappingInterface $mapping, mixed $value) => $setter($mapping, 'filterValues', \is_array($value) && $sameRelation($mapping) ? array_values($value) : []),
        'constraints' => [new Callback(callback: function (mixed $value, ExecutionContextInterface $context): void {
          $mapping = $this->formObject($context);
          if ($mapping instanceof JsonLdMappingInterface && !$this->filterValuesExist(ListSource::fromArray($mapping->getListSource())))
          {
            $context->buildViolation(self::MESSAGE_FILTER_VALUE_UNKNOWN)->setTranslationDomain('validators')->addViolation();
          }
        })],
      ]))
      ->add(SelectField::create('listSourceOrderField', $orderChoices, [
        'label' => 'fields.jsonLdListSourceOrderField.entitled',
        'form_options' => ['choice_translation_domain' => false],
        'getter' => static fn (JsonLdMappingInterface $mapping): ?string => $source?->orderField,
        'setter' => static fn (JsonLdMappingInterface $mapping, mixed $value) => $setter($mapping, 'orderField', \is_string($value) ? $value : null),
      ]))
      ->add(SelectField::create('listSourceOrderDirection', [
        OrderDirection::Desc->label() => OrderDirection::Desc->value,
        OrderDirection::Asc->label() => OrderDirection::Asc->value,
      ], [
        'label' => 'fields.jsonLdListSourceOrderDirection.entitled',
        'getter' => static fn (JsonLdMappingInterface $mapping): string => ($source->orderDirection ?? OrderDirection::Desc)->value,
        'setter' => static fn (JsonLdMappingInterface $mapping, mixed $value) => $setter($mapping, 'orderDirection', (OrderDirection::tryFrom(\is_string($value) ? $value : '') ?? OrderDirection::Desc)->value),
      ]))
      ->add(NumberField::create('listSourceLimit', [
        'label' => 'fields.jsonLdListSourceLimit.entitled',
        'attr' => ['min' => 1, 'max' => ListSource::MAX_LIMIT],
        'getter' => static fn (JsonLdMappingInterface $mapping): int => $source->limit ?? ListSource::DEFAULT_LIMIT,
        'setter' => static fn (JsonLdMappingInterface $mapping, mixed $value) => $setter($mapping, 'limit', is_numeric($value) ? (int) $value : ListSource::DEFAULT_LIMIT),
      ]));
  }

  /**
   * propertyLabel
   * The label of a property, "*" added for a required one.
   *
   * @param JsonLdProperty $property
   *
   * @return string
   */
  public function propertyLabel(JsonLdProperty $property): string
  {
    return $property->required ? $this->trans('json_ld.labels.required', ['%label%' => $this->trans($property->label())]) : $this->trans($property->label());
  }

  /**
   * variableLabel
   * The translated label of a variable: "<relation> › <field> (%name%)".
   *
   * @param Variable $variable
   *
   * @return string
   */
  public function variableLabel(Variable $variable): string
  {
    $label = $this->trans($variable->label);
    if (null !== $variable->parentLabel)
    {
      $label = $this->trans('json_ld.labels.relationField', ['%relation%' => $this->trans($variable->parentLabel), '%field%' => $label]);
    }

    return $this->trans('json_ld.labels.variable', ['%label%' => $label, '%variable%' => $variable->getTemplate()]);
  }

  /**
   * typeLabel
   * The translated label of a type of the catalog, its key when it is unknown.
   *
   * @param string $typeKey
   *
   * @return string
   */
  public function typeLabel(string $typeKey): string
  {
    $type = $this->typeRegistry->get($typeKey);

    return null !== $type ? $this->trans($type->getLabel()) : $typeKey;
  }

  /**
   * propertyFields
   * The source, the variable and the value of a property (or of a sub-property of a list).
   *
   * @param LayoutNode              $group
   * @param JsonLdProperty          $property
   * @param JsonLdMappingInterface  $mapping     The mapping of the form
   * @param array<string, Variable> $variables   The variables proposed
   * @param string|null             $objectClass
   * @param JsonLdProperty|null     $list        The list of a sub-property
   * @param class-string|null       $itemClass   Class of the objects of the list
   *
   * @return void
   */
  private function propertyFields(LayoutNode $group, JsonLdProperty $property, JsonLdMappingInterface $mapping, array $variables, ?string $objectClass, ?JsonLdProperty $list, ?string $itemClass): void
  {
    $name = null !== $list ? "{$this->key($list->name)}__{$this->key($property->name)}" : $this->key($property->name);
    $textPath = null !== $list ? "{$list->name}.{$property->name}" : $property->name;
    $readValue = fn (): ?array => $this->readValue($mapping, $property, $list);
    $writeValue = function (?array $value) use ($mapping, $property, $list): void {
      $this->writeValue($mapping, $property, $list, $value);
    };

    $sources = [$this->defaultLabel($property) => self::SOURCE_DEFAULT];
    if (!$property->hasChoices())
    {
      $sources[$this->trans(ValueSource::Variable->label())] = ValueSource::Variable->value;
    }
    if (!$property->isList())
    {
      $sources[$this->trans(ValueSource::Text->label())] = ValueSource::Text->value;
    }
    if ($property->automatic)
    {
      $sources[$this->trans(ValueSource::Automatic->label())] = ValueSource::Automatic->value;
    }
    if (!$property->required)
    {
      $sources[$this->trans(ValueSource::Empty->label())] = ValueSource::Empty->value;
    }
    $group->add(SelectField::create("jsonLdSource_{$name}", $sources, [
      'label' => 'fields.jsonLdSource.entitled',
      'required' => true,
      'form_options' => ['choice_translation_domain' => false],
      'getter' => static fn (object $object): string => \is_string($readValue()['source'] ?? null) ? $readValue()['source'] : self::SOURCE_DEFAULT,
      'setter' => static function (object $object, mixed $source) use ($readValue, $writeValue): void {
        if (!\is_string($source) || self::SOURCE_DEFAULT === $source)
        {
          $writeValue(null);

          return;
        }
        $writeValue(['source' => $source] + ($readValue() ?? []));
      },
    ]));

    if ($property->hasChoices())
    {
      $group->add($this->choiceField($name, $property, $readValue, $writeValue));

      return;
    }
    $variableChoices = [];
    foreach ($this->variableCatalog->compatible($variables, $property->type) as $groupKey => $groupVariables)
    {
      foreach ($groupVariables as $variable)
      {
        $variableChoices[$this->trans(VariableGroup::from($groupKey)->label())][$this->variableLabel($variable)] = $variable->name;
      }
    }
    $group->add(SelectField::create("jsonLdVariable_{$name}", $variableChoices, [
      'label' => 'fields.jsonLdVariable.entitled',
      'form_options' => ['choice_translation_domain' => false],
      'getter' => static fn (object $object): ?string => \is_string($readValue()['variable'] ?? null) ? $readValue()['variable'] : null,
      'setter' => static function (object $object, mixed $variable) use ($readValue, $writeValue): void {
        $value = $readValue();
        if (null !== $value)
        {
          $value['variable'] = \is_string($variable) ? $variable : null;
          $writeValue(array_filter($value, static fn (mixed $one): bool => null !== $one));
        }
      },
      'constraints' => [new Callback(callback: static function (mixed $variable, ExecutionContextInterface $context) use ($readValue): void {
        if (ValueSource::Variable->value === ($readValue()['source'] ?? null) && (null === $variable || '' === $variable))
        {
          $context->buildViolation(self::MESSAGE_VARIABLE_REQUIRED)->setTranslationDomain('validators')->addViolation();
        }
      })],
    ]));

    if ($property->isList())
    {
      return;
    }
    if ($property->isTranslated())
    {
      $options = [
        'label' => 'fields.jsonLdText.entitled',
        'helper' => $property->type->isValueList() ? 'fields.jsonLdTextList.information' : 'fields.jsonLdText.information',
        'attr' => ['autocomplete' => 'off'],
        'constraints' => [new KnownVariables($objectClass, $itemClass)],
        'getter' => static fn (object $object): ?string => $mapping->getText($textPath),
        'setter' => static function (object $object, mixed $text) use ($mapping, $textPath): void {
          $mapping->setText($textPath, \is_string($text) && '' !== trim($text) ? $text : null);
        },
      ];
      $group->add($property->type->isValueList() ? TextareaField::create("jsonLdText_{$name}", TextareaField::HEIGHT_MIDDLE, $options) : TextField::create("jsonLdText_{$name}", $options));

      return;
    }
    $options = [
      'label' => 'fields.jsonLdFixedValue.entitled',
      'helper' => $property->type->isValueList() ? 'fields.jsonLdImageList.information' : 'fields.jsonLdFixedValue.information',
      'attr' => ['autocomplete' => 'off'],
      'constraints' => [$this->fixedValueConstraint($property)],
      'getter' => static fn (object $object): ?string => \is_string($readValue()['value'] ?? null) ? $readValue()['value'] : null,
      'setter' => static function (object $object, mixed $fixed) use ($readValue, $writeValue): void {
        $value = $readValue();
        if (null !== $value)
        {
          $value['value'] = \is_string($fixed) && '' !== trim($fixed) ? trim($fixed) : null;
          $writeValue(array_filter($value, static fn (mixed $one): bool => null !== $one));
        }
      },
    ];
    $group->add($property->type->isValueList() ? TextareaField::create("jsonLdText_{$name}", TextareaField::HEIGHT_MIDDLE, $options) : TextField::create("jsonLdText_{$name}", $options));
  }

  /**
   * choiceField
   * The fixed value of a property chosen in a closed list (JsonLdProperty::nodeType()): a select of its choices, kept
   * in the mapping (the same in every language).
   *
   * @param string                                   $name       Part of the name of the field
   * @param JsonLdProperty                           $property
   * @param \Closure(): ?array<array-key, mixed>     $readValue
   * @param \Closure(?array<array-key, mixed>): void $writeValue
   *
   * @return SelectField
   */
  private function choiceField(string $name, JsonLdProperty $property, \Closure $readValue, \Closure $writeValue): SelectField
  {
    return SelectField::create("jsonLdText_{$name}", array_combine($property->choices, $property->choices), [
      'label' => 'fields.jsonLdFixedValue.entitled',
      'form_options' => ['choice_translation_domain' => false],
      'getter' => static fn (object $object): ?string => \in_array($readValue()['value'] ?? null, $property->choices, true) ? (string) $readValue()['value'] : null,
      'setter' => static function (object $object, mixed $choice) use ($readValue, $writeValue, $property): void {
        $value = $readValue();
        if (null !== $value)
        {
          $value['value'] = \is_string($choice) && \in_array($choice, $property->choices, true) ? $choice : null;
          $writeValue(array_filter($value, static fn (mixed $one): bool => null !== $one));
        }
      },
    ]);
  }

  /**
   * fixedValueConstraint
   * The check of the fixed value of a property that takes no free text (PropertyType::isValidFixedValue()).
   *
   * @param JsonLdProperty $property
   *
   * @return Callback
   */
  private function fixedValueConstraint(JsonLdProperty $property): Callback
  {
    return new Callback(callback: static function (mixed $value, ExecutionContextInterface $context) use ($property): void {
      if (\is_string($value) && !$property->type->isValidFixedValue($value))
      {
        $context->buildViolation(self::MESSAGES_INVALID_FIXED_VALUE[$property->type->value] ?? 'austral_seo.json_ld.invalid_url')
          ->setTranslationDomain('validators')
          ->addViolation();
      }
    });
  }

  /**
   * formObject
   * The object of the form of a field being validated (the mapping of the module), null when it cannot be found.
   *
   * @param ExecutionContextInterface $context
   *
   * @return object|null
   */
  private function formObject(ExecutionContextInterface $context): ?object
  {
    $form = $context->getObject();
    $data = $form instanceof FormInterface ? $form->getParent()?->getData() : null;

    return \is_object($data) ? $data : null;
  }

  /**
   * readValue
   * The value saved of a property (or of a sub-property of a list), null when it keeps the default.
   *
   * @param JsonLdMappingInterface $mapping
   * @param JsonLdProperty         $property
   * @param JsonLdProperty|null    $list
   *
   * @return array<array-key, mixed>|null
   */
  private function readValue(JsonLdMappingInterface $mapping, JsonLdProperty $property, ?JsonLdProperty $list): ?array
  {
    if (null === $list)
    {
      return $mapping->getPropertyValue($property->name);
    }
    $items = $mapping->getPropertyValue($list->name)['items'] ?? null;
    $value = \is_array($items) ? ($items[$property->name] ?? null) : null;

    return \is_array($value) ? $value : null;
  }

  /**
   * writeValue
   * Saves the value of a property (or of a sub-property of a list, when the list has a value), null to keep the
   * default.
   *
   * @param JsonLdMappingInterface       $mapping
   * @param JsonLdProperty               $property
   * @param JsonLdProperty|null          $list
   * @param array<array-key, mixed>|null $value
   *
   * @return void
   */
  private function writeValue(JsonLdMappingInterface $mapping, JsonLdProperty $property, ?JsonLdProperty $list, ?array $value): void
  {
    if (null === $list)
    {
      // The values of the sub-properties are kept when the source of the list changes
      $items = $mapping->getPropertyValue($property->name)['items'] ?? null;
      $mapping->setPropertyValue($property->name, null !== $value && \is_array($items) ? $value + ['items' => $items] : $value);

      return;
    }
    $listValue = $mapping->getPropertyValue($list->name);
    if (null === $listValue)
    {
      return;
    }
    $items = \is_array($listValue['items'] ?? null) ? $listValue['items'] : [];
    if (null === $value)
    {
      unset($items[$property->name]);
    }
    else
    {
      $items[$property->name] = $value;
    }
    $listValue['items'] = $items;
    if ([] === $items)
    {
      unset($listValue['items']);
    }
    $mapping->setPropertyValue($list->name, $listValue);
  }

  /**
   * filterValuesExist
   * Whether every value of the filter of a source of list is an object of the class of its relation (one query IN);
   * true without filter. A relation that is not one of ItemListLoader::filterFields() of the class has no valid value.
   *
   * @param ListSource|null $source
   *
   * @return bool
   */
  private function filterValuesExist(?ListSource $source): bool
  {
    if (null === $source || [] === $source->filterValues)
    {
      return true;
    }
    $target = null !== $source->filterField ? $this->itemListLoader->filterFields($source->class)[$source->filterField] ?? null : null;
    if (null === $target)
    {
      return false;
    }
    $metadata = $this->entityManager->getClassMetadata($target);
    $identifier = $metadata->getSingleIdentifierFieldName();
    $numeric = \in_array($metadata->getTypeOfField($identifier), ['integer', 'smallint', 'bigint'], true);
    $values = [];
    foreach ($source->filterValues as $value)
    {
      if ($numeric && 1 !== preg_match('/^-?\d+$/', $value))
      {
        return false;
      }
      $values[] = $numeric ? (int) $value : $value;
    }
    $found = $this->entityManager->createQueryBuilder()
      ->select("COUNT(DISTINCT root.{$identifier})")
      ->from($target, 'root')
      ->where("root.{$identifier} IN (:ids)")
      ->setParameter('ids', $values)
      ->getQuery()
      ->getSingleScalarResult();

    return (int) $found === \count(array_unique($values));
  }

  /**
   * entityChoices
   * The objects of an entity for a select: CHOICES_LIMIT at most, the identifiers given always included, their label
   * (the object as a text, else its identifier) by identifier.
   *
   * @param class-string $class
   * @param list<string> $ids   Identifiers always included
   *
   * @return array<string, string> label => identifier
   */
  private function entityChoices(string $class, array $ids): array
  {
    $metadata = $this->entityManager->getClassMetadata($class);
    $identifier = $metadata->getSingleIdentifierFieldName();
    $objects = $this->entityManager->createQueryBuilder()
      ->select('root')
      ->from($class, 'root')
      ->setMaxResults(self::CHOICES_LIMIT)
      ->getQuery()
      ->getResult();
    if ([] !== $ids)
    {
      $objects = array_merge(\is_array($objects) ? $objects : [], (array) $this->entityManager->createQueryBuilder()
        ->select('root')
        ->from($class, 'root')
        ->where("root.{$identifier} IN (:ids)")
        ->setParameter('ids', $ids)
        ->getQuery()
        ->getResult());
    }
    $choices = [];
    foreach (\is_array($objects) ? $objects : [] as $object)
    {
      $id = \is_object($object) ? $metadata->getIdentifierValues($object)[$identifier] ?? null : null;
      if (!\is_scalar($id) && !$id instanceof \Stringable)
      {
        continue;
      }
      $label = $object instanceof \Stringable && '' !== (string) $object ? (string) $object : (string) $id;
      $choices[$this->trans('json_ld.labels.entityChoice', ['%label%' => $label, '%id%' => (string) $id])] = (string) $id;
    }

    return $choices;
  }

  /**
   * labelsOfHomonyms
   * The labels of choices by value, the identifier added only to the labels given to more than one choice.
   *
   * @param array<array-key, array{label: string, id: string}> $entries value => label and identifier of its object
   *
   * @return array<string, string> value => label
   */
  private function labelsOfHomonyms(array $entries): array
  {
    $counts = array_count_values(array_column($entries, 'label'));
    $choices = [];
    foreach ($entries as $value => $entry)
    {
      $choices[(string) $value] = $counts[$entry['label']] > 1
        ? $this->trans('json_ld.labels.withIdentifier', ['%label%' => $entry['label'], '%id%' => $entry['id']])
        : $entry['label'];
    }

    return $choices;
  }

  /**
   * defaultLabel
   * The label of the source "default" of a property, with its default: "Default of the type (%page.title%)",
   * "Default of the type (Automatic)", "Default of the type" without one.
   *
   * @param JsonLdProperty $property
   *
   * @return string
   */
  private function defaultLabel(JsonLdProperty $property): string
  {
    $label = $this->trans('json_ld.sources.'.self::SOURCE_DEFAULT);
    $default = $property->automatic ? $this->trans(ValueSource::Automatic->label()) : $property->default;

    return null !== $default ? $this->trans('json_ld.labels.withDefault', ['%label%' => $label, '%default%' => $default]) : $label;
  }

  /**
   * key
   * A name of property as a part of a name of field ("acceptedAnswer.text" gives "acceptedAnswer_text",
   * "itemReviewed.@type" gives "itemReviewed_type").
   *
   * @param string $name
   *
   * @return string
   */
  private function key(string $name): string
  {
    return str_replace(['.', '@'], ['_', ''], $name);
  }

  /**
   * trans
   *
   * @param string                $key
   * @param array<string, string> $parameters
   *
   * @return string
   */
  private function trans(string $key, array $parameters = []): string
  {
    return $this->translator->trans($key, $parameters, 'austral');
  }
}

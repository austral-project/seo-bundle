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

use Austral\SeoBundle\Index\UrlIndex;
use Austral\SeoBundle\JsonLd\Variable\ObjectVariableDiscoverer;
use Austral\SeoBundle\JsonLd\Variable\VariableGroup;
use Austral\SeoBundle\JsonLd\Variable\VariableType;
use Austral\SeoBundle\Mapping\UrlObjectRegistry;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\QueryBuilder;
use Psr\Log\LoggerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Austral Item List Loader.
 *
 * The objects of the list of a page (BuildContext::getItems()), from the first source that gives them:
 * 1. the list given by the controller of the page (JsonLdItemList);
 * 2. the resolvers of the lists of the pages (ItemListResolverInterface, by priority of their tag): the first one that
 *    handles the page (a resolver that throws is logged and skipped);
 * 3. the source of list of the mapping (ListSource): the objects of an entity with a URL whose URL is published and
 *    not protected in the context of the page (read in the index of the URLs, without query), filtered by a relation
 *    of the class on one or several objects (filterFields(): a closed list, never a relation to a user account), in
 *    the order of a field of text, date or number of the class (one of its variables, never another field).
 * Every source keeps only the objects whose URL is published and not protected in the context of the page, then at
 * most the limit of the source of list (ListSource::MAX_LIMIT without source): the filter comes before the limit, so a
 * draft or a protected page never takes the place of a published object. The list of the controller and the list of a
 * resolver can give more objects than the limit (a resolver receives the limit, but may ignore it): they are read
 * until "limit" objects are kept, ITEMS_READ_MAX values read at most (the index of the URLs, no query). ItemListType
 * checks the objects again (defense in depth).
 * Source of the admin: without field of order nor filter, the first URLs of the index, one query (IN on "limit"
 * identifiers at most); with a filter, the identifiers of the index read by pages of SCAN_BATCH, the order of the
 * index kept; with a field of order, the identifiers of the class read in that order by pages of SCAN_BATCH: at most
 * SCAN_MAX_BATCHES pages, the published ones kept until "limit", then one query on them; never a query with every
 * identifier of the class. The fields and the relation are checked on the metadata of the class, the values of the
 * filter are parameters of the query.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class ItemListLoader
{
  /**
   * Identifiers read by query when the list has a field of order or a filter.
   */
  public const int SCAN_BATCH = 500;

  /**
   * Queries of identifiers at most for a list with a field of order or a filter (the published objects found until
   * then).
   */
  public const int SCAN_MAX_BATCHES = 20;

  /**
   * Values read at most in the list of the controller or of a resolver to keep "limit" published objects.
   */
  public const int ITEMS_READ_MAX = 1000;

  /**
   * ItemListLoader constructor
   *
   * @param JsonLdItemList                      $jsonLdItemList
   * @param UrlIndex<object>                    $urlIndex
   * @param UrlObjectRegistry<object>           $urlObjectRegistry
   * @param ObjectVariableDiscoverer            $objectVariableDiscoverer
   * @param EntityManagerInterface              $entityManager
   * @param iterable<ItemListResolverInterface> $itemListResolvers        By priority (tag austral_seo.json_ld_item_list_resolver)
   * @param LoggerInterface|null                $logger
   */
  public function __construct(
    private readonly JsonLdItemList $jsonLdItemList,
    private readonly UrlIndex $urlIndex,
    private readonly UrlObjectRegistry $urlObjectRegistry,
    private readonly ObjectVariableDiscoverer $objectVariableDiscoverer,
    private readonly EntityManagerInterface $entityManager,
    private readonly iterable $itemListResolvers = [],
    private readonly ?LoggerInterface $logger = null,
  ) {
  }

  /**
   * load
   * The objects of the list of the page, none without list.
   *
   * @param BuildContext $context
   *
   * @return list<object>
   */
  public function load(BuildContext $context): array
  {
    $source = $context->mapping->listSource;
    $limit = $source->limit ?? ListSource::MAX_LIMIT;
    $items = $this->jsonLdItemList->getItems();
    if (null !== $items)
    {
      return $this->objectsOf($items, $limit, $context);
    }
    foreach ($this->itemListResolvers as $resolver)
    {
      try
      {
        $resolved = $resolver->resolve($context->getPage(), $limit);
      }
      catch (\Throwable $exception)
      {
        $this->logger?->error('The resolver {resolver} of the lists of the pages failed on the page {url}: {message}', [
          'resolver' => $resolver::class,
          'url' => $context->getPage()->url,
          'message' => $exception->getMessage(),
          'exception' => $exception,
        ]);
        continue;
      }
      if (null !== $resolved)
      {
        return $this->objectsOf($resolved, $limit, $context);
      }
    }

    return null !== $source ? $this->loadSource($source, $context) : [];
  }

  /**
   * filterFields
   * The relations of a class that can filter a source of list: its associations, except the ones to a user account
   * (UserInterface), by name, with the class of their objects.
   *
   * @param string $class
   *
   * @return array<string, class-string>
   */
  public function filterFields(string $class): array
  {
    if (!class_exists($class) || $this->entityManager->getMetadataFactory()->isTransient($class))
    {
      return [];
    }
    $metadata = $this->entityManager->getClassMetadata($class);
    $fields = [];
    foreach ($metadata->getAssociationNames() as $name)
    {
      $target = $metadata->getAssociationTargetClass($name);
      if (class_exists($target) && !is_a($target, UserInterface::class, true))
      {
        $fields[$name] = $target;
      }
    }

    return $fields;
  }

  /**
   * objectsOf
   * The objects of an iterable (the list of the controller or of a resolver) whose URL is published and not protected
   * in the context of the page, at most a limit: the values are read until "limit" objects are kept, ITEMS_READ_MAX
   * values at most (the values that are not objects, and the objects without URL in that context, are left out).
   *
   * @param iterable<mixed> $values
   * @param int             $limit
   * @param BuildContext    $context
   *
   * @return list<object>
   */
  private function objectsOf(iterable $values, int $limit, BuildContext $context): array
  {
    $urlContext = $context->getPage()->urlContext;
    $objects = [];
    $read = 0;
    foreach ($values as $value)
    {
      if (\count($objects) >= $limit || $read >= self::ITEMS_READ_MAX)
      {
        break;
      }
      ++$read;
      if (!\is_object($value))
      {
        continue;
      }
      $indexedUrl = $this->urlIndex->findByObject($value, $urlContext);
      if (null !== $indexedUrl && $indexedUrl->isPublished() && !$indexedUrl->isProtected())
      {
        $objects[] = $value;
      }
    }

    return $objects;
  }

  /**
   * loadSource
   *
   * @param ListSource   $source
   * @param BuildContext $context
   *
   * @return list<object>
   */
  private function loadSource(ListSource $source, BuildContext $context): array
  {
    if (!$this->urlObjectRegistry->isMapped($source->class))
    {
      return [];
    }
    $published = [];
    foreach ($this->urlIndex->all($context->getPage()->urlContext) as $indexedUrl)
    {
      if ($indexedUrl->objectClass === $source->class && $indexedUrl->isPublished() && !$indexedUrl->isProtected())
      {
        $published[$indexedUrl->objectId] = true;
      }
    }
    if ([] === $published)
    {
      return [];
    }
    $metadata = $this->entityManager->getClassMetadata($source->class);
    $identifier = $metadata->getSingleIdentifierFieldName();
    $orderField = $this->orderField($source);
    $filter = $this->filter($source);
    if ($source->hasFilter() && null === $filter)
    {
      // A filter that is not a relation of the class anymore: no object rather than every object
      return [];
    }
    $ids = match (true)
    {
      null !== $orderField => $this->orderedIds($source, $identifier, $orderField, $published, $filter),
      null !== $filter => $this->filteredIds($source, $identifier, $published, $filter),
      default => \array_slice(array_map(strval(...), array_keys($published)), 0, $source->limit),
    };
    if ([] === $ids)
    {
      return [];
    }
    $objects = array_values(array_filter((array) $this->entityManager->createQueryBuilder()
      ->select('root')
      ->from($source->class, 'root')
      ->where("root.{$identifier} IN (:ids)")
      ->setParameter('ids', $ids)
      ->setMaxResults($source->limit)
      ->getQuery()
      ->getResult(), \is_object(...)));
    // The order of the identifiers (the order of the field, or the order of the URLs)
    $positions = array_flip($ids);
    usort($objects, function (object $a, object $b) use ($metadata, $identifier, $positions): int {
      return ($positions[$this->identifierOf($metadata->getIdentifierValues($a)[$identifier] ?? null)] ?? 0)
        <=> ($positions[$this->identifierOf($metadata->getIdentifierValues($b)[$identifier] ?? null)] ?? 0);
    });

    return $objects;
  }

  /**
   * orderedIds
   * The identifiers of the published objects of a class in the order of a field (filtered by a relation when a
   * filter is given), at most "limit": the identifiers of the class read by pages of SCAN_BATCH in that order,
   * SCAN_MAX_BATCHES pages at most.
   *
   * @param ListSource                                          $source
   * @param string                                              $identifier Field of the identifier of the class
   * @param string                                              $orderField
   * @param array<array-key, true>                              $published  Identifiers of the published objects (keys)
   * @param array{field: string, values: list<int|string>}|null $filter
   *
   * @return list<string>
   */
  private function orderedIds(ListSource $source, string $identifier, string $orderField, array $published, ?array $filter): array
  {
    $ids = [];
    for ($batch = 0; $batch < self::SCAN_MAX_BATCHES; ++$batch)
    {
      $queryBuilder = $this->entityManager->createQueryBuilder()
        ->select("root.{$identifier} AS id")
        ->from($source->class, 'root')
        ->orderBy("root.{$orderField}", $source->orderDirection->value)
        ->addOrderBy("root.{$identifier}", 'ASC')
        ->setFirstResult($batch * self::SCAN_BATCH)
        ->setMaxResults(self::SCAN_BATCH);
      $this->applyFilter($queryBuilder, $source, $identifier, $filter);
      $rows = $queryBuilder->getQuery()->getScalarResult();
      foreach ($rows as $row)
      {
        $id = $this->identifierOf($row['id'] ?? null);
        if ('' !== $id && isset($published[$id]))
        {
          $ids[] = $id;
          if (\count($ids) >= $source->limit)
          {
            return $ids;
          }
        }
      }
      if (\count($rows) < self::SCAN_BATCH)
      {
        break;
      }
    }

    return $ids;
  }

  /**
   * filteredIds
   * The identifiers of the published objects of a class kept by a filter, in the order of the index of the URLs, at
   * most "limit": the identifiers of the index checked by pages of SCAN_BATCH, SCAN_MAX_BATCHES pages at most.
   *
   * @param ListSource                                     $source
   * @param string                                         $identifier
   * @param array<array-key, true>                         $published
   * @param array{field: string, values: list<int|string>} $filter
   *
   * @return list<string>
   */
  private function filteredIds(ListSource $source, string $identifier, array $published, array $filter): array
  {
    $ids = [];
    foreach (\array_slice(array_chunk(array_map(strval(...), array_keys($published)), self::SCAN_BATCH), 0, self::SCAN_MAX_BATCHES) as $chunk)
    {
      $queryBuilder = $this->entityManager->createQueryBuilder()
        ->select("root.{$identifier} AS id")
        ->from($source->class, 'root')
        ->where("root.{$identifier} IN (:ids)")
        ->setParameter('ids', $chunk);
      $this->applyFilter($queryBuilder, $source, $identifier, $filter);
      $kept = [];
      foreach ($queryBuilder->getQuery()->getScalarResult() as $row)
      {
        $kept[$this->identifierOf($row['id'] ?? null)] = true;
      }
      foreach ($chunk as $id)
      {
        if (isset($kept[$id]))
        {
          $ids[] = $id;
          if (\count($ids) >= $source->limit)
          {
            return $ids;
          }
        }
      }
    }

    return $ids;
  }

  /**
   * applyFilter
   * Keeps the objects linked by the relation of the filter to one of its objects (a sub-query, so a relation to
   * several objects never repeats an object).
   *
   * @param QueryBuilder                                        $queryBuilder
   * @param ListSource                                          $source
   * @param string                                              $identifier
   * @param array{field: string, values: list<int|string>}|null $filter
   *
   * @return void
   */
  private function applyFilter(QueryBuilder $queryBuilder, ListSource $source, string $identifier, ?array $filter): void
  {
    if (null === $filter)
    {
      return;
    }
    $subQuery = $this->entityManager->createQueryBuilder()
      ->select("filterRoot.{$identifier}")
      ->from($source->class, 'filterRoot')
      ->innerJoin("filterRoot.{$filter['field']}", 'filterRelation')
      ->where('filterRelation IN (:filterValues)');
    $queryBuilder->andWhere($queryBuilder->expr()->in("root.{$identifier}", $subQuery->getDQL()))
      ->setParameter('filterValues', $filter['values']);
  }

  /**
   * filter
   * The filter of a source of list when its relation is one of filterFields() of its class: the relation and its
   * values (cast to the type of the identifier of the objects of the relation); null without filter.
   *
   * @param ListSource $source
   *
   * @return array{field: string, values: list<int|string>}|null
   */
  private function filter(ListSource $source): ?array
  {
    if (!$source->hasFilter() || null === $source->filterField)
    {
      return null;
    }
    $target = $this->filterFields($source->class)[$source->filterField] ?? null;
    if (null === $target)
    {
      return null;
    }
    /** @var ClassMetadata<object> $targetMetadata */
    $targetMetadata = $this->entityManager->getClassMetadata($target);
    $targetIdentifier = $targetMetadata->getSingleIdentifierFieldName();
    $numeric = \in_array($targetMetadata->getTypeOfField($targetIdentifier), ['integer', 'smallint', 'bigint'], true);
    $values = [];
    foreach ($source->filterValues as $value)
    {
      if (!$numeric)
      {
        $values[] = $value;
      }
      elseif (1 === preg_match('/^-?\d+$/', $value))
      {
        $values[] = (int) $value;
      }
    }

    return [] !== $values ? ['field' => $source->filterField, 'values' => $values] : null;
  }

  /**
   * identifierOf
   * An identifier as a string ("" when it is not a scalar nor a Stringable, such as a UUID).
   *
   * @param mixed $id
   *
   * @return string
   */
  private function identifierOf(mixed $id): string
  {
    return \is_scalar($id) || $id instanceof \Stringable ? (string) $id : '';
  }

  /**
   * orderField
   * The field of the order when it is a field of text, date or number of the class itself (not of a relation nor of
   * its translation), null otherwise.
   *
   * @param ListSource $source
   *
   * @return string|null
   */
  private function orderField(ListSource $source): ?string
  {
    if (null === $source->orderField)
    {
      return null;
    }
    $variable = $this->objectVariableDiscoverer->discover($source->class, VariableGroup::Object)["object.{$source->orderField}"] ?? null;
    $metadata = $this->entityManager->getClassMetadata($source->class);

    return null !== $variable && !$variable->file && \in_array($variable->type, [VariableType::Text, VariableType::Date, VariableType::Number], true) && $metadata->hasField($source->orderField)
      ? $source->orderField
      : null;
  }
}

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

namespace Austral\SeoBundle\Repository;

use Austral\EntityBundle\Repository\EntityRepository;
use Austral\SeoBundle\Entity\Interfaces\JsonLdMappingInterface;
use Austral\SeoBundle\Entity\Interfaces\JsonLdMappingObjectInterface;
use Austral\SeoBundle\Enum\JsonLdMappingTarget;
use Doctrine\ORM\QueryBuilder;

/**
 * Austral Json Ld Mapping Repository.
 *
 * The mappings by target (JsonLdMappingTarget, column "target"): the mappings of every page of a class
 * (selectByObjectClass()), every mapping that can apply to a class (the site, the class, its pages chosen, its URLs:
 * one query for a type of page, the admin), the mappings of a page (the site, its class, the pages chosen that include
 * its object, its URLs: one query for a page, the rendering), and the checks of the mappings of the same kind (a
 * mapping must be the only one of its kind; a page chosen in one mapping only by type and domain).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends EntityRepository<JsonLdMappingInterface>
 */
class JsonLdMappingRepository extends EntityRepository
{
  /**
   * selectByObjectClass
   * The mappings of every page of a class (not the ones of its pages chosen nor of its URLs), every domain, with their
   * translations, by position.
   *
   * @param string $objectClass
   *
   * @return list<JsonLdMappingInterface>
   */
  public function selectByObjectClass(string $objectClass): array
  {
    $queryBuilder = $this->createQueryBuilder('root')
      ->leftJoin('root.translates', 'translates')->addSelect('translates')
      ->where('root.target = :class')
      ->andWhere('root.objectClass = :objectClass')
      ->andWhere('root.objects IS EMPTY')
      ->setParameter('class', JsonLdMappingTarget::ObjectClass->value)
      ->setParameter('objectClass', $objectClass)
      ->orderBy('root.position', 'ASC')
      ->addOrderBy('root.created', 'ASC');
    $queryBuilder = $this->queryBuilderExtends('select-by-object-class', $queryBuilder);

    return $this->mappings($queryBuilder->getQuery()->getResult());
  }

  /**
   * selectAllByObjectClass
   * Every mapping that can apply to a page of a class: the mappings of the site, of the class (every page or the pages
   * chosen, with their pages) and of the URLs of its objects (a mapping of a URL has the class of its page), every
   * domain, with their translations, by position: one query for a type of page.
   *
   * @param string $objectClass
   *
   * @return list<JsonLdMappingInterface>
   */
  public function selectAllByObjectClass(string $objectClass): array
  {
    $queryBuilder = $this->createQueryBuilder('root')
      ->leftJoin('root.translates', 'translates')->addSelect('translates')
      ->leftJoin('root.objects', 'objects')->addSelect('objects')
      ->where('root.target = :site OR root.objectClass = :objectClass')
      ->setParameter('site', JsonLdMappingTarget::Site->value)
      ->setParameter('objectClass', $objectClass)
      ->orderBy('root.position', 'ASC')
      ->addOrderBy('root.created', 'ASC');
    $queryBuilder = $this->queryBuilderExtends('select-all-by-object-class', $queryBuilder);

    return $this->mappings($queryBuilder->getQuery()->getResult());
  }

  /**
   * selectForPage
   * The mappings of a page, every domain, with their translations, by position, in one query whatever the number of
   * pages chosen and of objects of the class with mappings of their own:
   * - the mappings of the site (a page without class has only them);
   * - the mappings of its class: every page of the class, or the pages chosen when they include its object;
   * - the mappings of the URLs of its object (a mapping of a URL without URL yet applies to no page).
   * The mappings that have the object among their pages are given apart ("chosen", their identifiers): the mappings of
   * the class whose pages chosen include it, and the mappings of its URLs too (their page is their only object; the
   * level of a mapping of a URL is read from its target, MappingResolver::index()). The pages of a mapping are not
   * loaded (an arbitrary join on the page of the object only).
   *
   * @param string|null $objectClass Class of the page, null for a page without object
   * @param string|null $objectId    Identifier of its object
   *
   * @return array{mappings: list<JsonLdMappingInterface>, chosen: array<string, true>}
   */
  public function selectForPage(?string $objectClass, ?string $objectId): array
  {
    $queryBuilder = $this->createQueryBuilder('root')
      ->leftJoin('root.translates', 'translates')->addSelect('translates')
      ->where('root.target = :site')
      ->setParameter('site', JsonLdMappingTarget::Site->value)
      ->orderBy('root.position', 'ASC')
      ->addOrderBy('root.created', 'ASC');
    if (null !== $objectClass && '' !== $objectClass)
    {
      $queryBuilder->leftJoin('root.urlParameter', 'urlParameter')
        ->leftJoin(JsonLdMappingObjectInterface::class, 'pageObject', 'WITH', 'pageObject.mapping = root AND pageObject.objectId = :objectId')
        ->addSelect('pageObject')
        ->orWhere('root.target = :class AND root.objectClass = :objectClass AND (root.objects IS EMPTY OR pageObject.id IS NOT NULL)')
        ->orWhere('root.target = :url AND urlParameter.objectClass = :objectClass AND urlParameter.objectId = :objectId')
        ->setParameter('class', JsonLdMappingTarget::ObjectClass->value)
        ->setParameter('url', JsonLdMappingTarget::Url->value)
        ->setParameter('objectClass', $objectClass)
        ->setParameter('objectId', (string) $objectId);
    }
    $queryBuilder = $this->queryBuilderExtends('select-for-page', $queryBuilder);
    $result = $queryBuilder->getQuery()->getResult();
    $chosen = [];
    foreach (\is_array($result) ? $result : [] as $item)
    {
      $mapping = $item instanceof JsonLdMappingObjectInterface ? $item->getMapping() : null;
      if (null !== $mapping)
      {
        $chosen[(string) $mapping->getId()] = true;
      }
    }

    return ['mappings' => $this->mappings($result), 'chosen' => $chosen];
  }

  /**
   * countSameTarget
   * The number of the other mappings with the same target, the same domain and the same type: the site, every page of
   * the same class, the same URL (0 for a mapping of a URL without URL yet); for pages chosen, the other mappings of
   * the same class that choose one of its pages (sameObjectIds()). A mapping must be the only one of its kind
   * (MappingResolver would ignore the second one).
   *
   * @param JsonLdMappingInterface $mapping
   *
   * @return int
   */
  public function countSameTarget(JsonLdMappingInterface $mapping): int
  {
    $queryBuilder = $this->createQueryBuilder('root')
      ->select('COUNT(DISTINCT root.id)')
      ->where('root.typeKey = :typeKey')
      ->andWhere('root.id != :id')
      ->setParameter('typeKey', (string) $mapping->getTypeKey())
      ->setParameter('id', $mapping->getId());
    $this->sameDomain($queryBuilder, $mapping);
    $target = $mapping->getTarget();
    $urlParameter = $mapping->getUrlParameter();
    $objectIds = $mapping->getObjectIds();
    $queryBuilder->andWhere('root.target = :target')->setParameter('target', $target->value);
    if (JsonLdMappingTarget::Url === $target)
    {
      if (null === $urlParameter)
      {
        return 0;
      }
      $queryBuilder->andWhere('IDENTITY(root.urlParameter) = :urlParameterId')->setParameter('urlParameterId', $urlParameter->getId());
    }
    elseif (JsonLdMappingTarget::ObjectClass === $target && [] === $objectIds)
    {
      $queryBuilder->andWhere('root.objectClass = :objectClass AND root.objects IS EMPTY')
        ->setParameter('objectClass', (string) $mapping->getObjectClass());
    }
    elseif (JsonLdMappingTarget::ObjectClass === $target)
    {
      $queryBuilder->innerJoin('root.objects', 'objects')
        ->andWhere('root.objectClass = :objectClass AND objects.objectId IN (:objectIds)')
        ->setParameter('objectClass', (string) $mapping->getObjectClass())
        ->setParameter('objectIds', $objectIds);
    }

    return (int) $queryBuilder->getQuery()->getSingleScalarResult();
  }

  /**
   * sameObjectIds
   * The pages chosen of a mapping (its objects) that another mapping of the same class, domain and type chooses too
   * (a page is chosen in one mapping only by type and domain); none for a mapping without page chosen or that is not
   * of a type of page.
   *
   * @param JsonLdMappingInterface $mapping
   *
   * @return list<string>
   */
  public function sameObjectIds(JsonLdMappingInterface $mapping): array
  {
    $objectIds = $mapping->getObjectIds();
    if ([] === $objectIds || JsonLdMappingTarget::ObjectClass !== $mapping->getTarget() || null === $mapping->getObjectClass())
    {
      return [];
    }
    $queryBuilder = $this->createQueryBuilder('root')
      ->select('DISTINCT objects.objectId AS objectId')
      ->innerJoin('root.objects', 'objects')
      ->where('root.typeKey = :typeKey')
      ->andWhere('root.id != :id')
      ->andWhere('root.target = :class AND root.objectClass = :objectClass')
      ->andWhere('objects.objectId IN (:objectIds)')
      ->setParameter('class', JsonLdMappingTarget::ObjectClass->value)
      ->setParameter('typeKey', (string) $mapping->getTypeKey())
      ->setParameter('id', $mapping->getId())
      ->setParameter('objectClass', $mapping->getObjectClass())
      ->setParameter('objectIds', $objectIds)
      ->orderBy('objectId', 'ASC');
    $this->sameDomain($queryBuilder, $mapping);
    $ids = [];
    foreach ($queryBuilder->getQuery()->getScalarResult() as $row)
    {
      if (\is_scalar($row['objectId'] ?? null))
      {
        $ids[] = (string) $row['objectId'];
      }
    }

    return $ids;
  }

  /**
   * countByTargetKey
   * The number of mappings by key of target (targetKeys()), in one query: the mappings that share their target (a
   * page chosen for the pages chosen), their domain and their type with another one have a number above 1.
   *
   * @return array<string, int>
   */
  public function countByTargetKey(): array
  {
    $rows = $this->createQueryBuilder('root')
      ->select('root.id AS id', 'root.target AS target', 'root.typeKey AS typeKey', 'root.objectClass AS objectClass', 'IDENTITY(root.urlParameter) AS urlParameterId', 'root.domainId AS domainId', 'objects.objectId AS objectId')
      ->leftJoin('root.objects', 'objects')
      ->getQuery()
      ->getScalarResult();
    $mappings = [];
    foreach ($rows as $row)
    {
      $id = \is_scalar($row['id'] ?? null) ? (string) $row['id'] : '';
      $mappings[$id] ??= [
        'target' => JsonLdMappingTarget::tryFrom(\is_scalar($row['target'] ?? null) ? (string) $row['target'] : '') ?? JsonLdMappingTarget::ObjectClass,
        'typeKey' => \is_scalar($row['typeKey'] ?? null) ? (string) $row['typeKey'] : '',
        'objectClass' => \is_scalar($row['objectClass'] ?? null) ? (string) $row['objectClass'] : null,
        'urlParameterId' => \is_scalar($row['urlParameterId'] ?? null) ? (string) $row['urlParameterId'] : null,
        'domainId' => \is_scalar($row['domainId'] ?? null) ? (string) $row['domainId'] : null,
        'objectIds' => [],
      ];
      if (\is_scalar($row['objectId'] ?? null))
      {
        $mappings[$id]['objectIds'][] = (string) $row['objectId'];
      }
    }
    $counts = [];
    foreach ($mappings as $id => $mapping)
    {
      foreach (array_unique($this->keys($mapping['target'], (string) $id, $mapping['typeKey'], $mapping['objectClass'], $mapping['urlParameterId'], $mapping['domainId'], $mapping['objectIds'])) as $key)
      {
        $counts[$key] = ($counts[$key] ?? 0) + 1;
      }
    }

    return $counts;
  }

  /**
   * targetKeys
   * The keys of the target, the domain and the type of a mapping (countByTargetKey()): one key, or one key by page
   * chosen.
   *
   * @param JsonLdMappingInterface $mapping
   *
   * @return list<string>
   */
  public function targetKeys(JsonLdMappingInterface $mapping): array
  {
    return $this->keys($mapping->getTarget(), (string) $mapping->getId(), (string) $mapping->getTypeKey(), $mapping->getObjectClass(), $mapping->getUrlParameter()?->getId(), $mapping->getDomainId(), $mapping->getObjectIds());
  }

  /**
   * keys
   * The keys of a target, with the domain and the type: the URL (the mapping itself for a URL without URL yet: never
   * the same as another one), a key by page chosen, the class, the site.
   *
   * @param JsonLdMappingTarget $target
   * @param string              $id             Identifier of the mapping
   * @param string              $typeKey
   * @param string|null         $objectClass
   * @param string|null         $urlParameterId
   * @param string|null         $domainId
   * @param list<string>        $objectIds      The pages chosen
   *
   * @return list<string>
   */
  private function keys(JsonLdMappingTarget $target, string $id, string $typeKey, ?string $objectClass, ?string $urlParameterId, ?string $domainId, array $objectIds): array
  {
    $targets = match (true)
    {
      JsonLdMappingTarget::Url === $target => [null !== $urlParameterId && '' !== $urlParameterId ? "url:{$urlParameterId}" : "mapping:{$id}"],
      JsonLdMappingTarget::ObjectClass === $target && [] !== $objectIds => array_map(static fn (string $objectId): string => "page:{$objectClass}:{$objectId}", $objectIds),
      JsonLdMappingTarget::ObjectClass === $target => ["class:{$objectClass}"],
      default => [JsonLdMappingTarget::Site->value],
    };

    return array_map(static fn (string $target): string => "{$typeKey}|{$domainId}|{$target}", $targets);
  }

  /**
   * sameDomain
   * Restricts a query to the mappings of the domain of a mapping (every domain: the mappings for every domain).
   *
   * @param QueryBuilder           $queryBuilder
   * @param JsonLdMappingInterface $mapping
   *
   * @return void
   */
  private function sameDomain(QueryBuilder $queryBuilder, JsonLdMappingInterface $mapping): void
  {
    if (null !== $mapping->getDomainId())
    {
      $queryBuilder->andWhere('root.domainId = :domainId')->setParameter('domainId', $mapping->getDomainId());
    }
    else
    {
      $queryBuilder->andWhere('root.domainId IS NULL');
    }
  }

  /**
   * mappings
   * The mappings of a result.
   *
   * @param mixed $result
   *
   * @return list<JsonLdMappingInterface>
   */
  private function mappings(mixed $result): array
  {
    return array_values(array_filter(\is_array($result) ? $result : [], static fn (mixed $mapping): bool => $mapping instanceof JsonLdMappingInterface));
  }
}

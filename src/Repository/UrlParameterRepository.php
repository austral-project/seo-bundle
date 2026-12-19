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

use Austral\Contracts\Enum\PublicationStatus;
use Austral\EntityBundle\Repository\EntityRepository;
use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Entity\Interfaces\UrlParameterInterface;
use Austral\SeoBundle\Repository\Traits\UrlContextConditionTrait;
use Doctrine\ORM\NonUniqueResultException;
use Doctrine\ORM\QueryBuilder;

/**
 * Austral UrlParameter Repository.
 *
 * The queries of a context use the unique indexes (domain_id, language, path) and (domain_id, language,
 * object_class, object_id); the queries of an object in every context (selectByObject(), selectObjectIdsByStatus())
 * use the index (object_class, object_id) of the entity of the application (skeleton).
 *
 * @template T of object
 *
 * @extends EntityRepository<T>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @final
 */
class UrlParameterRepository extends EntityRepository
{
  use UrlContextConditionTrait;

  /**
   * Escape character of the LIKE patterns.
   */
  public const string LIKE_ESCAPE = '!';

  /**
   * retrieveByPath
   * The URL of a path in a context.
   *
   * @param UrlContext $context
   * @param string     $path
   *
   * @return UrlParameterInterface<T>|null
   *
   * @throws NonUniqueResultException
   */
  public function retrieveByPath(UrlContext $context, string $path): ?UrlParameterInterface
  {
    $queryBuilder = $this->createQueryBuilder('root')
      ->andWhere('root.path = :path')
      ->setParameter('path', $path)
      ->setMaxResults(1);
    $this->contextCondition($queryBuilder, 'root', $context);
    $object = $queryBuilder->getQuery()->getOneOrNullResult();

    return $object instanceof UrlParameterInterface ? $object : null;
  }

  /**
   * retrieveByObject
   * The URL of an object in a context.
   *
   * @param class-string $objectClass
   * @param string       $objectId
   * @param UrlContext   $context
   *
   * @return UrlParameterInterface<T>|null
   *
   * @throws NonUniqueResultException
   */
  public function retrieveByObject(string $objectClass, string $objectId, UrlContext $context): ?UrlParameterInterface
  {
    $queryBuilder = $this->createQueryBuilder('root')
      ->andWhere('root.objectClass = :objectClass')
      ->andWhere('root.objectId = :objectId')
      ->setParameter('objectClass', $objectClass)
      ->setParameter('objectId', $objectId)
      ->setMaxResults(1);
    $this->contextCondition($queryBuilder, 'root', $context);
    $object = $queryBuilder->getQuery()->getOneOrNullResult();

    return $object instanceof UrlParameterInterface ? $object : null;
  }

  /**
   * selectByObject
   * The URLs of an object in every context.
   *
   * @param class-string $objectClass
   * @param string       $objectId
   *
   * @return list<UrlParameterInterface<T>>
   */
  public function selectByObject(string $objectClass, string $objectId): array
  {
    /** @var list<UrlParameterInterface<T>> $objects */
    $objects = $this->createQueryBuilder('root')
      ->andWhere('root.objectClass = :objectClass')
      ->andWhere('root.objectId = :objectId')
      ->setParameter('objectClass', $objectClass)
      ->setParameter('objectId', $objectId)
      ->getQuery()
      ->getResult();

    return $objects;
  }

  /**
   * selectIndexRows
   * The values of the compact index of a context (UrlIndex), without entity.
   *
   * @param UrlContext $context
   *
   * @return list<array{id: string, objectClass: string, objectId: string, path: string, name: ?string, status: mixed, access: mixed}>
   */
  public function selectIndexRows(UrlContext $context): array
  {
    $queryBuilder = $this->createQueryBuilder('root')
      ->select('root.id, root.objectClass, root.objectId, root.path, root.name, root.status, root.access')
      ->orderBy('root.path', 'ASC');
    $this->contextCondition($queryBuilder, 'root', $context);

    /** @var list<array{id: string, objectClass: string, objectId: string, path: string, name: ?string, status: mixed, access: mixed}> $rows */
    $rows = $queryBuilder->getQuery()->getArrayResult();

    return $rows;
  }

  /**
   * selectIndexPasswordLists
   * The password lists of the URLs of a context.
   *
   * @param UrlContext $context
   *
   * @return list<array{id: string, passwordListId: string}>
   */
  public function selectIndexPasswordLists(UrlContext $context): array
  {
    $queryBuilder = $this->createQueryBuilder('root')
      ->select('root.id, passwordList.id AS passwordListId')
      ->innerJoin('root.passwordLists', 'passwordList');
    $this->contextCondition($queryBuilder, 'root', $context);

    /** @var list<array{id: string, passwordListId: string}> $rows */
    $rows = $queryBuilder->getQuery()->getArrayResult();

    return $rows;
  }

  /**
   * selectPathsLike
   * The paths of a context equal to a path or starting with "<path>-" (suffixes of uniqueness), but the URL excluded.
   *
   * @param UrlContext  $context
   * @param string      $path
   * @param string|null $excludeId
   *
   * @return list<string>
   */
  public function selectPathsLike(UrlContext $context, string $path, ?string $excludeId = null): array
  {
    $queryBuilder = $this->createQueryBuilder('root')
      ->select('root.path')
      ->andWhere("(root.path = :path OR root.path LIKE :pathLike ESCAPE '".self::LIKE_ESCAPE."')")
      ->setParameter('path', $path)
      ->setParameter('pathLike', $this->escapeLike($path).'-%');
    if (null !== $excludeId)
    {
      $queryBuilder->andWhere('root.id != :excludeId')->setParameter('excludeId', $excludeId);
    }
    $this->contextCondition($queryBuilder, 'root', $context);

    return array_values(array_map(static fn (array $row): string => (string) $row['path'], $queryBuilder->getQuery()->getArrayResult()));
  }

  /**
   * selectDescendants
   * The URLs of a context under a path ("<path>/..."), the nearest first.
   *
   * @param UrlContext $context
   * @param string     $path
   *
   * @return list<UrlParameterInterface<T>>
   */
  public function selectDescendants(UrlContext $context, string $path): array
  {
    if ('' === $path)
    {
      return [];
    }
    $queryBuilder = $this->createQueryBuilder('root')
      ->andWhere("root.path LIKE :pathLike ESCAPE '".self::LIKE_ESCAPE."'")
      ->setParameter('pathLike', $this->escapeLike($path).'/%')
      ->orderBy('root.path', 'ASC');
    $this->contextCondition($queryBuilder, 'root', $context);

    /** @var list<UrlParameterInterface<T>> $objects */
    $objects = $queryBuilder->getQuery()->getResult();

    return $objects;
  }

  /**
   * selectByContext
   * Every URL of a context, by path (tree of the admin, command of generation).
   *
   * @param UrlContext $context
   *
   * @return list<UrlParameterInterface<T>>
   */
  public function selectByContext(UrlContext $context): array
  {
    $queryBuilder = $this->createQueryBuilder('root')->orderBy('root.path', 'ASC');
    $this->contextCondition($queryBuilder, 'root', $context);

    /** @var list<UrlParameterInterface<T>> $objects */
    $objects = $queryBuilder->getQuery()->getResult();

    return $objects;
  }

  /**
   * countByObjectClass
   * The number of URLs of a context by class of object (page "SEO optimization").
   *
   * @param UrlContext $context
   *
   * @return array<string, int>
   */
  public function countByObjectClass(UrlContext $context): array
  {
    $queryBuilder = $this->createQueryBuilder('root')
      ->select('root.objectClass AS objectClass, COUNT(root.id) AS total')
      ->groupBy('root.objectClass');
    $this->contextCondition($queryBuilder, 'root', $context);
    $counts = [];
    foreach ($queryBuilder->getQuery()->getArrayResult() as $row)
    {
      $counts[(string) $row['objectClass']] = (int) $row['total'];
    }

    return $counts;
  }

  /**
   * selectByObjectClass
   * A page of the URLs of a class of object in a context, by path (page "SEO optimization").
   *
   * @param UrlContext $context
   * @param string     $objectClass
   * @param int        $offset
   * @param int        $limit
   *
   * @return list<UrlParameterInterface<T>>
   */
  public function selectByObjectClass(UrlContext $context, string $objectClass, int $offset, int $limit): array
  {
    $queryBuilder = $this->createQueryBuilder('root')
      ->andWhere('root.objectClass = :objectClass')
      ->setParameter('objectClass', $objectClass)
      ->orderBy('root.path', 'ASC')
      ->setFirstResult($offset)
      ->setMaxResults($limit);
    $this->contextCondition($queryBuilder, 'root', $context);

    /** @var list<UrlParameterInterface<T>> $objects */
    $objects = $queryBuilder->getQuery()->getResult();

    return $objects;
  }

  /**
   * selectByIds
   * URLs of a class of object in a context among identifiers, by path (form sent by the page "SEO optimization": an
   * identifier of another context or class, or unknown, gives nothing).
   *
   * @param UrlContext   $context
   * @param string       $objectClass
   * @param list<string> $ids
   *
   * @return list<UrlParameterInterface<T>>
   */
  public function selectByIds(UrlContext $context, string $objectClass, array $ids): array
  {
    if ([] === $ids)
    {
      return [];
    }
    $queryBuilder = $this->createQueryBuilder('root')
      ->andWhere('root.objectClass = :objectClass')
      ->andWhere('root.id IN (:ids)')
      ->setParameter('objectClass', $objectClass)
      ->setParameter('ids', $ids)
      ->orderBy('root.path', 'ASC');
    $this->contextCondition($queryBuilder, 'root', $context);

    /** @var list<UrlParameterInterface<T>> $objects */
    $objects = $queryBuilder->getQuery()->getResult();

    return $objects;
  }

  /**
   * selectSitemapRows
   * The URLs of a context for the sitemap: published, indexed and in the sitemap (the protection is checked with the
   * index, it is inherited).
   *
   * @param UrlContext $context
   * @param int        $offset
   * @param int        $limit
   *
   * @return list<array{id: string, objectClass: string, objectId: string, path: string, updated: ?\DateTimeInterface}>
   */
  public function selectSitemapRows(UrlContext $context, int $offset, int $limit): array
  {
    $queryBuilder = $this->sitemapQueryBuilder($context)
      ->select('root.id, root.objectClass, root.objectId, root.path, root.updated')
      ->orderBy('root.path', 'ASC')
      ->setFirstResult($offset)
      ->setMaxResults($limit);

    /** @var list<array{id: string, objectClass: string, objectId: string, path: string, updated: ?\DateTimeInterface}> $rows */
    $rows = $queryBuilder->getQuery()->getArrayResult();

    return $rows;
  }

  /**
   * countSitemapRows
   *
   * @param UrlContext $context
   *
   * @return int
   */
  public function countSitemapRows(UrlContext $context): int
  {
    return (int) $this->sitemapQueryBuilder($context)
      ->select('COUNT(root.id)')
      ->getQuery()
      ->getSingleScalarResult();
  }

  /**
   * countByStatus
   * The number of URLs by status (value of PublicationStatus), in every context.
   *
   * @return array<string, int>
   */
  public function countByStatus(): array
  {
    $counts = [];
    foreach (PublicationStatus::cases() as $status)
    {
      $counts[$status->value] = 0;
    }
    $rows = $this->createQueryBuilder('root')
      ->select('root.status AS status, COUNT(root.id) AS total')
      ->groupBy('root.status')
      ->getQuery()
      ->getArrayResult();
    foreach ($rows as $row)
    {
      $status = $row['status'] instanceof PublicationStatus ? $row['status']->value : (string) $row['status'];
      $counts[$status] = (int) $row['total'];
    }

    return $counts;
  }

  /**
   * selectObjectIdsByStatus
   * The identifiers of the objects of a class with a URL in one of these statuses (filters of the lists).
   *
   * @param class-string            $objectClass
   * @param list<PublicationStatus> $statuses
   *
   * @return list<string>
   */
  public function selectObjectIdsByStatus(string $objectClass, array $statuses): array
  {
    if ([] === $statuses)
    {
      return [];
    }
    $rows = $this->createQueryBuilder('root')
      ->select('DISTINCT root.objectId')
      ->andWhere('root.objectClass = :objectClass')
      ->andWhere('root.status IN (:statuses)')
      ->setParameter('objectClass', $objectClass)
      ->setParameter('statuses', array_map(static fn (PublicationStatus $status): string => $status->value, $statuses))
      ->getQuery()
      ->getArrayResult();

    return array_values(array_map(static fn (array $row): string => (string) $row['objectId'], $rows));
  }

  /**
   * escapeLike
   * Escapes "%", "_" and the escape character of a text searched with LIKE.
   *
   * @param string $value
   *
   * @return string
   */
  private function escapeLike(string $value): string
  {
    $escape = self::LIKE_ESCAPE;

    return str_replace([$escape, '%', '_'], ["{$escape}{$escape}", "{$escape}%", "{$escape}_"], $value);
  }

  /**
   * sitemapQueryBuilder
   *
   * @param UrlContext $context
   *
   * @return QueryBuilder
   */
  private function sitemapQueryBuilder(UrlContext $context): QueryBuilder
  {
    $queryBuilder = $this->createQueryBuilder('root')
      ->andWhere('root.status = :status')
      ->andWhere('root.isIndex = :isIndex')
      ->andWhere('root.inSitemap = :inSitemap')
      ->setParameter('status', PublicationStatus::Published->value)
      ->setParameter('isIndex', true)
      ->setParameter('inSitemap', true);
    $this->contextCondition($queryBuilder, 'root', $context);

    return $queryBuilder;
  }
}

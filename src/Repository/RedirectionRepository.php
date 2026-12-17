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
use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Entity\Interfaces\RedirectionInterface;
use Austral\SeoBundle\Repository\Traits\UrlContextConditionTrait;
use Doctrine\ORM\NonUniqueResultException;

/**
 * Austral Redirection Repository.
 *
 * A redirection is always searched in a context (domain + language).
 *
 * @template T of object
 *
 * @extends EntityRepository<T>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @final
 */
class RedirectionRepository extends EntityRepository
{
  use UrlContextConditionTrait;

  /**
   * retrieveActiveBySource
   * The active redirection of a path in a context (index domain_id, language, url_source, is_active).
   *
   * @param UrlContext $context
   * @param string     $urlSource
   *
   * @return RedirectionInterface<T>|null
   *
   * @throws NonUniqueResultException
   */
  public function retrieveActiveBySource(UrlContext $context, string $urlSource): ?RedirectionInterface
  {
    $queryBuilder = $this->createQueryBuilder('root')
      ->andWhere('root.urlSource = :urlSource')
      ->andWhere('root.isActive = :isActive')
      ->setParameter('urlSource', $urlSource)
      ->setParameter('isActive', true)
      ->orderBy('root.updated', 'DESC')
      ->setMaxResults(1);
    $this->contextCondition($queryBuilder, 'root', $context);
    $object = $queryBuilder->getQuery()->getOneOrNullResult();

    return $object instanceof RedirectionInterface ? $object : null;
  }

  /**
   * selectBySource
   * The redirections of a path in a context, the active ones first.
   *
   * @param UrlContext $context
   * @param string     $urlSource
   *
   * @return list<RedirectionInterface<T>>
   */
  public function selectBySource(UrlContext $context, string $urlSource): array
  {
    $queryBuilder = $this->createQueryBuilder('root')
      ->andWhere('root.urlSource = :urlSource')
      ->setParameter('urlSource', $urlSource)
      ->orderBy('root.isActive', 'DESC')
      ->addOrderBy('root.updated', 'DESC');
    $this->contextCondition($queryBuilder, 'root', $context);

    /** @var list<RedirectionInterface<T>> $objects */
    $objects = $queryBuilder->getQuery()->getResult();

    return $objects;
  }

  /**
   * selectActiveByDestination
   * The active redirections of a context to a path.
   *
   * @param UrlContext $context
   * @param string     $urlDestination
   * @param bool|null  $isAutoGenerate null: every redirection
   *
   * @return list<RedirectionInterface<T>>
   */
  public function selectActiveByDestination(UrlContext $context, string $urlDestination, ?bool $isAutoGenerate = null): array
  {
    $queryBuilder = $this->createQueryBuilder('root')
      ->andWhere('root.urlDestination = :urlDestination')
      ->andWhere('root.isActive = :isActive')
      ->setParameter('urlDestination', $urlDestination)
      ->setParameter('isActive', true);
    if (null !== $isAutoGenerate)
    {
      $queryBuilder->andWhere('root.isAutoGenerate = :isAutoGenerate')->setParameter('isAutoGenerate', $isAutoGenerate);
    }
    $this->contextCondition($queryBuilder, 'root', $context);

    /** @var list<RedirectionInterface<T>> $objects */
    $objects = $queryBuilder->getQuery()->getResult();

    return $objects;
  }

  /**
   * selectActiveAutoByUrlParameters
   * The active automatic redirections created for URLs.
   *
   * @param list<string> $urlParameterIds
   *
   * @return list<RedirectionInterface<T>>
   */
  public function selectActiveAutoByUrlParameters(array $urlParameterIds): array
  {
    if ([] === $urlParameterIds)
    {
      return [];
    }

    /** @var list<RedirectionInterface<T>> $objects */
    $objects = $this->createQueryBuilder('root')
      ->andWhere('IDENTITY(root.urlParameter) IN (:urlParameterIds)')
      ->andWhere('root.isActive = :isActive')
      ->andWhere('root.isAutoGenerate = :isAutoGenerate')
      ->setParameter('urlParameterIds', $urlParameterIds)
      ->setParameter('isActive', true)
      ->setParameter('isAutoGenerate', true)
      ->getQuery()
      ->getResult();

    return $objects;
  }
}

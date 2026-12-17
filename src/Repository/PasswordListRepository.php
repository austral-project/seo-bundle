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
use Austral\SeoBundle\Entity\Interfaces\PasswordListInterface;

/**
 * Austral PasswordList Repository.
 *
 * @template T of object
 *
 * @extends EntityRepository<T>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @final
 */
class PasswordListRepository extends EntityRepository
{
  /**
   * selectWithPasswords
   * Password lists with their passwords (one query).
   *
   * @param list<string> $ids
   *
   * @return list<PasswordListInterface<T>>
   */
  public function selectWithPasswords(array $ids): array
  {
    if ([] === $ids)
    {
      return [];
    }

    /** @var list<PasswordListInterface<T>> $objects */
    $objects = $this->createQueryBuilder('root')
      ->addSelect('password')
      ->leftJoin('root.passwords', 'password')
      ->andWhere('root.id IN (:ids)')
      ->setParameter('ids', $ids)
      ->getQuery()
      ->getResult();

    return $objects;
  }
}

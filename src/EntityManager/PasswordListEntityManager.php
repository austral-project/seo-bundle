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

namespace Austral\SeoBundle\EntityManager;

use Austral\EntityBundle\EntityManager\EntityManager;
use Austral\SeoBundle\Entity\Interfaces\PasswordListInterface;
use Austral\SeoBundle\Repository\PasswordListRepository;

/**
 * Austral PasswordList EntityManager.
 *
 * @template T of object
 *
 * @extends EntityManager<T>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @final
 */
class PasswordListEntityManager extends EntityManager
{
  /**
   * @param class-string<T>|null $entity
   *
   * @return PasswordListRepository<T>|null
   */
  public function getRepository(?string $entity = null): ?PasswordListRepository
  {
    /** @var PasswordListRepository<T>|null $repository */
    $repository = $this->repository;

    return $repository;
  }

  /**
   * @param array<string, mixed> $values
   *
   * @return PasswordListInterface<T>
   */
  public function create(array $values = []): PasswordListInterface
  {
    /** @var PasswordListInterface<T> $object */
    $object = parent::create($values);

    return $object;
  }
}

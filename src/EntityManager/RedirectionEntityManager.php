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
use Austral\SeoBundle\Entity\Interfaces\RedirectionInterface;
use Austral\SeoBundle\Repository\RedirectionRepository;

/**
 * Austral Redirection EntityManager.
 *
 * @template T of object
 *
 * @extends EntityManager<T>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @final
 */
class RedirectionEntityManager extends EntityManager
{
  /**
   * @param class-string<T>|null $entity
   *
   * @return RedirectionRepository<T>|null
   */
  public function getRepository(?string $entity = null): ?RedirectionRepository
  {
    /** @var RedirectionRepository<T>|null $repository */
    $repository = $this->repository;

    return $repository;
  }

  /**
   * @param array<string, mixed> $values
   *
   * @return RedirectionInterface<T>
   */
  public function create(array $values = []): RedirectionInterface
  {
    /** @var RedirectionInterface<T> $object */
    $object = parent::create($values);

    return $object;
  }
}

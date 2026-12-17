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
use Austral\SeoBundle\Entity\Interfaces\UrlParameterInterface;
use Austral\SeoBundle\Repository\UrlParameterRepository;

/**
 * Austral UrlParameter EntityManager.
 *
 * @template T of object
 *
 * @extends EntityManager<T>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @final
 */
class UrlParameterEntityManager extends EntityManager
{
  /**
   * @param class-string<T>|null $entity
   *
   * @return UrlParameterRepository<T>|null
   */
  public function getRepository(?string $entity = null): ?UrlParameterRepository
  {
    /** @var UrlParameterRepository<T>|null $repository */
    $repository = $this->repository;

    return $repository;
  }

  /**
   * @param array<string, mixed> $values
   *
   * @return UrlParameterInterface<T>
   */
  public function create(array $values = []): UrlParameterInterface
  {
    /** @var UrlParameterInterface<T> $object */
    $object = parent::create($values);

    return $object;
  }
}

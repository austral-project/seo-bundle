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

namespace Austral\SeoBundle\Generator;

use Austral\SeoBundle\Entity\Interfaces\UrlParameterInterface;
use Austral\SeoBundle\EntityManager\UrlParameterEntityManager;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Austral Path Allocator.
 *
 * The uniqueness of the paths in their context (domain + language): a free last segment for a URL ("-2", "-3"...
 * added when the path is taken by another URL of the context, saved or kept in memory). The paths given during a flush
 * are kept in memory until reset() (UrlParameterGenerator).
 *
 * @template T of object
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class PathAllocator implements ResetInterface
{
  /**
   * @var array<string, array<string, string>> paths taken in memory: context => path => id of the URL
   */
  private array $reserved = [];

  /**
   * PathAllocator constructor
   *
   * @param UrlParameterEntityManager<T> $urlParameterEntityManager
   */
  public function __construct(private readonly UrlParameterEntityManager $urlParameterEntityManager)
  {
  }

  /**
   * allocate
   * The last segment from $pathLast whose path under the parent is free in the context of the URL.
   *
   * @param UrlParameterInterface<T> $row
   * @param string                   $parentPath The path of the parent of the URL in its context
   * @param string                   $pathLast
   *
   * @return string
   */
  public function allocate(UrlParameterInterface $row, string $parentPath, string $pathLast): string
  {
    $context = $row->getContext();
    $taken = [];
    foreach ($this->urlParameterEntityManager->getRepository()?->selectPathsLike($context, $this->join($parentPath, $pathLast), $row->getIsCreate() ? null : $row->getId()) ?? [] as $takenPath)
    {
      $taken[$takenPath] = true;
    }
    foreach ($this->reserved[$context->getKey()] ?? [] as $takenPath => $id)
    {
      if ($id !== $row->getId())
      {
        $taken[$takenPath] = true;
      }
    }
    $candidate = $pathLast;
    $number = 1;
    while (isset($taken[$this->join($parentPath, $candidate)]))
    {
      ++$number;
      $candidate = "{$pathLast}-{$number}";
    }

    return $candidate;
  }

  /**
   * reserve
   * Keeps the path of a URL as taken in its context, the previous path of the URL being free.
   *
   * @param UrlParameterInterface<T> $row
   * @param string                   $path
   *
   * @return void
   */
  public function reserve(UrlParameterInterface $row, string $path): void
  {
    $this->release($row);
    $this->reserved[$row->getContext()->getKey()][$path] = $row->getId();
  }

  /**
   * release
   * The path of a URL is free again in its context (the URL is deleted or moved).
   *
   * @param UrlParameterInterface<T> $row
   *
   * @return void
   */
  public function release(UrlParameterInterface $row): void
  {
    $key = $row->getContext()->getKey();
    $previous = array_search($row->getId(), $this->reserved[$key] ?? [], true);
    if (false !== $previous)
    {
      unset($this->reserved[$key][$previous]);
    }
  }

  /**
   * join
   * The path of a last segment under the path of its parent.
   *
   * @param string $parentPath
   * @param string $pathLast
   *
   * @return string
   */
  public function join(string $parentPath, string $pathLast): string
  {
    if ('' === $parentPath)
    {
      return $pathLast;
    }

    return '' === $pathLast ? $parentPath : "{$parentPath}/{$pathLast}";
  }

  /**
   * {@inheritDoc}
   */
  public function reset(): void
  {
    $this->reserved = [];
  }
}

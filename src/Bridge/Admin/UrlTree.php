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

use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Entity\Interfaces\UrlParameterInterface;
use Austral\SeoBundle\EntityManager\UrlParameterEntityManager;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Austral Url Tree.
 *
 * The tree of the URLs of a context in the module of the URLs: the parent of a URL is the nearest URL whose path is a
 * prefix of its path ("a" for "a/b/c" when "a/b" does not exist). The URLs of a context are read once by request.
 *
 * @template T of object
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class UrlTree implements ResetInterface
{
  /**
   * @var array<string, array{roots: list<string>, children: array<string, list<UrlParameterInterface<T>>>}> trees by context
   */
  private array $trees = [];

  /**
   * UrlTree constructor
   *
   * @param UrlParameterEntityManager<T> $urlParameterEntityManager
   */
  public function __construct(private readonly UrlParameterEntityManager $urlParameterEntityManager)
  {
  }

  /**
   * getRootIds
   * The identifiers of the URLs of a context without parent.
   *
   * @param UrlContext $context
   *
   * @return list<string>
   */
  public function getRootIds(UrlContext $context): array
  {
    return $this->tree($context)['roots'];
  }

  /**
   * getChildren
   * The URLs directly under a URL, by path.
   *
   * @param object $urlParameter
   *
   * @return list<UrlParameterInterface<T>>
   */
  public function getChildren(object $urlParameter): array
  {
    if (!$urlParameter instanceof UrlParameterInterface)
    {
      return [];
    }

    return $this->tree($urlParameter->getContext())['children'][$urlParameter->getId()] ?? [];
  }

  /**
   * {@inheritDoc}
   */
  public function reset(): void
  {
    $this->trees = [];
  }

  /**
   * tree
   *
   * @param UrlContext $context
   *
   * @return array{roots: list<string>, children: array<string, list<UrlParameterInterface<T>>>}
   */
  private function tree(UrlContext $context): array
  {
    $key = $context->getKey();
    if (!isset($this->trees[$key]))
    {
      $tree = ['roots' => [], 'children' => []];
      $byPath = [];
      // Ordered by path: a parent comes before its children
      foreach ($this->urlParameterEntityManager->getRepository()?->selectByContext($context) ?? [] as $urlParameter)
      {
        $path = $urlParameter->getPath();
        $parent = null;
        $parentPath = $path;
        while (null === $parent && false !== ($position = strrpos($parentPath, '/')))
        {
          $parentPath = substr($parentPath, 0, $position);
          $parent = $byPath[$parentPath] ?? null;
        }
        if (null !== $parent)
        {
          $tree['children'][$parent->getId()][] = $urlParameter;
        }
        else
        {
          $tree['roots'][] = $urlParameter->getId();
        }
        $byPath[$path] = $urlParameter;
      }
      $this->trees[$key] = $tree;
    }

    return $this->trees[$key];
  }
}

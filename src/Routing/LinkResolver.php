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

namespace Austral\SeoBundle\Routing;

use Austral\Contracts\Link\LinkResolverInterface;
use Austral\Contracts\Link\ResolvedLink;
use Austral\SeoBundle\Entity\Interfaces\UrlParameterInterface;
use Austral\SeoBundle\Index\UrlIndex;
use Austral\SeoBundle\Mapping\UrlObjectRegistry;

/**
 * Austral Link Resolver.
 *
 * Implementation of LinkResolverInterface of contracts (internal links of content-block, email...): the URL of an
 * entity in the current context, from the index of the URLs. The class is the class of the entity, its key
 * (keyForObjectLink) or "UrlParameter" with the identifier of a URL (internal links of the 3.1). A URL that is not
 * published has no link.
 *
 * @template T of object
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class LinkResolver implements LinkResolverInterface
{
  /**
   * Key of the internal links to a URL itself (3.1).
   */
  public const string KEY_URL_PARAMETER = 'UrlParameter';

  /**
   * LinkResolver constructor
   *
   * @param UrlIndex<T>          $urlIndex
   * @param UrlGenerator<T>      $urlGenerator
   * @param UrlObjectRegistry<T> $urlObjectRegistry
   */
  public function __construct(
    private readonly UrlIndex $urlIndex,
    private readonly UrlGenerator $urlGenerator,
    private readonly UrlObjectRegistry $urlObjectRegistry,
  ) {
  }

  /**
   * {@inheritDoc}
   */
  public function resolve(string $entityClass, string $id): ?ResolvedLink
  {
    if ($this->isUrlParameterKey($entityClass))
    {
      $indexedUrl = $this->urlIndex->findById($id);
    }
    else
    {
      $class = $this->urlObjectRegistry->resolveClass($entityClass);
      $indexedUrl = null !== $class ? $this->urlIndex->find($class, $id) : null;
    }
    if (null === $indexedUrl || !$indexedUrl->isPublished())
    {
      return null;
    }

    return new ResolvedLink($this->urlGenerator->generate($indexedUrl), $indexedUrl->name, null, $indexedUrl);
  }

  /**
   * isUrlParameterKey
   *
   * @param string $entityClass
   *
   * @return bool
   */
  private function isUrlParameterKey(string $entityClass): bool
  {
    return self::KEY_URL_PARAMETER === $entityClass || (class_exists($entityClass) && is_a($entityClass, UrlParameterInterface::class, true));
  }
}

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

namespace Austral\SeoBundle\Sitemap;

use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Context\UrlContextProviderInterface;
use Austral\SeoBundle\Controller\SitemapController;
use Austral\SeoBundle\EntityManager\UrlParameterEntityManager;
use Austral\SeoBundle\Index\IndexedUrl;
use Austral\SeoBundle\Index\UrlIndex;
use Austral\SeoBundle\Routing\UrlGenerator;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Austral Sitemap Builder.
 *
 * The sitemaps of the host of the request: the contexts served by this host, their URLs published, indexed, in the
 * sitemap and not protected (effective access of the index), with their last change (lastmod) and their
 * alternatives in the other languages (hreflang). A sitemap index lists the sitemaps when the host serves several
 * contexts or more than MAX_URLS URLs. A context that is not indexed (UrlContextSettings::$isIndex) has no URL in the
 * sitemaps, and its sitemaps are not in the sitemap index.
 *
 * @template T of object
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class SitemapBuilder
{
  /**
   * URLs by sitemap (sitemaps.org).
   */
  public const int MAX_URLS = 50000;

  /**
   * SitemapBuilder constructor
   *
   * @param UrlParameterEntityManager<T> $urlParameterEntityManager
   * @param UrlContextProviderInterface  $urlContextProvider
   * @param UrlIndex<T>                  $urlIndex
   * @param UrlGenerator<T>              $urlGenerator
   * @param UrlGeneratorInterface        $router
   * @param RequestStack                 $requestStack
   */
  public function __construct(
    private readonly UrlParameterEntityManager $urlParameterEntityManager,
    private readonly UrlContextProviderInterface $urlContextProvider,
    private readonly UrlIndex $urlIndex,
    private readonly UrlGenerator $urlGenerator,
    private readonly UrlGeneratorInterface $router,
    private readonly RequestStack $requestStack,
  ) {
  }

  /**
   * getContexts
   * The contexts served by the host of the request.
   *
   * @return list<UrlContext>
   */
  public function getContexts(): array
  {
    $host = $this->requestStack->getMainRequest()?->getHost();
    $contexts = [];
    foreach ($this->urlContextProvider->getContexts() as $context)
    {
      $contextHost = $this->urlContextProvider->getHost($context);
      if (null === $contextHost || null === $host || $contextHost === $host)
      {
        $contexts[] = $context;
      }
    }

    return $contexts;
  }

  /**
   * getContext
   * A context of the host of the request by its key.
   *
   * @param string $key
   *
   * @return UrlContext|null
   */
  public function getContext(string $key): ?UrlContext
  {
    foreach ($this->getContexts() as $context)
    {
      if ($context->getKey() === $key)
      {
        return $context;
      }
    }

    return null;
  }

  /**
   * getIndexedContexts
   * The contexts whose pages can be indexed (UrlContextSettings::$isIndex), whatever their host.
   *
   * @return list<UrlContext>
   */
  public function getIndexedContexts(): array
  {
    return array_values(array_filter($this->urlContextProvider->getContexts(), $this->isIndexed(...)));
  }

  /**
   * countPages
   * The number of sitemaps of a context.
   *
   * @param UrlContext $context
   *
   * @return int
   */
  public function countPages(UrlContext $context): int
  {
    $count = $this->urlParameterEntityManager->getRepository()?->countSitemapRows($context) ?? 0;

    return max(1, (int) ceil($count / self::MAX_URLS));
  }

  /**
   * needsIndex
   * Whether the host needs a sitemap index: several contexts, or more than MAX_URLS URLs.
   *
   * @param list<UrlContext> $contexts
   *
   * @return bool
   */
  public function needsIndex(array $contexts): bool
  {
    return \count($contexts) > 1 || (1 === \count($contexts) && $this->countPages($contexts[0]) > 1);
  }

  /**
   * getSitemaps
   * The absolute URLs of the sitemaps of the contexts (sitemap index), without the contexts that are not indexed.
   *
   * @param list<UrlContext> $contexts
   *
   * @return list<string>
   */
  public function getSitemaps(array $contexts): array
  {
    $sitemaps = [];
    foreach (array_filter($contexts, $this->isIndexed(...)) as $context)
    {
      $pages = $this->countPages($context);
      for ($page = 1; $page <= $pages; ++$page)
      {
        $sitemaps[] = $this->router->generate(SitemapController::ROUTE_SITEMAP_CONTEXT, ['context' => $context->getKey(), 'page' => $page], UrlGeneratorInterface::ABSOLUTE_URL);
      }
    }

    return $sitemaps;
  }

  /**
   * getUrls
   * The URLs of a page of the sitemap of a context, none when the context is not indexed.
   *
   * @param UrlContext $context
   * @param int        $page    From 1
   *
   * @return list<array{loc: string, lastmod: ?string, alternates: list<array{hreflang: string, href: string}>}>
   */
  public function getUrls(UrlContext $context, int $page = 1): array
  {
    if (!$this->isIndexed($context))
    {
      return [];
    }
    $urls = [];
    $rows = $this->urlParameterEntityManager->getRepository()?->selectSitemapRows($context, ($page - 1) * self::MAX_URLS, self::MAX_URLS) ?? [];
    foreach ($rows as $row)
    {
      $indexedUrl = $this->urlIndex->findById((string) $row['id'], $context);
      if (null === $indexedUrl || $indexedUrl->isProtected())
      {
        continue;
      }
      $urls[] = [
        'loc' => $this->urlGenerator->generateByPath((string) $row['path'], $context, (string) $row['objectClass'], [], UrlGeneratorInterface::ABSOLUTE_URL),
        'lastmod' => $row['updated'] instanceof \DateTimeInterface ? $row['updated']->format(\DateTimeInterface::W3C) : null,
        'alternates' => $this->alternates($indexedUrl),
      ];
    }

    return $urls;
  }

  /**
   * alternates
   * The URL and its alternatives published and public in the other languages indexed, nothing without alternative.
   *
   * @param IndexedUrl $indexedUrl
   *
   * @return list<array{hreflang: string, href: string}>
   */
  private function alternates(IndexedUrl $indexedUrl): array
  {
    $alternates = array_filter($this->urlIndex->getAlternates($indexedUrl), fn (IndexedUrl $url): bool => $url->isPublished() && !$url->isProtected() && $this->isIndexed($url->context));
    if ([] === $alternates)
    {
      return [];
    }
    $links = [];
    foreach ([$indexedUrl, ...$alternates] as $url)
    {
      $href = $this->urlGenerator->generate($url, [], null, UrlGeneratorInterface::ABSOLUTE_URL);
      if (null !== $href)
      {
        $links[] = ['hreflang' => str_replace('_', '-', $url->getLanguage()), 'href' => $href];
      }
    }

    return $links;
  }

  /**
   * isIndexed
   * Whether the pages of a context can be indexed.
   *
   * @param UrlContext $context
   *
   * @return bool
   */
  private function isIndexed(UrlContext $context): bool
  {
    return $this->urlContextProvider->getSettings($context)->isIndex;
  }
}

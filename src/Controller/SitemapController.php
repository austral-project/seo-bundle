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

namespace Austral\SeoBundle\Controller;

use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Index\UrlIndex;
use Austral\SeoBundle\Sitemap\SitemapBuilder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\Cache\TagAwareCacheInterface;
use Twig\Environment;

/**
 * Austral Sitemap Controller.
 *
 * Routes austral_seo_sitemap (/sitemap.xml: the sitemap of the context of the host, or the sitemap index when the
 * host has several contexts or more than 50 000 URLs) and austral_seo_sitemap_context (/sitemap-{context}-{page}.xml:
 * a page of the sitemap of a context). The XML is kept in the tag-aware pool of cache-bundle with the index of the
 * URLs (invalidated with it), by host and by contexts indexed: the absolute URLs come from the host of the request,
 * which must be checked by framework.trusted_hosts. The templates are overridden in
 * templates/bundles/AustralSeoBundle/sitemap/.
 *
 * @template T of object
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class SitemapController
{
  public const string ROUTE_SITEMAP = 'austral_seo_sitemap';
  public const string ROUTE_SITEMAP_CONTEXT = 'austral_seo_sitemap_context';

  public const string TEMPLATE_SITEMAP = '@AustralSeo/sitemap/sitemap.xml.twig';
  public const string TEMPLATE_INDEX = '@AustralSeo/sitemap/sitemap-index.xml.twig';

  /**
   * SitemapController constructor
   *
   * @param SitemapBuilder<T>           $sitemapBuilder
   * @param Environment                 $twig
   * @param TagAwareCacheInterface|null $cache          null without cache
   */
  public function __construct(
    private readonly SitemapBuilder $sitemapBuilder,
    private readonly Environment $twig,
    private readonly ?TagAwareCacheInterface $cache = null,
  ) {
  }

  /**
   * index
   * /sitemap.xml
   *
   * @param Request $request
   *
   * @return Response
   *
   * @throws NotFoundHttpException when the host has no context
   */
  public function index(Request $request): Response
  {
    $contexts = $this->sitemapBuilder->getContexts();
    if ([] === $contexts)
    {
      throw new NotFoundHttpException('No sitemap for this host.');
    }
    $content = $this->cached("index.{$this->cacheVersion($request)}", function () use ($contexts): string {
      if ($this->sitemapBuilder->needsIndex($contexts))
      {
        return $this->twig->render(self::TEMPLATE_INDEX, ['sitemaps' => $this->sitemapBuilder->getSitemaps($contexts)]);
      }

      return $this->twig->render(self::TEMPLATE_SITEMAP, ['urls' => $this->sitemapBuilder->getUrls($contexts[0])]);
    });

    return $this->response($content);
  }

  /**
   * context
   * /sitemap-{context}-{page}.xml
   *
   * @param Request $request
   * @param string  $context Key of the context
   * @param int     $page
   *
   * @return Response
   *
   * @throws NotFoundHttpException when the context is not served by the host or the page does not exist
   */
  public function context(Request $request, string $context, int $page = 1): Response
  {
    $urlContext = $this->sitemapBuilder->getContext($context);
    if (null === $urlContext || $page < 1 || $page > $this->sitemapBuilder->countPages($urlContext))
    {
      throw new NotFoundHttpException('Unknown sitemap.');
    }
    $content = $this->cached("{$urlContext->getKey()}.{$page}.{$this->cacheVersion($request)}", fn (): string => $this->twig->render(self::TEMPLATE_SITEMAP, [
      'urls' => $this->sitemapBuilder->getUrls($urlContext, $page),
    ]));

    return $this->response($content);
  }

  /**
   * cacheVersion
   * What changes the sitemaps without a change of URL: the host, and the contexts indexed (settings of the contexts).
   *
   * @param Request $request
   *
   * @return string
   */
  private function cacheVersion(Request $request): string
  {
    $keys = array_map(static fn (UrlContext $context): string => $context->getKey(), $this->sitemapBuilder->getIndexedContexts());

    return md5(implode('|', [$request->getHost(), ...$keys]));
  }

  /**
   * cached
   * A sitemap from the cache, built when it is not there.
   *
   * @param string             $key
   * @param callable(): string $build
   *
   * @return string
   */
  private function cached(string $key, callable $build): string
  {
    if (null === $this->cache)
    {
      return $build();
    }

    return $this->cache->get(UrlIndex::CACHE_TAG.'.sitemap.'.$key, static function (ItemInterface $item) use ($build): string {
      $item->tag([UrlIndex::CACHE_TAG]);

      return $build();
    });
  }

  /**
   * response
   *
   * @param string $content
   *
   * @return Response
   */
  private function response(string $content): Response
  {
    return new Response($content, Response::HTTP_OK, ['Content-Type' => 'application/xml; charset=UTF-8']);
  }
}

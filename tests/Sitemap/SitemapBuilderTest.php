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

namespace Austral\SeoBundle\Tests\Sitemap;

use Austral\Contracts\Enum\PublicationStatus;
use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Context\UrlContextSettings;
use Austral\SeoBundle\Routing\UrlGenerator;
use Austral\SeoBundle\Sitemap\SitemapBuilder;
use Austral\SeoBundle\Tests\Fixtures\Entity\Page;
use Austral\SeoBundle\Tests\Fixtures\Entity\UrlParameter;
use Austral\SeoBundle\Tests\Fixtures\MultiDomainUrlContextProvider;
use Austral\SeoBundle\Tests\Fixtures\SeoKit;
use Austral\SeoBundle\Tests\Fixtures\TestRouter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\RequestContext;

/**
 * The sitemaps of the host of the request: the URLs published, indexed, in the sitemap and not protected, with their
 * alternatives; a sitemap index for several contexts or more than 50 000 URLs.
 */
#[CoversClass(SitemapBuilder::class)]
final class SitemapBuilderTest extends TestCase
{
  public function testTheUrlsOfTheSitemap(): void
  {
    $kit = new SeoKit();
    $about = $kit->page('About');
    $kit->page('Team', $about);
    $unpublished = $kit->page('Unpublished');
    $noIndex = $kit->page('No index');
    $notInSitemap = $kit->page('Not in sitemap');
    $private = $kit->page('Private');
    $kit->page('Private child', $private);
    $kit->save();
    $this->change($kit, $unpublished, static fn (UrlParameter $url) => $url->setStatus(PublicationStatus::Unpublished));
    $this->change($kit, $noIndex, static fn (UrlParameter $url) => $url->setIsIndex(false));
    $this->change($kit, $notInSitemap, static fn (UrlParameter $url) => $url->setInSitemap(false));
    $kit->protect($private);

    $urls = $this->builder($kit)->getUrls($kit->context());

    self::assertSame(['https://www.site.test/about', 'https://www.site.test/about/team'], array_column($urls, 'loc'));
    self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/', (string) $urls[0]['lastmod']);
    self::assertSame([], $urls[0]['alternates'], 'No other language.');
  }

  public function testTheAlternatesOfAUrl(): void
  {
    $kit = new SeoKit(['languages' => ['fr', 'en']]);
    $page = $kit->page('About');
    $kit->save();
    $this->change($kit, $page, static fn (UrlParameter $url) => $url->setPathLast('a-propos'), $kit->context('fr'));

    $urls = $this->builder($kit)->getUrls($kit->context('en'));

    self::assertSame([
      ['hreflang' => 'en', 'href' => 'https://www.site.test/about'],
      ['hreflang' => 'fr', 'href' => 'https://www.site.test/a-propos'],
    ], $urls[0]['alternates']);
  }

  public function testTheAlternatesOfLanguagesWithATerritory(): void
  {
    $kit = new SeoKit(['languages' => ['fr_FR', 'en_GB']]);
    $kit->page('About');
    $kit->save();

    $urls = $this->builder($kit)->getUrls($kit->context('fr_FR'));

    self::assertSame(['fr-FR', 'en-GB'], array_column($urls[0]['alternates'], 'hreflang'));
  }

  /**
   * A context that is not indexed has no URL in the sitemaps, as page or as alternate, and is not in the sitemap index.
   */
  public function testAContextNotIndexedIsOutOfTheSitemaps(): void
  {
    $contexts = [new UrlContext('a', 'fr'), new UrlContext('a', 'en')];
    $provider = new MultiDomainUrlContextProvider($contexts, ['a' => 'www.site.test']);
    $provider->settings['domain-a_en'] = new UrlContextSettings(false);
    $kit = new SeoKit([], $provider);
    $kit->page('About');
    $kit->save();
    $builder = $this->builder($kit);

    self::assertSame([], $builder->getUrls($contexts[1]));
    self::assertSame([], $builder->getUrls($contexts[0])[0]['alternates']);
    self::assertSame(['https://www.site.test/sitemap-domain-a_fr-1.xml'], $builder->getSitemaps($builder->getContexts()));
    self::assertSame([$contexts[0]], $builder->getIndexedContexts());
  }

  /**
   * The contexts of the host of the request only.
   */
  public function testTheContextsOfTheHost(): void
  {
    $contexts = [new UrlContext('a', 'fr'), new UrlContext('a', 'en'), new UrlContext('b', 'fr')];
    $kit = new SeoKit([], new MultiDomainUrlContextProvider($contexts, ['a' => 'www.site.test', 'b' => 'other.test']));
    $builder = $this->builder($kit);

    self::assertEquals([$contexts[0], $contexts[1]], $builder->getContexts());
    self::assertEquals($contexts[1], $builder->getContext('domain-a_en'));
    self::assertNull($builder->getContext('domain-b_fr'), 'Another host.');
    self::assertNull($builder->getContext('unknown'));
    self::assertTrue($builder->needsIndex($builder->getContexts()));
    self::assertSame([
      'https://www.site.test/sitemap-domain-a_fr-1.xml',
      'https://www.site.test/sitemap-domain-a_en-1.xml',
    ], $builder->getSitemaps($builder->getContexts()));
  }

  public function testASingleContextNeedsNoIndex(): void
  {
    $kit = new SeoKit();
    $builder = $this->builder($kit);

    self::assertSame(1, $builder->countPages($kit->context()), 'One page, even empty.');
    self::assertFalse($builder->needsIndex($builder->getContexts()));
  }

  /**
   * More than 50 000 URLs: several sitemaps. In its own process: the index of 50 001 URLs is large.
   */
  #[RunInSeparateProcess]
  public function testMoreThanTheMaximumOfUrls(): void
  {
    $kit = new SeoKit();
    $kit->doctrine->getConnection()->executeStatement(
      'INSERT INTO austral_seo_url_parameter (id, object_class, object_id, domain_id, language, path, path_last, name, status, is_index, is_follow, in_sitemap, is_tree_view, access)
      WITH RECURSIVE counter(x) AS (SELECT 1 UNION ALL SELECT x + 1 FROM counter WHERE x < '.(SitemapBuilder::MAX_URLS + 1).")
      SELECT 'id-' || x, 'Page', 'object-' || x, NULL, 'en', 'page-' || x, 'page-' || x, NULL, 'published', 1, 1, 1, 1, 'public' FROM counter"
    );
    $builder = $this->builder($kit);

    self::assertSame(2, $builder->countPages($kit->context()));
    self::assertTrue($builder->needsIndex([$kit->context()]));
    self::assertSame([
      'https://www.site.test/sitemap-default_en-1.xml',
      'https://www.site.test/sitemap-default_en-2.xml',
    ], $builder->getSitemaps([$kit->context()]));
    self::assertCount(1, $builder->getUrls($kit->context(), 2));
  }

  /**
   * Changes the URL of a page and saves it.
   *
   * @param \Closure(UrlParameter): mixed $change
   */
  private function change(SeoKit $kit, Page $page, \Closure $change, ?UrlContext $context = null): void
  {
    $url = $kit->url($page, $context);
    self::assertInstanceOf(UrlParameter::class, $url);
    $change($url);
    $kit->save();
  }

  /**
   * The builder of a request on https://www.site.test.
   *
   * @return SitemapBuilder<object>
   */
  private function builder(SeoKit $kit): SitemapBuilder
  {
    $request = Request::create('https://www.site.test/sitemap.xml');
    $kit->requestStack->push($request);
    $router = TestRouter::create(new RequestContext()->fromRequest($request));
    $urlGenerator = new UrlGenerator($router, $kit->requestStack, $kit->index, $kit->contextProvider, $kit->registry, $kit->configuration);

    return new SitemapBuilder($kit->urlParameters, $kit->contextProvider, $kit->index, $urlGenerator, $router, $kit->requestStack);
  }
}

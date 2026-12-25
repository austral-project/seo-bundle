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

namespace Austral\SeoBundle\Tests\Controller;

use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Context\UrlContextSettings;
use Austral\SeoBundle\Controller\SitemapController;
use Austral\SeoBundle\Routing\UrlGenerator;
use Austral\SeoBundle\Sitemap\SitemapBuilder;
use Austral\SeoBundle\Tests\Fixtures\MultiDomainUrlContextProvider;
use Austral\SeoBundle\Tests\Fixtures\SeoKit;
use Austral\SeoBundle\Tests\Fixtures\TestRouter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\RequestContext;
use Symfony\Contracts\Cache\TagAwareCacheInterface;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

/**
 * /sitemap.xml (a sitemap, or the sitemap index) and /sitemap-{context}-{page}.xml, with the templates of the bundle.
 */
#[CoversClass(SitemapController::class)]
final class SitemapControllerTest extends TestCase
{
  public function testTheSitemapOfASingleContext(): void
  {
    $kit = new SeoKit();
    $kit->page('About');
    $kit->save();
    $request = $this->request($kit);

    $response = $this->controller($kit)->index($request);

    self::assertSame(Response::HTTP_OK, $response->getStatusCode());
    self::assertSame('application/xml; charset=UTF-8', $response->headers->get('Content-Type'));
    $xml = $this->xml($response);
    self::assertSame('urlset', $xml->getName());
    self::assertSame('https://www.site.test/about', (string) $xml->url[0]->loc);
    self::assertNotSame('', (string) $xml->url[0]->lastmod);
  }

  public function testTheAlternatesOfTheUrls(): void
  {
    $kit = new SeoKit(['languages' => ['fr', 'en']]);
    $kit->page('About');
    $kit->save();
    $request = $this->request($kit);

    $xml = $this->xml($this->controller($kit)->context($request, 'default_fr', 1));

    $links = $xml->url[0]->children('http://www.w3.org/1999/xhtml')->link;
    self::assertCount(2, $links);
    self::assertSame('fr', (string) $links[0]->attributes()['hreflang']);
    self::assertSame('alternate', (string) $links[0]->attributes()['rel']);
    self::assertSame('https://www.site.test/about', (string) $links[1]->attributes()['href']);
  }

  public function testTheSitemapIndexOfSeveralContexts(): void
  {
    $kit = new SeoKit(['languages' => ['fr', 'en']]);
    $request = $this->request($kit);

    $xml = $this->xml($this->controller($kit)->index($request));

    self::assertSame('sitemapindex', $xml->getName());
    self::assertSame('https://www.site.test/sitemap-default_fr-1.xml', (string) $xml->sitemap[0]->loc);
    self::assertSame('https://www.site.test/sitemap-default_en-1.xml', (string) $xml->sitemap[1]->loc);
  }

  public function testNoSitemapForAnUnknownHost(): void
  {
    $kit = new SeoKit([], new MultiDomainUrlContextProvider([new UrlContext('a', 'fr')], ['a' => 'a.test']));
    $request = $this->request($kit);

    $this->expectException(NotFoundHttpException::class);
    $this->controller($kit)->index($request);
  }

  public function testAnUnknownContext(): void
  {
    $kit = new SeoKit();
    $request = $this->request($kit);

    $this->expectException(NotFoundHttpException::class);
    $this->controller($kit)->context($request, 'unknown', 1);
  }

  public function testAPageOutOfTheSitemaps(): void
  {
    $kit = new SeoKit();
    $request = $this->request($kit);
    $controller = $this->controller($kit);

    self::assertSame(Response::HTTP_OK, $controller->context($request, 'default_en', 1)->getStatusCode());
    $this->expectException(NotFoundHttpException::class);
    $controller->context($request, 'default_en', 2);
  }

  public function testThePageZeroDoesNotExist(): void
  {
    $kit = new SeoKit();
    $request = $this->request($kit);

    $this->expectException(NotFoundHttpException::class);
    $this->controller($kit)->context($request, 'default_en', 0);
  }

  /**
   * In the cache, dropped with the index when URLs are saved.
   */
  public function testTheSitemapIsKeptInTheCacheUntilTheUrlsChange(): void
  {
    $cache = new TagAwareAdapter(new ArrayAdapter());
    $kit = new SeoKit([], null, $cache);
    $kit->page('About');
    $kit->save();
    $request = $this->request($kit);
    $controller = $this->controller($kit, $cache);
    $first = (string) $controller->index($request)->getContent();
    $kit->queries->clear();

    self::assertSame($first, (string) $controller->index($request)->getContent());
    self::assertSame([], $kit->queries->selects());

    $kit->page('Contact');
    $kit->save();
    self::assertStringContainsString('https://www.site.test/contact', (string) $controller->index($request)->getContent());
  }

  /**
   * The indexing of a context is disabled in its settings (a domain): no URL any more, whatever the cache holds.
   */
  public function testTheSitemapOfAContextNoLongerIndexed(): void
  {
    $cache = new TagAwareAdapter(new ArrayAdapter());
    $provider = new MultiDomainUrlContextProvider([new UrlContext('a', 'fr')], ['a' => 'www.site.test']);
    $kit = new SeoKit([], $provider, $cache);
    $kit->page('About');
    $kit->save();
    $request = $this->request($kit);
    $controller = $this->controller($kit, $cache);
    self::assertCount(1, $this->xml($controller->index($request))->url);

    $provider->settings['domain-a_fr'] = new UrlContextSettings(false);

    self::assertCount(0, $this->xml($controller->index($request))->url);
    self::assertCount(0, $this->xml($controller->context($request, 'domain-a_fr', 1))->url);
  }

  /**
   * A site answering on two hosts: the sitemap of a context is kept in the cache by host (never the URLs of another
   * host).
   */
  public function testTheSitemapsAreKeptInTheCacheByHost(): void
  {
    $cache = new TagAwareAdapter(new ArrayAdapter());
    $kit = new SeoKit([], null, $cache);
    $kit->page('About');
    $kit->save();

    $first = $this->request($kit, 'www.site.test');
    $firstContent = (string) $this->controller($kit, $cache)->context($first, 'default_en', 1)->getContent();
    $kit->requestStack->pop();
    $second = $this->request($kit, 'other.test');
    $secondContent = (string) $this->controller($kit, $cache)->context($second, 'default_en', 1)->getContent();

    self::assertStringContainsString('https://www.site.test/about', $firstContent);
    self::assertStringContainsString('https://other.test/about', $secondContent);
    self::assertStringContainsString('https://other.test/about', (string) $this->controller($kit, $cache)->index($second)->getContent());
  }

  private function request(SeoKit $kit, string $host = 'www.site.test'): Request
  {
    $request = Request::create("https://{$host}/sitemap.xml");
    $kit->requestStack->push($request);

    return $request;
  }

  /**
   * @return SitemapController<object>
   */
  private function controller(SeoKit $kit, ?TagAwareCacheInterface $cache = null): SitemapController
  {
    $request = $kit->requestStack->getMainRequest();
    self::assertNotNull($request);
    $router = TestRouter::create(new RequestContext()->fromRequest($request));
    $urlGenerator = new UrlGenerator($router, $kit->requestStack, $kit->index, $kit->contextProvider, $kit->registry, $kit->configuration);
    $builder = new SitemapBuilder($kit->urlParameters, $kit->contextProvider, $kit->index, $urlGenerator, $router, $kit->requestStack);
    $loader = new FilesystemLoader();
    $loader->addPath(\dirname(__DIR__, 2).'/templates', 'AustralSeo');

    return new SitemapController($builder, new Environment($loader, ['strict_variables' => true]), $cache);
  }

  private function xml(Response $response): \SimpleXMLElement
  {
    $xml = simplexml_load_string((string) $response->getContent());
    self::assertInstanceOf(\SimpleXMLElement::class, $xml, 'A valid XML document.');

    return $xml;
  }
}

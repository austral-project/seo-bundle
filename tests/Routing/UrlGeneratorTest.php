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

namespace Austral\SeoBundle\Tests\Routing;

use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Routing\UrlGenerator;
use Austral\SeoBundle\Tests\Fixtures\Entity\Document;
use Austral\SeoBundle\Tests\Fixtures\Entity\News;
use Austral\SeoBundle\Tests\Fixtures\Entity\Page;
use Austral\SeoBundle\Tests\Fixtures\MultiDomainUrlContextProvider;
use Austral\SeoBundle\Tests\Fixtures\SeoKit;
use Austral\SeoBundle\Tests\Fixtures\TestRouter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGenerator as SymfonyUrlGenerator;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Router;

/**
 * The URLs of the objects with the route of the pages (or of the entity), the host of their context; the router of
 * the application is never changed.
 */
#[CoversClass(UrlGenerator::class)]
final class UrlGeneratorTest extends TestCase
{
  public function testThePathOfAnObject(): void
  {
    $kit = new SeoKit();
    $shoes = $kit->page('Shoes', $kit->page('Products'));
    $kit->save();
    $generator = $this->generator($kit);

    self::assertSame('/products/shoes', $generator->generate($shoes));
    self::assertSame('/products/shoes', $generator->path($shoes));
    $urlParameter = $kit->url($shoes);
    $indexedUrl = $kit->index->find(Page::class, $shoes->getId());
    self::assertNotNull($urlParameter);
    self::assertNotNull($indexedUrl);
    self::assertSame('/products/shoes', $generator->generate($urlParameter));
    self::assertSame('/products/shoes', $generator->generate($indexedUrl));
  }

  public function testNothingForAnObjectWithoutUrl(): void
  {
    $kit = new SeoKit();
    $generator = $this->generator($kit);

    self::assertNull($generator->generate(new Document()));
    self::assertNull($generator->generate(new Page('Not saved')));
    self::assertNull($generator->url(new \stdClass()));
  }

  public function testTheHomepageHasItsRoute(): void
  {
    $kit = new SeoKit();
    $home = $kit->page('Home', null, '');
    $kit->save();

    self::assertSame('/', $this->generator($kit)->generate($home));
  }

  /**
   * #[UrlParameterObject(route: ...)] changes the route of an entity.
   */
  public function testTheRouteOfTheEntity(): void
  {
    $kit = new SeoKit();
    $news = new News('Big News');
    $kit->doctrine->persist($news);
    $kit->save();

    self::assertSame('/news/big-news', $this->generator($kit)->generate($news));
  }

  public function testTheRouteOfTheConfiguration(): void
  {
    $kit = new SeoKit(['routes' => ['page' => 'test_localized_page', 'homepage' => 'test_localized_homepage'], 'languages' => ['fr', 'en']]);
    $page = $kit->page('About');
    $home = $kit->page('Home', null, '');
    $kit->save();
    $generator = $this->generator($kit);

    self::assertSame('/fr/about', $generator->generate($page, [], $kit->context('fr')));
    self::assertSame('/en/about', $generator->generate($page, [], $kit->context('en')));
    self::assertSame('/en/', $generator->generate($home, [], $kit->context('en')));
  }

  /**
   * The language is not added to a route without "_locale", the other parameters go in the query.
   */
  public function testTheParametersAreGiven(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('About');
    $kit->save();

    self::assertSame('/about?page=2', $this->generator($kit)->generate($page, ['page' => 2]));
  }

  /**
   * A "_locale" given for a route without "_locale" is not added to the query (as in the first version: it was removed).
   */
  public function testALocaleGivenForARouteWithoutLocaleIsIgnored(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('About');
    $kit->save();

    self::assertSame('/about?page=2', $this->generator($kit)->generate($page, ['page' => 2, '_locale' => 'fr']));
  }

  /**
   * The language of the route is found without the collection of the routes (any URL generator of Symfony), once by
   * route; a language given is kept.
   */
  public function testTheLanguageOfARouteWithoutTheRouteCollection(): void
  {
    $kit = new SeoKit(['routes' => ['page' => 'test_localized_page'], 'languages' => ['fr', 'en']]);
    $page = $kit->page('About');
    $news = new News('Big News');
    $kit->doctrine->persist($news);
    $kit->save();
    $routes = TestRouter::create()->getRouteCollection();
    $generator = new UrlGenerator(new SymfonyUrlGenerator($routes, new RequestContext()), $kit->requestStack, $kit->index, $kit->contextProvider, $kit->registry, $kit->configuration);

    self::assertSame('/fr/about', $generator->generate($page, [], $kit->context('fr')));
    self::assertSame('/en/about', $generator->generate($page, [], $kit->context('en')));
    self::assertSame('/de/about', $generator->generate($page, ['_locale' => 'de'], $kit->context('en')));
    self::assertSame('/news/big-news', $generator->generate($news, [], $kit->context('en')), 'A route without "_locale".');
    self::assertSame('/news/big-news', $generator->generate($news, [], $kit->context('fr')));
  }

  public function testTheAbsoluteUrlOnTheHostOfTheRequest(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('About');
    $kit->save();
    $request = Request::create('https://www.site.test/about');
    $kit->requestStack->push($request);
    $router = TestRouter::create(new RequestContext()->fromRequest($request));

    self::assertSame('https://www.site.test/about', $this->generator($kit, $router)->url($page));
  }

  /**
   * Another domain: its host, the router keeps the host of the request.
   */
  public function testTheUrlOfAnotherDomainHasItsHost(): void
  {
    $contexts = [new UrlContext('a', 'fr'), new UrlContext('b', 'fr')];
    $provider = new MultiDomainUrlContextProvider($contexts, ['a' => 'a.test', 'b' => 'b.test']);
    $kit = new SeoKit([], $provider);
    $page = $kit->page('Event');
    $kit->save();
    $request = Request::create('http://a.test/');
    $kit->requestStack->push($request);
    $router = TestRouter::create(new RequestContext()->fromRequest($request));
    $before = clone $router->getContext();
    $generator = $this->generator($kit, $router);

    self::assertSame('/event', $generator->generate($page, [], $contexts[0]));
    self::assertSame('http://a.test/event', $generator->url($page, [], $contexts[0]));
    self::assertSame('https://b.test/event', $generator->generate($page, [], $contexts[1]));
    self::assertSame('https://b.test/event', $generator->url($page, [], $contexts[1]));
    self::assertSame('//b.test/event', $generator->generate($page, [], $contexts[1], UrlGeneratorInterface::NETWORK_PATH));
    self::assertSame('event', $generator->generate($page, [], $contexts[1], UrlGeneratorInterface::RELATIVE_PATH));
    self::assertEquals($before, $router->getContext(), 'The router is not changed.');
  }

  public function testTheUrlOfAContextWithoutRequest(): void
  {
    $contexts = [new UrlContext('b', 'fr')];
    $provider = new MultiDomainUrlContextProvider($contexts, ['b' => 'b.test']);
    $kit = new SeoKit([], $provider);
    $page = $kit->page('Event');
    $kit->save();

    self::assertSame('https://b.test/event', $this->generator($kit)->generate($page));
  }

  public function testAnAbsoluteUrlFromAPathGivenByAUser(): void
  {
    $contexts = [new UrlContext('a', 'fr'), new UrlContext('b', 'fr')];
    $provider = new MultiDomainUrlContextProvider($contexts, ['a' => 'a.test', 'b' => 'b.test']);
    $kit = new SeoKit([], $provider);
    $kit->requestStack->push(Request::create('http://a.test/page'));
    $generator = $this->generator($kit);

    self::assertSame('https://other.test/x', $generator->absolute('https://other.test/x', $contexts[0]));
    self::assertSame('HTTP://other.test/x', $generator->absolute('HTTP://other.test/x', $contexts[0]));
    self::assertSame('http://a.test/canonical', $generator->absolute('/canonical', $contexts[0]));
    self::assertSame('http://a.test/canonical', $generator->absolute('canonical', $contexts[0]));
    self::assertSame('https://b.test/canonical', $generator->absolute('canonical', $contexts[1]));
  }

  /**
   * @return UrlGenerator<object>
   */
  private function generator(SeoKit $kit, ?Router $router = null): UrlGenerator
  {
    return new UrlGenerator($router ?? TestRouter::create(), $kit->requestStack, $kit->index, $kit->contextProvider, $kit->registry, $kit->configuration);
  }
}

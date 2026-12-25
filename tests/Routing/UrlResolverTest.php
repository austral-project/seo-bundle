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

use Austral\SeoBundle\Routing\UrlResolver;
use Austral\SeoBundle\Tests\Fixtures\Entity\Document;
use Austral\SeoBundle\Tests\Fixtures\Entity\Page;
use Austral\SeoBundle\Tests\Fixtures\Entity\Product;
use Austral\SeoBundle\Tests\Fixtures\Entity\ProductTranslate;
use Austral\SeoBundle\Tests\Fixtures\Entity\Redirection;
use Austral\SeoBundle\Tests\Fixtures\Entity\UrlParameter;
use Austral\SeoBundle\Tests\Fixtures\SeoKit;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * A path of a context gives its URL, or else the active redirection of the path, or else nothing. A URL gives its
 * object, with its translation in the language of the URL.
 */
#[CoversClass(UrlResolver::class)]
final class UrlResolverTest extends TestCase
{
  /**
   * @return iterable<string, array{string}>
   */
  public static function paths(): iterable
  {
    yield 'path' => ['products/shoes'];
    yield 'slashes' => ['/products/shoes/'];
  }

  #[DataProvider('paths')]
  public function testThePathOfAUrl(string $path): void
  {
    $kit = new SeoKit();
    $shoes = $kit->page('Shoes', $kit->page('Products'));
    $kit->save();

    $urlParameter = $this->resolver($kit)->resolve($path);

    self::assertInstanceOf(UrlParameter::class, $urlParameter);
    self::assertSame($shoes->getId(), $urlParameter->getObjectId());
  }

  /**
   * The path is given decoded by the caller (the router decodes it): it is never decoded again, an encoded path is
   * not the path of the URL (no double decoding).
   */
  public function testAnEncodedPathIsNotDecoded(): void
  {
    $kit = new SeoKit();
    $kit->page('Shoes', $kit->page('Products'));
    $kit->save();

    self::assertNull($this->resolver($kit)->resolve('products%2Fshoes'));
    self::assertNull($this->resolver($kit)->resolveUrlParameter('products%2Fshoes'));
  }

  public function testTheHomepage(): void
  {
    $kit = new SeoKit();
    $home = $kit->page('Home', null, '');
    $kit->save();

    self::assertSame($home->getId(), $this->resolver($kit)->resolveUrlParameter('/')?->getObjectId());
  }

  public function testTheActiveRedirectionOfAPath(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('Products');
    $kit->save();
    $url = $kit->url($page);
    self::assertInstanceOf(UrlParameter::class, $url);
    $url->setPathLast('catalog');
    $kit->save();

    $redirection = $this->resolver($kit)->resolve('products');

    self::assertInstanceOf(Redirection::class, $redirection);
    self::assertSame('catalog', $redirection->getUrlDestination());
    self::assertNull($this->resolver($kit)->resolveUrlParameter('products'), 'Without the redirections.');
  }

  public function testAnInactiveRedirectionIsIgnored(): void
  {
    $kit = new SeoKit();
    $redirection = new Redirection();
    $redirection->setUrlSource('old')->setUrlDestination('new')->setLanguage(SeoKit::DEFAULT_LANGUAGE)->setIsActive(false);
    $kit->doctrine->persist($redirection);
    $kit->save();

    self::assertNull($this->resolver($kit)->resolve('old'));
  }

  /**
   * @return iterable<string, array{string, int, bool}>
   */
  public static function destinationsOfASource(): iterable
  {
    yield 'itself' => ['old/page', 301, false];
    yield 'itself with a query' => ['old/page?from=mail', 302, false];
    yield 'itself, gone' => ['old/page', 410, true];
    yield 'another path' => ['old/page-2', 301, true];
    yield 'homepage' => ['/', 301, true];
  }

  /**
   * A redirection to its own path, saved before the form refused it, is ignored: it would never end.
   */
  #[DataProvider('destinationsOfASource')]
  public function testARedirectionToItselfIsIgnored(string $urlDestination, int $statusCode, bool $isResolved): void
  {
    $kit = new SeoKit();
    $redirection = new Redirection();
    $redirection->setUrlSource('old/page')->setUrlDestination($urlDestination)->setStatusCode($statusCode)->setLanguage(SeoKit::DEFAULT_LANGUAGE)->setIsActive(true);
    $kit->doctrine->persist($redirection);
    $kit->save();

    self::assertSame($isResolved, null !== $this->resolver($kit)->resolve('/old/page/'));
  }

  public function testAnUnknownPath(): void
  {
    self::assertNull($this->resolver(new SeoKit())->resolve('unknown'));
  }

  /**
   * The URL of another language is not the URL of the current one.
   */
  public function testThePathIsSearchedInTheContextOnly(): void
  {
    $kit = new SeoKit(['languages' => ['fr', 'en']]);
    $page = $kit->page('About');
    $kit->save();
    $url = $kit->url($page, $kit->context('en'));
    self::assertInstanceOf(UrlParameter::class, $url);
    $url->setPathLast('about-us');
    $kit->save();

    self::assertSame('fr', $this->resolver($kit)->resolve('about', $kit->context('fr'))?->getLanguage());
    self::assertInstanceOf(Redirection::class, $this->resolver($kit)->resolve('about', $kit->context('en')));
    self::assertNull($this->resolver($kit)->resolve('about-us', $kit->context('fr')));
    self::assertNull($this->resolver($kit)->resolve('about', $kit->context('de')));
  }

  /**
   * The current context by default: the language of the request.
   */
  public function testTheCurrentContextByDefault(): void
  {
    $kit = new SeoKit(['languages' => ['fr', 'en']]);
    $page = $kit->page('About');
    $kit->save();
    $kit->requestStack->push(Request::create('/about'));
    $kit->httpRequest->setLanguage('en');

    self::assertSame('en', $this->resolver($kit)->resolve('about')?->getLanguage());
    self::assertSame($page->getId(), $this->resolver($kit)->resolveUrlParameter('about')?->getObjectId());
  }

  public function testTheUrlOfThePageIsKeptInTheRequest(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('About');
    $kit->save();
    $url = $kit->url($page);
    self::assertInstanceOf(UrlParameter::class, $url);
    $request = Request::create('/about');
    $resolver = $this->resolver($kit);

    self::assertNull($resolver->getRequestUrlParameter($request));
    $resolver->setRequestUrlParameter($request, $url);

    self::assertSame($url, $request->attributes->get(UrlResolver::REQUEST_ATTRIBUTE));
    self::assertSame($url, $resolver->getRequestUrlParameter($request));
    self::assertNull($resolver->getRequestUrlParameter(null));
    $request->attributes->set(UrlResolver::REQUEST_ATTRIBUTE, 'not a url');
    self::assertNull($resolver->getRequestUrlParameter($request));
  }

  public function testOneQueryForAPath(): void
  {
    $kit = new SeoKit();
    $kit->page('About');
    $kit->save();
    $kit->queries->clear();

    $this->resolver($kit)->resolve('about');

    self::assertCount(1, $kit->queries->selects());
  }

  /**
   * The object of a URL in one query; an object already held by Doctrine without query.
   */
  public function testTheObjectOfAUrl(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('About');
    $kit->save();
    $url = $kit->url($page);
    self::assertInstanceOf(UrlParameter::class, $url);
    $kit->queries->clear();
    $resolver = $this->resolver($kit);

    $object = $resolver->resolveObject($url);

    self::assertInstanceOf(Page::class, $object);
    self::assertSame($page->getId(), $object->getId());
    self::assertSame('About', $object->getName());
    self::assertCount(1, $kit->queries->selects());
    $kit->queries->clear();
    self::assertSame($object, $resolver->resolveObject($url));
    self::assertSame([], $kit->queries->selects(), 'Held by Doctrine: no query.');
  }

  public function testTheObjectOfAnIndexedUrl(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('About');
    $kit->save();
    $indexedUrl = $kit->index->findByObject($page);
    self::assertNotNull($indexedUrl);

    $object = $this->resolver($kit)->resolveObject($indexedUrl);

    self::assertInstanceOf(Page::class, $object);
    self::assertSame($page->getId(), $object->getId());
  }

  /**
   * A translated object is loaded with its translations in the same query; its current translation is the one of the
   * language of the URL.
   */
  public function testATranslatedObjectInTheLanguageOfTheUrl(): void
  {
    $kit = new SeoKit(['languages' => ['fr', 'en']]);
    $product = new Product();
    $product->addTranslateByLanguage(new ProductTranslate('Chaussures', 'fr'))->addTranslateByLanguage(new ProductTranslate('Shoes', 'en'));
    $kit->doctrine->persist($product);
    $kit->save();
    $url = $kit->url($product, $kit->context('fr'));
    self::assertInstanceOf(UrlParameter::class, $url);
    self::assertSame('chaussures', $url->getPath());
    $kit->queries->clear();

    $object = $this->resolver($kit)->resolveObject($url);

    self::assertInstanceOf(Product::class, $object);
    self::assertSame('fr', $object->getLanguageCurrent());
    self::assertSame('Chaussures', $object->getTitle());
    self::assertCount(2, $object->getTranslates(), 'All the translations are loaded.');
    self::assertCount(1, $kit->queries->selects(), 'One query, the translations included.');
  }

  /**
   * An object already held by Doctrine is not loaded again: only its current language changes.
   */
  public function testATranslatedObjectAlreadyLoaded(): void
  {
    $kit = new SeoKit(['languages' => ['fr', 'en']]);
    $product = new Product();
    $product->addTranslateByLanguage(new ProductTranslate('Chaussures', 'fr'))->addTranslateByLanguage(new ProductTranslate('Shoes', 'en'));
    $kit->doctrine->persist($product);
    $kit->save();
    $url = $kit->url($product, $kit->context('en'));
    self::assertInstanceOf(UrlParameter::class, $url);
    $loaded = $kit->doctrine->find(Product::class, $product->getId());
    self::assertInstanceOf(Product::class, $loaded);
    $loaded->setCurrentLanguage('fr');
    $kit->queries->clear();

    $object = $this->resolver($kit)->resolveObject($url);

    self::assertSame($loaded, $object);
    self::assertSame('en', $loaded->getLanguageCurrent());
    self::assertSame([], $kit->queries->selects());
  }

  public function testTheObjectOfAUrlNoLongerExists(): void
  {
    $kit = new SeoKit();
    $url = new UrlParameter();
    $url->setObjectClass(Page::class)->setObjectId('missing')->setLanguage(SeoKit::DEFAULT_LANGUAGE);

    self::assertNull($this->resolver($kit)->resolveObject($url));
  }

  /**
   * Only the classes with a URL (#[UrlParameterObject]) are loaded.
   */
  public function testTheObjectOfAnUnknownClass(): void
  {
    $kit = new SeoKit();
    $document = new Document();
    $kit->doctrine->persist($document);
    $kit->save();
    $resolver = $this->resolver($kit);

    $url = new UrlParameter();
    $url->setObjectClass(Document::class)->setObjectId($document->getId())->setLanguage(SeoKit::DEFAULT_LANGUAGE);
    self::assertNull($resolver->resolveObject($url), 'An entity without URL.');
    $url->setObjectClass(\stdClass::class);
    self::assertNull($resolver->resolveObject($url), 'Not an entity.');
    self::assertNull($resolver->resolveObject(new UrlParameter()), 'A URL without object.');
  }

  /**
   * @return UrlResolver<object>
   */
  private function resolver(SeoKit $kit): UrlResolver
  {
    return new UrlResolver($kit->urlParameters, $kit->redirections, $kit->contextProvider, $kit->registry, $kit->doctrine);
  }
}

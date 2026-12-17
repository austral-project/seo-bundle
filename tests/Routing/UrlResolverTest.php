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
use Austral\SeoBundle\Tests\Fixtures\Entity\Redirection;
use Austral\SeoBundle\Tests\Fixtures\Entity\UrlParameter;
use Austral\SeoBundle\Tests\Fixtures\SeoKit;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * A path of a context gives its URL, or else the active redirection of the path, or else nothing.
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
    yield 'encoded' => ['products%2Fshoes'];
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
   * @return UrlResolver<object>
   */
  private function resolver(SeoKit $kit): UrlResolver
  {
    return new UrlResolver($kit->urlParameters, $kit->redirections, $kit->contextProvider);
  }
}

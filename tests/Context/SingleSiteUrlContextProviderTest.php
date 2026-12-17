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

namespace Austral\SeoBundle\Tests\Context;

use Austral\HttpBundle\Configuration\HttpConfiguration;
use Austral\HttpBundle\Services\HttpRequest;
use Austral\SeoBundle\Configuration\SeoConfiguration;
use Austral\SeoBundle\Context\SingleSiteUrlContextProvider;
use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Context\UrlContextSettings;
use Austral\SeoBundle\Tests\Fixtures\Entity\Page;
use Austral\SeoBundle\Tests\Fixtures\SeoKit;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * The URL contexts of a site on a single domain: one by language of austral_seo.languages, the host of the request,
 * the SEO settings of austral_seo.defaults.
 */
#[CoversClass(SingleSiteUrlContextProvider::class)]
#[CoversClass(UrlContext::class)]
#[CoversClass(UrlContextSettings::class)]
final class SingleSiteUrlContextProviderTest extends TestCase
{
  public function testAContextByLanguage(): void
  {
    $provider = new SeoKit(['languages' => ['fr', 'en']])->contextProvider;

    self::assertEquals([new UrlContext(null, 'fr'), new UrlContext(null, 'en')], $provider->getContexts());
    self::assertEquals($provider->getContexts(), $provider->getObjectContexts(new Page('About')));
  }

  /**
   * The extension gives the locale of the application when austral_seo.languages is empty.
   */
  public function testTheLanguageOfTheApplicationByDefault(): void
  {
    $provider = new SeoKit()->contextProvider;

    self::assertEquals([new UrlContext(null, SeoKit::DEFAULT_LANGUAGE)], $provider->getContexts());
  }

  /**
   * Without valid language: the language of the request (http-bundle).
   */
  public function testTheLanguageOfTheRequestWithoutValidLanguage(): void
  {
    $httpRequest = new HttpRequest(new HttpConfiguration(['default_language' => 'de']));
    $provider = new SingleSiteUrlContextProvider(new RequestStack(), $httpRequest, new SeoConfiguration(['languages' => []]));

    self::assertEquals([new UrlContext(null, 'de')], $provider->getContexts());
  }

  public function testTheCurrentContextIsTheLanguageOfTheRequest(): void
  {
    $kit = new SeoKit(['languages' => ['fr', 'en']]);
    $provider = $kit->contextProvider;

    self::assertEquals(new UrlContext(null, 'fr'), $provider->getCurrentContext(), 'Without request: the first one.');

    $kit->requestStack->push(Request::create('/'));
    $kit->httpRequest->setLanguage('en');
    self::assertEquals(new UrlContext(null, 'en'), $provider->getCurrentContext());

    $kit->httpRequest->setLanguage('it');
    self::assertEquals(new UrlContext(null, 'fr'), $provider->getCurrentContext(), 'An unknown language: the first one.');
  }

  public function testTheHostAndTheSchemeOfTheRequest(): void
  {
    $kit = new SeoKit();
    $provider = $kit->contextProvider;
    $context = $kit->context();

    self::assertNull($provider->getHost($context));
    self::assertSame(SingleSiteUrlContextProvider::DEFAULT_SCHEME, $provider->getScheme($context));

    $kit->requestStack->push(Request::create('http://www.site.test/page'));
    self::assertSame('www.site.test', $provider->getHost($context));
    self::assertSame('http', $provider->getScheme($context));
  }

  public function testEveryParentIsAllowed(): void
  {
    self::assertTrue(new SeoKit()->contextProvider->isAllowedParent(new Page('Child'), new Page('Parent')));
  }

  public function testTheSettingsOfTheConfiguration(): void
  {
    $kit = new SeoKit(['defaults' => ['index' => false, 'follow' => false, 'title_suffix' => '| Site', 'title_suffix_homepage' => '- Home']]);

    self::assertEquals(new UrlContextSettings(false, false, '| Site', '- Home'), $kit->contextProvider->getSettings($kit->context()));
    self::assertEquals(new UrlContextSettings(true, true, null, null), new SeoKit(['defaults' => ['title_suffix' => '']])->contextProvider->getSettings($kit->context()));
  }

  public function testTheLabelIsTheLanguage(): void
  {
    $kit = new SeoKit();

    self::assertSame('FR', $kit->contextProvider->getLabel($kit->context('fr')));
  }

  public function testTheKeyOfAContext(): void
  {
    self::assertSame('default_fr', new UrlContext(null, 'fr')->getKey());
    self::assertSame('domain-a1_en', new UrlContext('a1', 'en')->getKey());
    // A domain whose identifier is "default" is not the single domain
    self::assertSame('domain-default_en', new UrlContext('default', 'en')->getKey());
    self::assertNotSame(new UrlContext(null, 'en')->getKey(), new UrlContext('default', 'en')->getKey());
    self::assertTrue(new UrlContext('a1', 'en')->equals(new UrlContext('a1', 'en')));
    self::assertFalse(new UrlContext('a1', 'en')->equals(new UrlContext('a1', 'fr')));
    self::assertFalse(new UrlContext(null, 'en')->equals(new UrlContext('default', 'en')));
  }
}

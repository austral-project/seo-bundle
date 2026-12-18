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

namespace Austral\SeoBundle\Tests\Seo;

use Austral\Contracts\Enum\PublicationStatus;
use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Context\UrlContextSettings;
use Austral\SeoBundle\Enum\UrlAccess;
use Austral\SeoBundle\Routing\UrlGenerator;
use Austral\SeoBundle\Routing\UrlResolver;
use Austral\SeoBundle\Seo\SeoMetadata;
use Austral\SeoBundle\Tests\Fixtures\Entity\Page;
use Austral\SeoBundle\Tests\Fixtures\Entity\UrlParameter;
use Austral\SeoBundle\Tests\Fixtures\MultiDomainUrlContextProvider;
use Austral\SeoBundle\Tests\Fixtures\SeoKit;
use Austral\SeoBundle\Tests\Fixtures\TestRouter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\RequestContext;

/**
 * The SEO of the page: title with the suffix of its context, description, absolute canonical, robots (context, URL,
 * protection), Open Graph and Twitter, hreflang with x-default.
 */
#[CoversClass(SeoMetadata::class)]
final class SeoMetadataTest extends TestCase
{
  public function testNothingWithoutUrl(): void
  {
    $metadata = $this->metadata(new SeoKit());

    self::assertNull($metadata->getUrlParameter());
    self::assertNull($metadata->getTitle());
    self::assertNull($metadata->getDescription());
    self::assertNull($metadata->getCanonical());
    self::assertNull($metadata->getImage());
    self::assertSame('index, follow', $metadata->getRobots());
    self::assertSame([], $metadata->getAlternates());
    self::assertSame(['og:type' => 'website'], $metadata->getOpenGraph());
    self::assertSame(['twitter:card' => 'summary'], $metadata->getTwitter());
  }

  /**
   * The URL of the page displayed (attribute of the request, set by website-bundle).
   */
  public function testTheUrlOfTheRequest(): void
  {
    $kit = new SeoKit();
    $url = $this->saved($kit, 'About');
    $metadata = $this->metadata($kit);

    $kit->requestStack->getMainRequest()?->attributes->set(UrlResolver::REQUEST_ATTRIBUTE, $url);

    self::assertSame($url, $metadata->getUrlParameter());
  }

  public function testTheTitleWithTheSuffixOfTheContext(): void
  {
    $kit = new SeoKit(['defaults' => ['title_suffix' => '| My site', 'title_suffix_homepage' => '- Welcome']]);
    $page = $this->saved($kit, 'About');
    $home = $this->saved($kit, 'Home', '');
    $metadata = $this->metadata($kit);

    $metadata->setUrlParameter($page);
    self::assertSame('About | My site', $metadata->getTitle(), 'The name without SEO title.');

    $page->setSeoTitle('Who we are');
    self::assertSame('Who we are | My site', $metadata->getTitle());

    $metadata->setUrlParameter($home);
    self::assertSame('Home - Welcome', $metadata->getTitle());
  }

  public function testTheTitleWithoutSuffix(): void
  {
    $kit = new SeoKit();
    $metadata = $this->metadata($kit);
    $metadata->setUrlParameter($this->saved($kit, 'About')->setSeoTitle('  '));

    self::assertSame('About', $metadata->getTitle(), 'A blank SEO title is no title.');
  }

  /**
   * A title given by the page is the whole title: the suffix is not added.
   */
  public function testTheTitleGivenByThePage(): void
  {
    $kit = new SeoKit(['defaults' => ['title_suffix' => '| My site']]);
    $metadata = $this->metadata($kit);
    $metadata->setUrlParameter($this->saved($kit, 'About'));

    $metadata->setTitle('Search results');
    self::assertSame('Search results', $metadata->getTitle());
    $metadata->setTitle(null);
    self::assertNull($metadata->getTitle());
  }

  public function testTheDescription(): void
  {
    $kit = new SeoKit();
    $metadata = $this->metadata($kit);
    $metadata->setUrlParameter($this->saved($kit, 'About')->setSeoDescription('Who we are'));

    self::assertSame('Who we are', $metadata->getDescription());
    $metadata->setDescription('Given by the page');
    self::assertSame('Given by the page', $metadata->getDescription());
  }

  public function testTheCanonicalIsTheAbsoluteUrlOfThePage(): void
  {
    $kit = new SeoKit();
    $page = $this->saved($kit, 'About');
    $metadata = $this->metadata($kit);
    $metadata->setUrlParameter($page);

    self::assertSame('https://www.site.test/about', $metadata->getCanonical());

    $page->setSeoCanonical('/other-page');
    self::assertSame('https://www.site.test/other-page', $metadata->getCanonical(), 'A path of the site.');

    $page->setSeoCanonical('https://elsewhere.test/page');
    self::assertSame('https://elsewhere.test/page', $metadata->getCanonical(), 'An absolute URL is kept.');

    $metadata->setCanonical('https://given.test/');
    self::assertSame('https://given.test/', $metadata->getCanonical());
  }

  public function testTheRobotsOfTheUrl(): void
  {
    $kit = new SeoKit();
    $page = $this->saved($kit, 'About');
    $metadata = $this->metadata($kit);
    $metadata->setUrlParameter($page);

    self::assertTrue($metadata->isIndex());
    self::assertTrue($metadata->isFollow());
    self::assertSame('index, follow', $metadata->getRobots());

    $page->setIsIndex(false);
    self::assertSame('noindex, follow', $metadata->getRobots());

    $page->setIsIndex(true)->setIsFollow(false);
    self::assertSame('index, nofollow', $metadata->getRobots());
  }

  /**
   * The settings of the context win over the URL.
   */
  public function testTheRobotsOfTheContext(): void
  {
    $kit = new SeoKit(['defaults' => ['index' => false, 'follow' => false]]);
    $metadata = $this->metadata($kit);

    self::assertSame('noindex, nofollow', $metadata->getRobots(), 'Without URL.');
    $metadata->setUrlParameter($this->saved($kit, 'About'));
    self::assertSame('noindex, nofollow', $metadata->getRobots());
  }

  /**
   * A protected URL is never indexed, by itself or by a protected parent.
   */
  public function testAProtectedUrlIsNotIndexed(): void
  {
    $kit = new SeoKit();
    $private = $kit->page('Private');
    $child = $kit->page('Child', $private);
    $kit->save();
    $metadata = $this->metadata($kit);

    $metadata->setUrlParameter($kit->protect($private));
    self::assertSame('noindex, follow', $metadata->getRobots());

    $metadata->setUrlParameter($kit->url($child));
    self::assertSame('noindex, follow', $metadata->getRobots(), 'Protected by its parent.');

    $notSaved = new UrlParameter();
    $notSaved->setAccess(UrlAccess::Protected);
    $metadata->setUrlParameter($notSaved);
    self::assertSame('noindex, follow', $metadata->getRobots(), 'Protected, not in the index.');
  }

  public function testTheOpenGraphAndTheTwitterCard(): void
  {
    $kit = new SeoKit();
    $page = $this->saved($kit, 'About')->setSeoTitle('Who we are')->setSeoDescription('Our team');
    $metadata = $this->metadata($kit);
    $metadata->setUrlParameter($page);

    self::assertSame([
      'og:type' => 'website',
      'og:title' => 'Who we are',
      'og:description' => 'Our team',
      'og:url' => 'https://www.site.test/about',
    ], $metadata->getOpenGraph(), 'No og:locale for "en": no territory is guessed.');
    self::assertSame([
      'twitter:card' => 'summary',
      'twitter:title' => 'Who we are',
      'twitter:description' => 'Our team',
    ], $metadata->getTwitter());

    $page->setSocialTitle('Shared title')->setSocialDescription('Shared description');
    $metadata->setImage('https://www.site.test/image.png');
    self::assertSame('Shared title', $metadata->getOpenGraph()['og:title']);
    self::assertSame('Shared description', $metadata->getOpenGraph()['og:description']);
    self::assertSame('https://www.site.test/image.png', $metadata->getOpenGraph()['og:image']);
    self::assertSame('summary_large_image', $metadata->getTwitter()['twitter:card']);
    self::assertSame('https://www.site.test/image.png', $metadata->getTwitter()['twitter:image']);
  }

  /**
   * og:locale only for a language of the form "language_TERRITORY".
   */
  public function testTheLocaleOfOpenGraph(): void
  {
    $kit = new SeoKit(['languages' => ['fr_FR', 'en']]);
    $page = $kit->page('About');
    $kit->save();
    $metadata = $this->metadata($kit);

    $metadata->setUrlParameter($kit->url($page, $kit->context('fr_FR')));
    self::assertSame('fr_FR', $metadata->getOpenGraph()['og:locale'] ?? null);

    $metadata->setUrlParameter($kit->url($page, $kit->context('en')));
    self::assertArrayNotHasKey('og:locale', $metadata->getOpenGraph());
  }

  /**
   * Without the link generator of entity-file-bundle, or without social image: no image.
   */
  public function testNoImageWithoutSocialImage(): void
  {
    $kit = new SeoKit();
    $metadata = $this->metadata($kit);
    $metadata->setUrlParameter($this->saved($kit, 'About')->setSocialImage('image.png'));

    self::assertNull($metadata->getImage());
  }

  /**
   * An alternative by language with a published and public URL of the same object, then x-default (the first
   * context).
   */
  public function testTheAlternatesWithXDefault(): void
  {
    $kit = new SeoKit(['languages' => ['fr', 'en', 'de']]);
    $page = $kit->page('About');
    $kit->save();
    $german = $kit->url($page, $kit->context('de'));
    self::assertInstanceOf(UrlParameter::class, $german);
    $german->setStatus(PublicationStatus::Unpublished);
    $kit->save();
    $metadata = $this->metadata($kit);

    $metadata->setUrlParameter($kit->url($page, $kit->context('en')));

    self::assertSame([
      ['hreflang' => 'fr', 'url' => 'https://www.site.test/about'],
      ['hreflang' => 'en', 'url' => 'https://www.site.test/about'],
      ['hreflang' => 'x-default', 'url' => 'https://www.site.test/about'],
    ], $metadata->getAlternates());
  }

  public function testTheAlternatesOfTheDomainOnTheirHost(): void
  {
    $contexts = [new UrlContext('a', 'fr'), new UrlContext('a', 'en'), new UrlContext('b', 'fr')];
    $provider = new MultiDomainUrlContextProvider($contexts, ['a' => 'www.site.test', 'b' => 'other.test']);
    $kit = new SeoKit([], $provider);
    $page = $kit->page('About');
    $kit->save();
    $english = $kit->url($page, $contexts[1]);
    self::assertInstanceOf(UrlParameter::class, $english);
    $english->setPathLast('about-us');
    $kit->save();
    $metadata = $this->metadata($kit);

    $metadata->setUrlParameter($kit->url($page, $contexts[1]));

    self::assertSame([
      ['hreflang' => 'fr', 'url' => 'https://www.site.test/about'],
      ['hreflang' => 'en', 'url' => 'https://www.site.test/about-us'],
      ['hreflang' => 'x-default', 'url' => 'https://www.site.test/about'],
    ], $metadata->getAlternates());
  }

  public function testNoAlternateWithoutOtherLanguage(): void
  {
    $kit = new SeoKit(['languages' => ['fr', 'en']]);
    $page = $kit->page('About');
    $kit->save();
    $kit->protect($page, [], $kit->context('fr'));
    $metadata = $this->metadata($kit);

    $metadata->setUrlParameter($kit->url($page, $kit->context('en')));

    self::assertSame([], $metadata->getAlternates(), 'The French URL is protected.');
  }

  public function testTheSettingsOfAnotherContext(): void
  {
    $contexts = [new UrlContext('a', 'fr'), new UrlContext('b', 'fr')];
    $provider = new MultiDomainUrlContextProvider($contexts, ['a' => 'www.site.test', 'b' => 'other.test']);
    $provider->settings['domain-b_fr'] = new UrlContextSettings(false, true, '| B');
    $kit = new SeoKit([], $provider);
    $page = $kit->page('About');
    $kit->save();
    $metadata = $this->metadata($kit);

    $metadata->setUrlParameter($kit->url($page, $contexts[1]));

    self::assertSame('About | B', $metadata->getTitle());
    self::assertSame('noindex, follow', $metadata->getRobots());
    self::assertSame('https://other.test/about', $metadata->getCanonical());
  }

  /**
   * kernel.reset: the URL and the values given by the page are forgotten.
   */
  public function testResetForgetsThePage(): void
  {
    $kit = new SeoKit();
    $metadata = $this->metadata($kit);
    $metadata->setUrlParameter($this->saved($kit, 'About'));
    $metadata->setTitle('Title')->setDescription('Description')->setCanonical('/canonical')->setImage('/image.png');

    $metadata->reset();

    self::assertNull($metadata->getUrlParameter());
    self::assertNull($metadata->getTitle());
    self::assertNull($metadata->getDescription());
    self::assertNull($metadata->getCanonical());
    self::assertNull($metadata->getImage());
  }

  /**
   * The URL of a page saved (from the database).
   */
  private function saved(SeoKit $kit, string $name, ?string $slug = null): UrlParameter
  {
    $page = $kit->page($name, null, $slug);
    $kit->save();
    $url = $kit->url($page);
    if (null === $url)
    {
      // Another context than the one of the single domain
      $url = $kit->urlParameters->getRepository()?->selectByObject(Page::class, $page->getId())[0] ?? null;
    }
    self::assertInstanceOf(UrlParameter::class, $url);

    return $url;
  }

  /**
   * The SEO of a request on https://www.site.test.
   *
   * @return SeoMetadata<object>
   */
  private function metadata(SeoKit $kit): SeoMetadata
  {
    $request = Request::create('https://www.site.test/page');
    $kit->requestStack->push($request);
    $router = TestRouter::create(new RequestContext()->fromRequest($request));
    $urlGenerator = new UrlGenerator($router, $kit->requestStack, $kit->index, $kit->contextProvider, $kit->registry, $kit->configuration);

    return new SeoMetadata($kit->requestStack, new UrlResolver($kit->urlParameters, $kit->redirections, $kit->contextProvider, $kit->registry, $kit->doctrine), $kit->index, $urlGenerator, $kit->contextProvider);
  }
}

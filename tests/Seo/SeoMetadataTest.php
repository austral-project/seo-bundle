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
use Austral\SeoBundle\JsonLd\JsonLdCollector;
use Austral\SeoBundle\JsonLd\Variable\SiteVariables;
use Austral\SeoBundle\Routing\UrlGenerator;
use Austral\SeoBundle\Routing\UrlResolver;
use Austral\SeoBundle\Seo\SeoMetadata;
use Austral\SeoBundle\Seo\SocialProfiles;
use Austral\SeoBundle\Tests\Fixtures\Entity\Page;
use Austral\SeoBundle\Tests\Fixtures\Entity\UrlParameter;
use Austral\SeoBundle\Tests\Fixtures\JsonLdKit;
use Austral\SeoBundle\Tests\Fixtures\MultiDomainUrlContextProvider;
use Austral\SeoBundle\Tests\Fixtures\SeoKit;
use Austral\SeoBundle\Tests\Fixtures\TestRouter;
use Austral\SeoBundle\Tests\Fixtures\TestSiteVariableProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\RequestContext;

/**
 * The SEO of the page: title with the suffix of its context, description, absolute canonical, robots (context, URL,
 * protection), Open Graph and Twitter (twitter:site of the social profiles, from the variables of the site), hreflang
 * with x-default, the JSON-LD of the page.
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

  /**
   * hreflang only knows "fr-FR", og:locale "fr_FR".
   */
  public function testTheAlternatesOfLanguagesWithATerritory(): void
  {
    $kit = new SeoKit(['languages' => ['fr_FR', 'en_GB']]);
    $page = $kit->page('About');
    $kit->save();
    $metadata = $this->metadata($kit);

    $metadata->setUrlParameter($kit->url($page, $kit->context('fr_FR')));

    self::assertSame(['fr-FR', 'en-GB', 'x-default'], array_column($metadata->getAlternates(), 'hreflang'));
    self::assertSame('fr_FR', $metadata->getOpenGraph()['og:locale'] ?? null);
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
   * twitter:site: the X (Twitter) profile of the site of the page, on every page.
   */
  public function testTheTwitterSiteIsTheXProfileOfTheSite(): void
  {
    $kit = new SeoKit();
    $page = $this->saved($kit, 'About')->setSeoTitle('Who we are');
    $siteVariableProvider = new TestSiteVariableProvider(['https://www.facebook.com/austral', 'https://x.com/austral']);
    $metadata = $this->metadata($kit, new SocialProfiles(new SiteVariables([$siteVariableProvider])));

    self::assertSame(['twitter:card' => 'summary', 'twitter:site' => '@austral'], $metadata->getTwitter(), 'Without URL: the current context.');

    $metadata->setUrlParameter($page);
    self::assertSame([
      'twitter:card' => 'summary',
      'twitter:site' => '@austral',
      'twitter:title' => 'Who we are',
    ], $metadata->getTwitter());
    $context = $siteVariableProvider->contexts[\count($siteVariableProvider->contexts) - 1] ?? null;
    self::assertNotNull($context);
    self::assertTrue($context->equals($page->getContext()), 'The context of the URL of the page.');
  }

  /**
   * No X profile, no provider of the variables of the site, or no social profiles: no twitter:site.
   */
  public function testNoTwitterSiteWithoutXProfile(): void
  {
    $kit = new SeoKit();

    $withoutX = $this->metadata($kit, new SocialProfiles(new SiteVariables([new TestSiteVariableProvider(['https://www.facebook.com/austral'])])));
    self::assertSame(['twitter:card' => 'summary'], $withoutX->getTwitter());

    $withoutProvider = $this->metadata($kit, new SocialProfiles(new SiteVariables([])));
    self::assertSame(['twitter:card' => 'summary'], $withoutProvider->getTwitter());

    $withoutProfiles = $this->metadata($kit);
    self::assertSame(['twitter:card' => 'summary'], $withoutProfiles->getTwitter());
  }

  /**
   * The page given to the JSON-LD providers: its context, its URL and its indexed URL, the homepage, the canonical
   * URL, the URL of the homepage and its object (loaded on first use).
   */
  public function testTheJsonLdContextOfThePage(): void
  {
    $kit = new SeoKit();
    $home = $this->saved($kit, 'Home', '');
    $about = $this->saved($kit, 'About');
    $metadata = $this->metadata($kit);

    $metadata->setUrlParameter($home);
    $context = $metadata->getJsonLdContext();
    self::assertTrue($context->urlContext->equals($home->getContext()));
    self::assertSame($home, $context->urlParameter);
    self::assertSame($home->getId(), $context->indexedUrl?->getId());
    self::assertTrue($context->isHomepage);
    self::assertSame('https://www.site.test/', $context->url);
    self::assertSame('https://www.site.test/', $context->homepageUrl);
    $object = $context->getObject();
    self::assertInstanceOf(Page::class, $object);
    self::assertSame('Home', $object->getName());

    $metadata->setUrlParameter($about);
    $context = $metadata->getJsonLdContext();
    self::assertFalse($context->isHomepage);
    self::assertSame('https://www.site.test/about', $context->url);
    self::assertSame('https://www.site.test/', $context->homepageUrl);
    $object = $context->getObject();
    self::assertInstanceOf(Page::class, $object);
    self::assertSame('About', $object->getName());
  }

  public function testTheJsonLdContextWithoutUrl(): void
  {
    $kit = new SeoKit();
    $context = $this->metadata($kit)->getJsonLdContext();

    self::assertTrue($context->urlContext->equals($kit->contextProvider->getCurrentContext()));
    self::assertNull($context->urlParameter);
    self::assertNull($context->indexedUrl);
    self::assertFalse($context->isHomepage);
    self::assertNull($context->url);
    self::assertSame('https://www.site.test/', $context->homepageUrl);
    self::assertNull($context->getObject());
  }

  /**
   * The JSON-LD of the page: the nodes of the collector (here the mappings of the module "Structured data": the
   * Organization and the WebSite of the homepage, the publisher of the WebSite a reference to the Organization);
   * nothing on the other pages, nothing without the collector.
   */
  public function testTheJsonLdOfThePage(): void
  {
    $kit = new JsonLdKit([], [new TestSiteVariableProvider(['https://x.com/austral'], 'Austral')]);
    $home = $this->saved($kit->seo, 'Home', '');
    $about = $this->saved($kit->seo, 'About');
    $kit->mapping('organization', null, [], [], $home);
    $kit->mapping('website', null, [], [], $home);
    $kit->resetRequest();
    $metadata = $kit->metadata;

    $metadata->setUrlParameter($home);
    $json = $metadata->getJsonLd();
    self::assertNotNull($json);
    self::assertSame([
      '@context' => 'https://schema.org',
      '@graph' => [
        ['@type' => 'Organization', '@id' => 'https://www.site.test/#organization', 'name' => 'Austral', 'url' => 'https://www.site.test/', 'sameAs' => ['https://x.com/austral']],
        ['@type' => 'WebSite', '@id' => 'https://www.site.test/#website', 'name' => 'Austral', 'url' => 'https://www.site.test/', 'inLanguage' => 'en', 'publisher' => ['@id' => 'https://www.site.test/#organization']],
      ],
    ], json_decode($json, true, 512, \JSON_THROW_ON_ERROR));

    $metadata->setUrlParameter($about);
    self::assertNull($metadata->getJsonLd());

    $withoutCollector = $this->metadata($kit->seo, new SocialProfiles($kit->siteVariables));
    $withoutCollector->setUrlParameter($home);
    self::assertNull($withoutCollector->getJsonLd());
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
   * The SEO of a request on https://www.site.test, with the social profiles and the JSON-LD given.
   *
   * @return SeoMetadata<object>
   */
  private function metadata(SeoKit $kit, ?SocialProfiles $socialProfiles = null, ?JsonLdCollector $jsonLdCollector = null): SeoMetadata
  {
    $request = Request::create('https://www.site.test/page');
    $kit->requestStack->push($request);
    $router = TestRouter::create(new RequestContext()->fromRequest($request));
    $urlGenerator = new UrlGenerator($router, $kit->requestStack, $kit->index, $kit->contextProvider, $kit->registry, $kit->configuration);

    return new SeoMetadata($kit->requestStack, new UrlResolver($kit->urlParameters, $kit->redirections, $kit->contextProvider, $kit->registry, $kit->doctrine), $kit->index, $urlGenerator, $kit->contextProvider, null, $socialProfiles, $jsonLdCollector);
  }
}

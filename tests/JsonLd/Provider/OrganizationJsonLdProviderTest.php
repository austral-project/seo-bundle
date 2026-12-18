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

namespace Austral\SeoBundle\Tests\JsonLd\Provider;

use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Context\UrlContextSettings;
use Austral\SeoBundle\JsonLd\JsonLdCollector;
use Austral\SeoBundle\JsonLd\JsonLdContext;
use Austral\SeoBundle\JsonLd\Provider\OrganizationJsonLdProvider;
use Austral\SeoBundle\Seo\SocialProfiles;
use Austral\SeoBundle\Tests\Fixtures\MultiDomainUrlContextProvider;
use Austral\SeoBundle\Tests\Fixtures\TestJsonLdProvider;
use Austral\SeoBundle\Tests\Fixtures\TestSocialProfileProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The Organization and the WebSite of the site, on the homepage only: name and social profiles (sameAs) of
 * SocialProfiles, no Organization without name nor profile, replaced by a provider of higher priority.
 */
#[CoversClass(OrganizationJsonLdProvider::class)]
final class OrganizationJsonLdProviderTest extends TestCase
{
  private const string HOMEPAGE = 'https://www.site.test/';

  public function testTheOrganizationAndTheWebSiteOfTheHomepage(): void
  {
    $context = new UrlContext('a', 'fr_FR');
    $provider = $this->provider($context, new TestSocialProfileProvider(['https://www.facebook.com/austral', 'https://x.com/austral'], 'Austral'));

    self::assertSame([
      [
        '@type' => 'Organization',
        '@id' => 'https://www.site.test/#organization',
        'name' => 'Austral',
        'url' => self::HOMEPAGE,
        'sameAs' => ['https://www.facebook.com/austral', 'https://x.com/austral'],
      ],
      [
        '@type' => 'WebSite',
        '@id' => 'https://www.site.test/#website',
        'url' => self::HOMEPAGE,
        'name' => 'Austral',
        'inLanguage' => 'fr-FR',
        'publisher' => ['@id' => 'https://www.site.test/#organization'],
      ],
    ], $this->nodes($provider, $this->homepage($context)));
  }

  /**
   * Only on the homepage, with its URL: the social profiles are not even read on the other pages.
   */
  public function testNothingOnTheOtherPages(): void
  {
    $context = new UrlContext('a', 'fr');
    $socialProfileProvider = new TestSocialProfileProvider(['https://x.com/austral'], 'Austral');
    $provider = $this->provider($context, $socialProfileProvider);

    self::assertSame([], $this->nodes($provider, new JsonLdContext($context, null, null, false, 'https://www.site.test/about', self::HOMEPAGE)));
    self::assertSame([], $this->nodes($provider, new JsonLdContext($context, null, null, true, self::HOMEPAGE, null)), 'Without the URL of the homepage.');
    self::assertSame([], $socialProfileProvider->contexts);
  }

  /**
   * A name without profile: an Organization without sameAs.
   */
  public function testTheOrganizationWithoutProfile(): void
  {
    $context = new UrlContext('a', 'en');
    $nodes = $this->nodes($this->provider($context, new TestSocialProfileProvider([], 'Austral')), $this->homepage($context));

    self::assertSame(['@type' => 'Organization', '@id' => 'https://www.site.test/#organization', 'name' => 'Austral', 'url' => self::HOMEPAGE], $nodes[0] ?? null);
    self::assertSame(['@id' => 'https://www.site.test/#organization'], $nodes[1]['publisher'] ?? null);
  }

  /**
   * Profiles without name: an Organization and a WebSite without name.
   */
  public function testTheOrganizationWithoutName(): void
  {
    $context = new UrlContext('a', 'en');
    $nodes = $this->nodes($this->provider($context, new TestSocialProfileProvider(['https://x.com/austral'])), $this->homepage($context));

    self::assertSame([
      ['@type' => 'Organization', '@id' => 'https://www.site.test/#organization', 'url' => self::HOMEPAGE, 'sameAs' => ['https://x.com/austral']],
      ['@type' => 'WebSite', '@id' => 'https://www.site.test/#website', 'url' => self::HOMEPAGE, 'inLanguage' => 'en', 'publisher' => ['@id' => 'https://www.site.test/#organization']],
    ], $nodes);
  }

  /**
   * Neither name nor profile (no provider, no title suffix): the WebSite only, without publisher.
   */
  public function testTheWebSiteOnlyWithoutNameNorProfile(): void
  {
    $context = new UrlContext('a', 'en');

    self::assertSame([
      ['@type' => 'WebSite', '@id' => 'https://www.site.test/#website', 'url' => self::HOMEPAGE, 'inLanguage' => 'en'],
    ], $this->nodes($this->provider($context), $this->homepage($context)));
  }

  /**
   * Without provider of social profiles, the name is the title suffix of the context.
   */
  public function testTheNameOfTheTitleSuffix(): void
  {
    $context = new UrlContext('a', 'en');
    $nodes = $this->nodes($this->provider($context, null, new UrlContextSettings(true, true, '| My site')), $this->homepage($context));

    self::assertSame('My site', $nodes[0]['name'] ?? null);
    self::assertSame('Organization', $nodes[0]['@type'] ?? null);
    self::assertSame('My site', $nodes[1]['name'] ?? null);
  }

  /**
   * A provider of the application (higher priority) giving a node with the same "@id" replaces the Organization.
   */
  public function testTheOrganizationIsReplacedByAProviderOfHigherPriority(): void
  {
    $context = new UrlContext('a', 'en');
    $application = new TestJsonLdProvider([['@type' => 'Corporation', '@id' => 'https://www.site.test/#organization', 'name' => 'Austral SAS']]);
    $collector = new JsonLdCollector([$application, $this->provider($context, new TestSocialProfileProvider([], 'Austral'))]);

    $graph = $collector->graph($this->homepage($context))['@graph'] ?? [];

    self::assertSame(['Corporation', 'WebSite'], array_column($graph, '@type'));
    self::assertSame('Austral SAS', $graph[0]['name'] ?? null);
  }

  /**
   * The provider with the social profiles of a context.
   */
  private function provider(UrlContext $context, ?TestSocialProfileProvider $socialProfileProvider = null, ?UrlContextSettings $settings = null): OrganizationJsonLdProvider
  {
    $contextProvider = new MultiDomainUrlContextProvider([$context], ['a' => 'www.site.test']);
    if (null !== $settings)
    {
      $contextProvider->settings[$context->getKey()] = $settings;
    }

    return new OrganizationJsonLdProvider(new SocialProfiles($contextProvider, $socialProfileProvider?->closure()));
  }

  /**
   * The homepage of a context.
   */
  private function homepage(UrlContext $context): JsonLdContext
  {
    return new JsonLdContext($context, null, null, true, self::HOMEPAGE, self::HOMEPAGE);
  }

  /**
   * @return list<array<string, mixed>>
   */
  private function nodes(OrganizationJsonLdProvider $provider, JsonLdContext $context): array
  {
    return iterator_to_array($provider->nodes($context), false);
  }
}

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

namespace Austral\SeoBundle\Tests\JsonLd;

use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Enum\UrlAccess;
use Austral\SeoBundle\JsonLd\JsonLdCollector;
use Austral\SeoBundle\JsonLd\JsonLdContext;
use Austral\SeoBundle\Tests\Fixtures\ElasticSearch\RecordingLogger;
use Austral\SeoBundle\Tests\Fixtures\Entity\Page;
use Austral\SeoBundle\Tests\Fixtures\Entity\UrlParameter;
use Austral\SeoBundle\Tests\Fixtures\JsonLd\Entity\Recipe;
use Austral\SeoBundle\Tests\Fixtures\JsonLdKit;
use Austral\SeoBundle\Tests\Fixtures\TestJsonLdProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The JSON-LD of a page: the nodes of the providers in one graph (nodes without "@type" ignored, the first node of an
 * "@id" kept, a provider that fails ignored), built once by page until kernel.reset, encoded to be written as it is in
 * a <script> (nothing when it cannot be encoded); no JSON-LD at all on a protected page, no provider called.
 */
#[CoversClass(JsonLdCollector::class)]
final class JsonLdCollectorTest extends TestCase
{
  /**
   * No provider, a provider without node, or nodes without "@type": no graph, nothing to render.
   */
  public function testNothingWithoutNode(): void
  {
    self::assertNull(new JsonLdCollector([])->graph($this->context()));
    self::assertNull(new JsonLdCollector([])->render($this->context()));
    self::assertNull(new JsonLdCollector([new TestJsonLdProvider()])->render($this->context()));
    self::assertNull(new JsonLdCollector([new TestJsonLdProvider([['name' => 'No type'], ['@id' => 'https://www.site.test/#x']])])->render($this->context()));
  }

  /**
   * The nodes of the providers in their order (the priority of the tag), in a single graph of schema.org; the
   * "@context" of a node is removed, a node without "@type" ignored.
   */
  public function testTheNodesOfTheProvidersInOneGraph(): void
  {
    $collector = new JsonLdCollector([
      new TestJsonLdProvider([
        ['@type' => 'Article', 'headline' => 'First'],
        ['name' => 'Ignored: no type'],
      ]),
      new TestJsonLdProvider([
        ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => []],
      ]),
    ]);

    self::assertSame([
      '@context' => 'https://schema.org',
      '@graph' => [
        ['@type' => 'Article', 'headline' => 'First'],
        ['@type' => 'BreadcrumbList', 'itemListElement' => []],
      ],
    ], $collector->graph($this->context()));
  }

  /**
   * Two nodes with the same "@id": the first one (the provider with the highest priority) is kept; the nodes without
   * "@id" are all kept.
   */
  public function testTheFirstNodeOfAnIdIsKept(): void
  {
    $collector = new JsonLdCollector([
      new TestJsonLdProvider([['@type' => 'Organization', '@id' => 'https://www.site.test/#organization', 'name' => 'Application']]),
      new TestJsonLdProvider([
        ['@type' => 'Organization', '@id' => 'https://www.site.test/#organization', 'name' => 'Seo bundle'],
        ['@type' => 'WebSite', '@id' => 'https://www.site.test/#website'],
        ['@type' => 'Thing'],
        ['@type' => 'Thing'],
      ]),
    ]);

    self::assertSame([
      ['@type' => 'Organization', '@id' => 'https://www.site.test/#organization', 'name' => 'Application'],
      ['@type' => 'WebSite', '@id' => 'https://www.site.test/#website'],
      ['@type' => 'Thing'],
      ['@type' => 'Thing'],
    ], $collector->graph($this->context())['@graph'] ?? null);
  }

  /**
   * Built once by page (context and URL); kernel.reset forgets the graphs.
   */
  public function testTheGraphIsBuiltOnceByPageUntilReset(): void
  {
    $provider = new TestJsonLdProvider([['@type' => 'Thing']]);
    $collector = new JsonLdCollector([$provider]);

    $collector->graph($this->context());
    $collector->render($this->context());
    self::assertSame(1, $provider->calls);

    $collector->graph($this->context('https://www.site.test/other'));
    self::assertSame(2, $provider->calls, 'Another page.');
    $collector->graph($this->context('https://www.site.test/', new UrlContext(null, 'fr')));
    self::assertSame(3, $provider->calls, 'Another context.');

    $collector->reset();
    $collector->graph($this->context());
    self::assertSame(4, $provider->calls);
  }

  /**
   * An empty graph is kept too: the providers are not asked again for the same page.
   */
  public function testAnEmptyGraphIsBuiltOnce(): void
  {
    $provider = new TestJsonLdProvider();
    $collector = new JsonLdCollector([$provider]);

    self::assertNull($collector->render($this->context()));
    self::assertNull($collector->render($this->context()));
    self::assertSame(1, $provider->calls);
  }

  /**
   * A value of a node cannot close the script nor open a tag: <, >, &, ' and " are escaped (\u003C...); the slashes
   * and the accents are kept as they are; the JSON decoded is the graph.
   */
  public function testTheRenderingIsSafeInAScript(): void
  {
    $node = [
      '@type' => 'Organization',
      'name' => 'Café </script><script>alert(1)</script> & "quotes" \'apostrophe\' <!--',
      'url' => 'https://www.site.test/a/b',
    ];
    $collector = new JsonLdCollector([new TestJsonLdProvider([$node])]);

    $json = $collector->render($this->context());

    self::assertNotNull($json);
    self::assertStringNotContainsString('<', $json);
    self::assertStringNotContainsString('>', $json);
    self::assertStringNotContainsString('&', $json);
    self::assertStringNotContainsString("'", $json);
    self::assertStringContainsString('\u003C/script\u003E', $json);
    self::assertStringContainsString('"url":"https://www.site.test/a/b"', $json);
    self::assertStringContainsString('Café', $json);
    self::assertSame(['@context' => 'https://schema.org', '@graph' => [$node]], json_decode($json, true, 512, \JSON_THROW_ON_ERROR));
  }

  /**
   * A graph that cannot be encoded (NAN) gives no script, never an error on the page: the error is logged.
   */
  public function testAGraphThatCannotBeEncodedIsLogged(): void
  {
    $logger = new RecordingLogger();
    $collector = new JsonLdCollector([new TestJsonLdProvider([['@type' => 'Thing', 'value' => \NAN]])], $logger);

    self::assertNull($collector->render($this->context()));
    self::assertCount(1, $logger->messages);
    self::assertStringStartsWith('error: ', $logger->messages[0]);

    self::assertNull(new JsonLdCollector([new TestJsonLdProvider([['@type' => 'Thing', 'value' => \INF]])])->render($this->context()), 'Without logger.');
  }

  /**
   * A string that is not valid UTF-8 is written with the replacement character, not lost with the whole graph.
   */
  public function testAnInvalidUtf8StringIsReplaced(): void
  {
    $collector = new JsonLdCollector([new TestJsonLdProvider([['@type' => 'Thing', 'name' => "Caf\xE9"]])]);

    $json = $collector->render($this->context());

    self::assertNotNull($json);
    $graph = json_decode($json, true, 512, \JSON_THROW_ON_ERROR);
    self::assertIsArray($graph);
    self::assertSame("Caf\u{FFFD}", $graph['@graph'][0]['name'] ?? null);
  }

  /**
   * A provider that fails is ignored (all its nodes, even the ones given before the error) and logged; the nodes of
   * the other providers are kept.
   */
  public function testAProviderThatFailsIsIgnored(): void
  {
    $logger = new RecordingLogger();
    $collector = new JsonLdCollector([
      new TestJsonLdProvider([['@type' => 'Thing', 'name' => 'Before the error']], new \RuntimeException('Broken')),
      new TestJsonLdProvider([['@type' => 'WebSite', '@id' => 'https://www.site.test/#website']]),
    ], $logger);

    self::assertSame([['@type' => 'WebSite', '@id' => 'https://www.site.test/#website']], $collector->graph($this->context())['@graph'] ?? null);
    self::assertCount(1, $logger->messages);
    self::assertStringStartsWith('error: ', $logger->messages[0]);

    $alone = new JsonLdCollector([new TestJsonLdProvider([], new \LogicException('Broken'))]);
    self::assertNull($alone->render($this->context()), 'Without logger, nothing else: no script.');
  }

  /**
   * A protected page has no JSON-LD at all (as robots in SeoMetadata): no graph, no provider called, the provider of
   * the application included, and no mapping read; protected by its access, by a protected parent (the index), or a
   * URL not saved yet with a protected access. The same URL public has its graph again.
   */
  public function testAProtectedPageHasNoJsonLd(): void
  {
    $kit = new JsonLdKit();
    $private = $kit->seo->page('Private');
    $child = $kit->seo->page('Child', $private);
    $public = $kit->seo->page('Public');
    $recipe = new Recipe('Pancakes');
    $kit->seo->doctrine->persist($recipe);
    $kit->seo->save();
    $kit->mapping('web_page', Page::class);
    $kit->mapping('article', Recipe::class);
    $kit->resetRequest();
    $application = new TestJsonLdProvider([['@type' => 'Thing', 'name' => 'Application']]);
    $collector = new JsonLdCollector([$application, $kit->provider]);
    $graph = static function (?UrlParameter $url) use ($kit, $collector): ?array {
      $collector->reset();

      return $collector->graph($kit->page($url));
    };
    $types = static fn (?array $graph): array => array_column($graph['@graph'] ?? [], '@type');
    $count = static fn (): int => \count(array_filter($kit->seo->queries->selects(), static fn (string $sql): bool => str_contains($sql, 'austral_seo_json_ld_mapping')));

    self::assertSame(['Thing', 'WebPage'], $types($graph($kit->seo->url($public))), 'A public page: the application, then its WebPage.');
    self::assertSame(['Thing', 'Recipe', 'Article'], $types($graph($kit->seo->url($recipe))), 'A public recipe.');
    self::assertSame(2, $application->calls);

    $protected = $kit->seo->protect($private);
    $kit->resetRequest();
    $kit->seo->queries->clear();
    self::assertNull($graph($protected), 'Protected by its access.');
    self::assertNull($collector->render($kit->page($protected)), 'Nothing rendered.');
    self::assertNull($graph($kit->seo->url($child)), 'Protected by its parent (the index).');
    $notSaved = new UrlParameter();
    $notSaved->setObjectClass(Recipe::class);
    $notSaved->setAccess(UrlAccess::Protected);
    self::assertNull($graph($notSaved), 'Protected, not in the index.');
    self::assertSame(2, $application->calls, 'No provider called on a protected page, the application one included.');
    self::assertSame(0, $count(), 'No mapping read.');

    $notSaved->setAccess(UrlAccess::Public);
    self::assertSame(['Thing', 'Recipe', 'Article'], $types($graph($notSaved)), 'The same URL, public: the application and the defaults of its class.');
    self::assertSame(3, $application->calls);
    self::assertNull($kit->graph($kit->seo->url($child)), 'No JSON-LD at all in the page (SeoMetadata).');
  }

  /**
   * The context of a page without UrlParameter: its key is its URL.
   */
  private function context(string $url = 'https://www.site.test/', ?UrlContext $urlContext = null): JsonLdContext
  {
    return new JsonLdContext($urlContext ?? new UrlContext(null, 'en'), null, null, false, $url);
  }
}

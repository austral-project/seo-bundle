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

namespace Austral\SeoBundle\Tests\Twig;

use Austral\HttpBundle\Services\CspNonce;
use Austral\HttpBundle\Twig\CspExtension;
use Austral\SeoBundle\JsonLd\JsonLdCollector;
use Austral\SeoBundle\Routing\UrlGenerator;
use Austral\SeoBundle\Routing\UrlResolver;
use Austral\SeoBundle\Seo\SeoMetadata;
use Austral\SeoBundle\Seo\SocialProfiles;
use Austral\SeoBundle\Tests\Fixtures\Entity\Page;
use Austral\SeoBundle\Tests\Fixtures\JsonLdKit;
use Austral\SeoBundle\Tests\Fixtures\SeoKit;
use Austral\SeoBundle\Tests\Fixtures\TestJsonLdProvider;
use Austral\SeoBundle\Tests\Fixtures\TestRouter;
use Austral\SeoBundle\Tests\Fixtures\TestSiteVariableProvider;
use Austral\SeoBundle\Twig\Components\SeoHead\SeoHead;
use Austral\SeoBundle\Twig\SeoExtension;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\RequestContext;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;

/**
 * The functions austral_path / austral_url and the template of the component Austral:SeoHead (strict variables, every
 * value escaped, the JSON-LD in a script with the CSP nonce).
 */
#[CoversClass(SeoExtension::class)]
#[CoversClass(SeoHead::class)]
final class SeoTwigTest extends TestCase
{
  public function testTheFunctionsOfTheUrls(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('About');
    $kit->save();
    $twig = $this->twig($kit, [
      'path' => '{{ austral_path(page) }}|{{ austral_path(page, {tab: 2}) }}|{{ austral_path(missing) }}|{{ austral_path(null) }}',
      'url' => '{{ austral_url(page) }}',
    ]);

    self::assertSame('/about|/about?tab=2||', $twig->render('path', ['page' => $page, 'missing' => new Page('Not saved')]));
    self::assertSame('https://www.site.test/about', $twig->render('url', ['page' => $page]));
  }

  /**
   * As path() and url() of Symfony: not escaped again with constant parameters, escaped with variable ones.
   */
  public function testTheEscapingOfTheUrls(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('About');
    $kit->save();
    $twig = $this->twig($kit, [
      'constant' => '{{ austral_path(page, {tab: 2}) }}',
      'variable' => '{{ austral_path(page, {q: query}) }}',
      'several' => '{{ austral_path(page, {a: 1, b: 2}) }}',
    ]);

    self::assertSame('/about?tab=2', $twig->render('constant', ['page' => $page]));
    self::assertSame('/about?q=%22%3E', $twig->render('variable', ['page' => $page, 'query' => '">']));
    self::assertSame('/about?a=1&amp;b=2', $twig->render('several', ['page' => $page]));
  }

  public function testTheTemplateOfTheComponent(): void
  {
    $kit = new SeoKit(['defaults' => ['title_suffix' => '| Site']]);
    $page = $kit->page('About');
    $kit->save();
    $url = $kit->url($page);
    self::assertNotNull($url);
    $url->setSeoTitle('Who "we" are <script>')->setSeoDescription('Our team & us');
    $metadata = $this->metadata($kit);
    $component = new SeoHead($metadata);
    $component->urlParameter = $url;

    $html = $this->twig($kit)->render('@AustralSeo/components/seo-head/seo-head.html.twig', ['this' => $component]);

    self::assertStringContainsString('<title>Who &quot;we&quot; are &lt;script&gt; | Site</title>', $html);
    self::assertStringContainsString('<meta name="description" content="Our team &amp; us">', $html);
    self::assertStringContainsString('<meta name="robots" content="index, follow">', $html);
    self::assertStringContainsString('<link rel="canonical" href="https://www.site.test/about">', $html);
    self::assertStringContainsString('<meta property="og:url" content="https://www.site.test/about">', $html);
    self::assertStringContainsString('<meta name="twitter:card" content="summary">', $html);
    self::assertStringNotContainsString('<script>', $html);
    self::assertStringNotContainsString('hreflang', $html);
    self::assertSame($url, $metadata->getUrlParameter(), 'The URL given to the component.');
  }

  public function testTheTemplateWithoutUrl(): void
  {
    $kit = new SeoKit();

    $html = $this->twig($kit)->render('@AustralSeo/components/seo-head/seo-head.html.twig', ['this' => new SeoHead($this->metadata($kit))]);

    self::assertStringNotContainsString('<title>', $html);
    self::assertStringContainsString('<meta name="robots" content="index, follow">', $html);
  }

  public function testTheTemplateWithTheAlternates(): void
  {
    $kit = new SeoKit(['languages' => ['fr', 'en']]);
    $page = $kit->page('About');
    $kit->save();
    $component = new SeoHead($this->metadata($kit));
    $component->urlParameter = $kit->url($page, $kit->context('en'));

    $html = $this->twig($kit)->render('@AustralSeo/components/seo-head/seo-head.html.twig', ['this' => $component]);

    self::assertStringContainsString('<link rel="alternate" hreflang="fr" href="https://www.site.test/about">', $html);
    self::assertStringContainsString('<link rel="alternate" hreflang="x-default" href="https://www.site.test/about">', $html);
  }

  /**
   * The JSON-LD of the page in one script with the placeholder of the nonce of the Content Security Policy (replaced
   * by the nonce of the request in the response); a value of a node cannot close the script. The Organization of the
   * homepage is a mapping of the module "Structured data", with the name and the X account of the site
   * (SiteVariables).
   */
  public function testTheTemplateWithTheJsonLd(): void
  {
    $kit = new JsonLdKit([], [new TestSiteVariableProvider(['https://x.com/austral'], 'Austral </script><script>alert(1)</script>')]);
    $home = $kit->seo->page('Home', null, '');
    $kit->seo->save();
    $homeUrl = $kit->seo->url($home);
    self::assertNotNull($homeUrl);
    $kit->mapping('organization', null, [], [], $homeUrl);
    $kit->resetRequest();
    $component = new SeoHead($kit->metadata);
    $component->urlParameter = $homeUrl;
    $cspNonce = new CspNonce('test-secret');

    $html = $this->twig($kit->seo, [], $cspNonce)->render('@AustralSeo/components/seo-head/seo-head.html.twig', ['this' => $component]);

    self::assertSame(1, preg_match('#<script type="application/ld\+json" nonce="([^"]+)">(.*?)</script>#s', $html, $matches), $html);
    self::assertSame($cspNonce->placeholder(), $matches[1], 'The template writes the placeholder, replaced by the nonce of the request in the response.');
    self::assertSame(1, substr_count($html, '<script'), 'The value of the node opens no script.');
    self::assertSame(1, substr_count($html, '</script>'), 'The value of the node does not close the script.');
    $graph = json_decode($matches[2], true, 512, \JSON_THROW_ON_ERROR);
    self::assertIsArray($graph);
    self::assertSame('https://schema.org', $graph['@context'] ?? null);
    self::assertSame('Organization', $graph['@graph'][0]['@type'] ?? null);
    self::assertStringStartsWith('Austral', (string) ($graph['@graph'][0]['name'] ?? ''));
    self::assertStringNotContainsString('<', (string) ($graph['@graph'][0]['name'] ?? ''), 'The tags removed from the texts.');
    self::assertStringContainsString('<meta name="twitter:site" content="@austral">', $html);
  }

  /**
   * No node: no script.
   */
  public function testTheTemplateWithoutJsonLd(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('About');
    $kit->save();
    $component = new SeoHead($this->metadata($kit, null, new JsonLdCollector([new TestJsonLdProvider()])));
    $component->urlParameter = $kit->url($page);

    $html = $this->twig($kit)->render('@AustralSeo/components/seo-head/seo-head.html.twig', ['this' => $component]);

    self::assertStringNotContainsString('<script', $html);
    self::assertStringNotContainsString('application/ld+json', $html);
  }

  /**
   * @return UrlGenerator<object>
   */
  private function urlGenerator(SeoKit $kit): UrlGenerator
  {
    $request = $kit->requestStack->getMainRequest() ?? Request::create('https://www.site.test/');
    if (null === $kit->requestStack->getMainRequest())
    {
      $kit->requestStack->push($request);
    }

    return new UrlGenerator(TestRouter::create(new RequestContext()->fromRequest($request)), $kit->requestStack, $kit->index, $kit->contextProvider, $kit->registry, $kit->configuration);
  }

  /**
   * @return SeoMetadata<object>
   */
  private function metadata(SeoKit $kit, ?SocialProfiles $socialProfiles = null, ?JsonLdCollector $jsonLdCollector = null): SeoMetadata
  {
    return new SeoMetadata($kit->requestStack, new UrlResolver($kit->urlParameters, $kit->redirections, $kit->contextProvider, $kit->registry, $kit->doctrine), $kit->index, $this->urlGenerator($kit), $kit->contextProvider, null, $socialProfiles, $jsonLdCollector);
  }

  /**
   * Twig with the templates of the bundle, strict variables, and the function austral_csp_nonce() of http-bundle.
   *
   * @param array<string, string> $templates
   */
  private function twig(SeoKit $kit, array $templates = [], ?CspNonce $cspNonce = null): Environment
  {
    $filesystem = new FilesystemLoader();
    $filesystem->addPath(\dirname(__DIR__, 2).'/templates', 'AustralSeo');
    $twig = new Environment(new ChainLoader([new ArrayLoader($templates), $filesystem]), ['strict_variables' => true]);
    $twig->addExtension(new SeoExtension($this->urlGenerator($kit)));
    $twig->addExtension(new CspExtension($cspNonce ?? new CspNonce('test-secret')));

    return $twig;
  }
}

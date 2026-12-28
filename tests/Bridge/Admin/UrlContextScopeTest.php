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

namespace Austral\SeoBundle\Tests\Bridge\Admin;

use Austral\SeoBundle\Bridge\Admin\AdminUrlContexts;
use Austral\SeoBundle\Tests\Fixtures\Admin\UrlContextScope;
use Austral\SeoBundle\Tests\Fixtures\Entity\Redirection;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\DomCrawler\Crawler;

/**
 * A user who may see some URL contexts only (a scope: the domains of his groups with domain-bundle) does not see the
 * URLs, the redirections and the SEO optimization of the other contexts. A site in two languages: a context by language.
 */
#[CoversClass(AdminUrlContexts::class)]
final class UrlContextScopeTest extends AdminWebTestCase
{
  protected static array $languages = ['en', 'fr'];

  public function testWithoutScopeEveryContext(): void
  {
    $this->login('root');

    $crawler = $this->client->request('GET', '/austral-admin/seo/seo');

    self::assertResponseIsSuccessful();
    self::assertSame(['EN', 'FR'], $this->contexts($crawler), 'As before the scopes.');
  }

  public function testTheSeoOptimizationOfHisContextsOnly(): void
  {
    $about = $this->page('About');
    $english = $this->urlOf($about, 'en');
    $french = $this->urlOf($about, 'fr');
    self::assertNotNull($english);
    self::assertNotNull($french);
    UrlContextScope::$keys = ['default_fr'];
    $this->login('root');

    $crawler = $this->client->request('GET', '/austral-admin/seo/seo?context=default_en');
    // Another context asked: his first context

    self::assertResponseIsSuccessful();
    self::assertSame([], $this->contexts($crawler), 'One context: nothing to choose.');
    self::assertCount(1, $crawler->filter("[data-tab=\"titles\"] [data-url-parameter=\"{$french->getId()}\"]"));
    self::assertCount(0, $crawler->filter("[data-tab=\"titles\"] [data-url-parameter=\"{$english->getId()}\"]"));

    UrlContextScope::$keys = [];
    $this->client->request('GET', '/austral-admin/seo/seo');
    self::assertResponseStatusCodeSame(403, 'No context.');
  }

  public function testTheUrlsOfHisContextsOnly(): void
  {
    $about = $this->page('About');
    $english = $this->urlOf($about, 'en');
    $french = $this->urlOf($about, 'fr');
    self::assertNotNull($english);
    self::assertNotNull($french);
    UrlContextScope::$keys = ['default_fr'];
    $this->login('root');

    $crawler = $this->client->request('GET', '/austral-admin/seo/url');
    self::assertResponseIsSuccessful();
    self::assertStringNotContainsString("/seo/url/{$english->getId()}/", (string) $crawler->filter('main')->html());

    $this->client->request('GET', "/austral-admin/seo/url/{$french->getId()}/edit");
    self::assertResponseIsSuccessful();
    $this->client->request('GET', "/austral-admin/seo/url/{$english->getId()}/edit");
    self::assertResponseStatusCodeSame(404, 'Opened by its URL: not found.');
  }

  public function testTheRedirectionsOfHisContextsOnly(): void
  {
    $english = $this->redirection('en');
    $french = $this->redirection('fr');
    UrlContextScope::$keys = ['default_fr'];
    $this->login('root');

    $crawler = $this->client->request('GET', "/austral-admin/seo/redirection/{$french->getId()}/edit");
    self::assertResponseIsSuccessful();
    self::assertSame(['FR'], $crawler->filter('select[name="form[context]"] option')->each(static fn (Crawler $option): string => trim($option->text())), 'The contexts that he may choose.');

    $this->client->request('GET', "/austral-admin/seo/redirection/{$english->getId()}/edit");
    self::assertResponseStatusCodeSame(404);
  }

  /**
   * contexts
   * The contexts offered by the page "SEO optimization".
   *
   * @param Crawler $crawler
   *
   * @return list<string>
   */
  private function contexts(Crawler $crawler): array
  {
    return $crawler->filter('[data-seo-optimization-contexts] a, [data-seo-optimization-contexts] [aria-current="page"]')->each(static fn (Crawler $context): string => trim($context->text()));
  }

  /**
   * redirection
   *
   * @param string $language
   *
   * @return Redirection
   */
  private function redirection(string $language): Redirection
  {
    $redirection = new Redirection();
    $redirection->setUrlSource("old-{$language}")->setUrlDestination("new-{$language}")->setLanguage($language)->setIsActive(true);
    $this->doctrine()->persist($redirection);
    $this->doctrine()->flush();

    return $redirection;
  }
}

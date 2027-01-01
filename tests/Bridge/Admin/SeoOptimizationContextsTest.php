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

use Austral\SeoBundle\Tests\Fixtures\Entity\UrlParameter;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The page "SEO optimization" of a site in two languages (a context by language): one context at a time, chosen by
 * ?context=, the URLs of the other context untouched.
 */
final class SeoOptimizationContextsTest extends AdminWebTestCase
{
  protected static array $languages = ['en', 'fr'];

  /**
   * The page of the module.
   */
  private const string PAGE = '/austral-admin/seo/seo';

  public function testTheContextsAreChosen(): void
  {
    $about = $this->page('About');
    $english = $this->urlOf($about, 'en');
    $french = $this->urlOf($about, 'fr');
    self::assertNotNull($english);
    self::assertNotNull($french);
    $this->login('root');

    $crawler = $this->client->request('GET', self::PAGE);

    self::assertResponseIsSuccessful();
    self::assertCount(1, $crawler->filter('.austral-admin-aside .austral-admin-aside-fields [data-seo-optimization-contexts]'), 'The choice of the context in the column on the right.');
    self::assertCount(1, $crawler->filter('[data-seo-optimization-contexts]'), 'Once.');
    self::assertSame('Domains', trim($crawler->filter('.austral-admin-aside .fieldset-title')->first()->text()), 'Its fieldset (fieldset.seoOptimizationContexts).');
    self::assertCount(1, $crawler->filter('.austral-admin-form-main [data-seo-optimization-groups]'), 'The choice of the class stays above the URLs.');
    $contexts = $crawler->filter('[data-seo-optimization-contexts] a, [data-seo-optimization-contexts] [aria-current="page"]');
    self::assertSame(['EN', 'FR'], $contexts->each(static fn (Crawler $context): string => trim($context->text())));
    $current = $crawler->filter('[data-seo-optimization-contexts] [aria-current="page"]');
    self::assertCount(1, $current);
    self::assertSame('EN', trim($current->text()));
    self::assertNull($current->attr('href'));
    $links = $crawler->filter('[data-seo-optimization-contexts] a[href]');
    self::assertCount(1, $links);
    self::assertNull($links->attr('aria-current'));
    self::assertCount(0, $crawler->filter('[aria-current="false"]'));
    self::assertCount(1, $crawler->filter("[data-tab=\"titles\"] [data-url-parameter=\"{$english->getId()}\"]"));
    self::assertCount(0, $crawler->filter("[data-tab=\"titles\"] [data-url-parameter=\"{$french->getId()}\"]"));
    $row = $crawler->filter("[data-tab=\"titles\"] [data-url-parameter=\"{$english->getId()}\"]");
    self::assertNotEmpty($row->attr('data-collection-entry-name'), 'The name of the group of its fields.');
    self::assertCount(0, $crawler->filter('.austral-admin-form-main [lang]'), 'The language of the page.');
    self::assertStringContainsString('context=default_fr', (string) $crawler->filter('[data-seo-optimization-contexts] a')->attr('href'));

    $crawler = $this->client->request('GET', self::PAGE.'?context=default_fr');

    self::assertResponseIsSuccessful();
    self::assertSame('FR', trim($crawler->filter('[data-seo-optimization-contexts] [aria-current="page"]')->text()));
    self::assertCount(1, $crawler->filter("[data-tab=\"titles\"] [data-url-parameter=\"{$french->getId()}\"]"));
    self::assertCount(0, $crawler->filter("[data-tab=\"titles\"] [data-url-parameter=\"{$english->getId()}\"]"));
    // The contents in another language than the page
    self::assertCount(1, $crawler->filter("[data-tab=\"titles\"] [data-url-parameter=\"{$french->getId()}\"] [lang=\"fr\"]"));
    foreach (["titles][{$french->getId()}][seoTitle", "titles][{$french->getId()}][seoDescription", "urls][{$french->getId()}][pathLast"] as $name)
    {
      self::assertSame('fr', $crawler->filter("[name=\"seo[{$name}]\"]")->attr('lang'), $name);
    }
  }

  /**
   * A form of a context saves the URLs of that context only, a URL of the other context sent is ignored.
   */
  public function testAContextIsSavedAlone(): void
  {
    $about = $this->page('About');
    $english = $this->urlOf($about, 'en');
    $french = $this->urlOf($about, 'fr');
    self::assertNotNull($english);
    self::assertNotNull($french);
    $this->login('root');

    $crawler = $this->client->request('GET', self::PAGE.'?context=default_fr');
    $values = $crawler->filter('form#austral-admin-form')->form()->getPhpValues();
    self::assertIsArray($values['seo'] ?? null);
    $values['seo']['titles'][$french->getId()]['seoTitle'] = 'À propos';
    $values['seo']['titles'][$english->getId()] = ['seoTitle' => 'About us', 'seoDescription' => ''];
    $this->client->request('POST', self::PAGE.'?context=default_fr', $values);

    self::assertResponseRedirects();
    self::assertStringContainsString('context=default_fr', (string) $this->client->getResponse()->headers->get('Location'));
    $this->doctrine()->clear();
    self::assertSame('À propos', $this->doctrine()->find(UrlParameter::class, $french->getId())?->getSeoTitle());
    self::assertNull($this->doctrine()->find(UrlParameter::class, $english->getId())?->getSeoTitle());
  }
}

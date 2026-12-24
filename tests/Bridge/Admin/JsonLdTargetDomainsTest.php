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

use Austral\SeoBundle\Bridge\Admin\JsonLdMappingAdmin;
use Austral\SeoBundle\Enum\JsonLdMappingTarget;
use Austral\SeoBundle\Tests\Fixtures\Entity\JsonLdMapping;
use Austral\SeoBundle\Tests\Fixtures\Entity\News;
use Austral\SeoBundle\Tests\Fixtures\Entity\Page;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The domain of the structured data on a site with two domains (a, b): proposed from the creation for the whole site
 * and a type of page (every domain by default), never for a URL (a domain sent is ignored); changed once created; a
 * line of a domain and a general line of the same type are not doubles, two lines of the same domain are (422, the
 * error under the domain once created). On several domains, a line of the site or of every page of a type can be
 * duplicated (the message of the copy follows its target); a default #[JsonLd] replaced on a domain.
 */
#[CoversClass(JsonLdMappingAdmin::class)]
final class JsonLdTargetDomainsTest extends AdminWebTestCase
{
  /**
   * {@inheritDoc}
   */
  protected static array $domains = ['a', 'b'];

  /**
   * The domain at the creation of a line of the site and of a type of page; the doubles by domain.
   */
  public function testTheDomainAtTheCreation(): void
  {
    $this->page('Pricing');
    $this->login('root');

    $crawler = $this->client->request('GET', '/austral-admin/seo/json-ld/new');
    self::assertResponseIsSuccessful();
    self::assertSame(['', 'a', 'b'], $this->options($crawler, 'form[domainId]'), 'Every domain, then each domain.');
    self::assertSame(['a.site.test', 'b.site.test'], \array_slice($crawler->filter('select[name="form[domainId]"] option')->each(static fn (Crawler $option): string => trim($option->text())), 1), 'The hosts of the domains.');
    self::assertSame(['jsonLdTarget', 'objectClass', 'domainId', 'typeKey', '_token'], array_keys($crawler->filter('form[name="form"]')->form()->getPhpValues()['form'] ?? []));

    $this->client->request('POST', '/austral-admin/seo/json-ld/new', $this->creation(['jsonLdTarget' => 'site', 'domainId' => 'a', 'typeKey' => 'website']));
    self::assertResponseRedirects();
    self::assertSame(['a'], $this->domains('website'));
    $this->client->request('POST', '/austral-admin/seo/json-ld/new', $this->creation(['jsonLdTarget' => 'site', 'domainId' => '', 'typeKey' => 'website']));
    self::assertResponseRedirects('', null, 'The general line: not a double of the line of the domain.');
    self::assertEqualsCanonicalizing(['a', null], $this->domains('website'));
    $crawler = $this->client->request('POST', '/austral-admin/seo/json-ld/new', $this->creation(['jsonLdTarget' => 'site', 'domainId' => 'a', 'typeKey' => 'website']));
    self::assertResponseStatusCodeSame(422, 'The same domain.');
    self::assertStringContainsString('Another structured data already has this target', $crawler->filter('form[name="form"]')->text());
    $this->client->request('POST', '/austral-admin/seo/json-ld/new', $this->creation(['jsonLdTarget' => 'site', 'domainId' => 'b', 'typeKey' => 'website']));
    self::assertResponseRedirects();
    self::assertCount(3, $this->mappings('website'));

    $this->client->request('POST', '/austral-admin/seo/json-ld/new', $this->creation(['jsonLdTarget' => 'class', 'objectClass' => Page::class, 'domainId' => 'b', 'typeKey' => 'article']));
    self::assertResponseRedirects();
    self::assertSame(['b'], $this->domains('article'));
    $this->client->request('POST', '/austral-admin/seo/json-ld/new', $this->creation(['jsonLdTarget' => 'class', 'objectClass' => Page::class, 'domainId' => 'b', 'typeKey' => 'article']));
    self::assertResponseStatusCodeSame(422);
    self::assertCount(1, $this->mappings('article'));
  }

  /**
   * A URL has no domain (the domain of the context of its URL): a domain sent at its creation is ignored, its form
   * has no domain; the domain of a line of the site is changed once created.
   */
  public function testTheDomainOfAUrlAndOnceCreated(): void
  {
    $pricing = $this->page('Pricing');
    $this->login('root');

    $this->client->request('POST', '/austral-admin/seo/json-ld/new', $this->creation(['jsonLdTarget' => 'url', 'objectClass' => Page::class, 'jsonLdObject' => $pricing->getId(), 'domainId' => 'a', 'typeKey' => 'event']));
    self::assertResponseRedirects();
    $url = $this->mappings('event')[0];
    self::assertSame(JsonLdMappingTarget::Url, $url->getTarget());
    self::assertNull($url->getDomainId(), 'A domain sent for a URL: ignored.');
    $crawler = $this->client->request('GET', "/austral-admin/seo/json-ld/{$url->getId()}/edit");
    self::assertResponseIsSuccessful();
    self::assertCount(0, $crawler->filter('select[name="form[domainId]"]'), 'No domain on a URL.');

    $this->client->request('POST', '/austral-admin/seo/json-ld/new', $this->creation(['jsonLdTarget' => 'site', 'domainId' => 'a', 'typeKey' => 'website']));
    $site = $this->mappings('website')[0];
    $crawler = $this->client->request('GET', "/austral-admin/seo/json-ld/{$site->getId()}/edit");
    self::assertCount(0, $crawler->filter('select[name="form[domainId]"][disabled]'), 'Not fixed.');
    $form = $crawler->filter('form[name="form"]')->form();
    self::assertSame('a', $form['form[domainId]']->getValue());
    $form['form[domainId]'] = 'b';
    $this->client->submit($form);
    self::assertResponseRedirects();
    self::assertSame(['b'], $this->domains('website'));

    // A copy of the line of the site (duplicable on several domains): saved with another domain
    $crawler = $this->client->request('GET', '/austral-admin/seo/json-ld');
    self::assertCount(1, $crawler->filter("[data-confirm-url=\"/austral-admin/seo/json-ld/{$site->getId()}/duplicate\"]"), 'Several domains: the action.');
    $crawler = $this->client->request('GET', "/austral-admin/seo/json-ld/{$site->getId()}/edit");
    self::assertCount(1, $crawler->filter("form[action=\"/austral-admin/seo/json-ld/{$site->getId()}/duplicate\"]"), 'Several domains: the action of the form.');
    $this->client->request('POST', "/austral-admin/seo/json-ld/{$site->getId()}/duplicate", ['_token' => $this->csrfToken('/austral-admin/seo/json-ld')]);
    self::assertResponseRedirects();
    $this->client->followRedirect();
    self::assertStringContainsString('The copy is disabled: change its domain before enabling it.', (string) $this->client->getResponse()->getContent());
    $copy = null;
    foreach ($this->mappings('website') as $mapping)
    {
      $copy = $mapping->getId() !== $site->getId() ? $mapping : $copy;
    }
    self::assertInstanceOf(JsonLdMapping::class, $copy);
    self::assertSame('b', $copy->getDomainId());
    $crawler = $this->client->request('GET', "/austral-admin/seo/json-ld/{$copy->getId()}/edit");
    $form = $crawler->filter('form[name="form"]')->form();
    $crawler = $this->client->submit($form);
    self::assertResponseStatusCodeSame(422, 'The same domain: a double.');
    self::assertStringContainsString('Another structured data already has this target', $crawler->filter('#form_domainId_errors')->text(), 'Under the domain.');
    $form['form[domainId]'] = 'a';
    $this->client->submit($form);
    self::assertResponseRedirects();
    self::assertEqualsCanonicalizing(['a', 'b'], $this->domains('website'));
  }

  /**
   * The message of a copy follows its target: every page of a type (choose its pages or change its domain), pages
   * chosen (change its pages or its domain); both can be duplicated on several domains.
   */
  public function testTheMessageOfACopy(): void
  {
    $pricing = $this->page('Pricing');
    $this->login('root');
    $this->client->request('POST', '/austral-admin/seo/json-ld/new', $this->creation(['jsonLdTarget' => 'class', 'objectClass' => Page::class, 'typeKey' => 'article']));
    self::assertResponseRedirects();
    $this->client->request('POST', '/austral-admin/seo/json-ld/new', $this->creation(['jsonLdTarget' => 'class', 'objectClass' => Page::class, 'typeKey' => 'event']));
    self::assertResponseRedirects();
    $event = $this->mappings('event')[0];
    $crawler = $this->client->request('GET', "/austral-admin/seo/json-ld/{$event->getId()}/edit");
    $form = $crawler->filter('form[name="form"]')->form();
    $this->choice($form, 'form[jsonLdObjects]')->select([$pricing->getId()]);
    $this->client->submit($form);
    self::assertResponseRedirects();

    foreach (['article' => 'The copy is disabled: choose its pages or change its domain before enabling it.', 'event' => 'The copy is disabled: change its pages or its domain before enabling it.'] as $typeKey => $message)
    {
      $id = $this->mappings($typeKey)[0]->getId();
      $crawler = $this->client->request('GET', "/austral-admin/seo/json-ld/{$id}/edit");
      self::assertCount(1, $crawler->filter("form[action=\"/austral-admin/seo/json-ld/{$id}/duplicate\"]"), "{$typeKey}: the action of the form.");
      $this->client->request('POST', "/austral-admin/seo/json-ld/{$id}/duplicate", ['_token' => $this->csrfToken('/austral-admin/seo/json-ld')]);
      self::assertResponseRedirects('', null, $typeKey);
      $this->client->followRedirect();
      self::assertStringContainsString($message, (string) $this->client->getResponse()->getContent(), $typeKey);
      self::assertCount(2, $this->mappings($typeKey));
    }
  }

  /**
   * A default #[JsonLd] (the NewsArticle of News) replaced by the mapping of every page of its type for one domain:
   * "replaced by" the mapping and its domain; the general mapping of every page of the type customizes it (the default
   * leaves the list).
   */
  public function testADefaultReplacedOnADomain(): void
  {
    $this->login('root');
    $cell = '#list-seo-json-ld-typeKey-default-Austral_SeoBundle_Tests_Fixtures_Entity_News_article';
    $this->client->request('POST', '/austral-admin/seo/json-ld/new', $this->creation(['jsonLdTarget' => 'class', 'objectClass' => News::class, 'domainId' => 'a', 'typeKey' => 'article']));
    self::assertResponseRedirects();

    $crawler = $this->client->request('GET', '/austral-admin/seo/json-ld');
    $text = $crawler->filter($cell)->text();
    self::assertStringContainsString('replaced by:', $text);
    self::assertStringContainsString('a.site.test)', $text, 'The domain of the mapping.');

    $this->client->request('POST', '/austral-admin/seo/json-ld/new', $this->creation(['jsonLdTarget' => 'class', 'objectClass' => News::class, 'domainId' => '', 'typeKey' => 'article']));
    self::assertResponseRedirects();
    $crawler = $this->client->request('GET', '/austral-admin/seo/json-ld');
    self::assertCount(0, $crawler->filter($cell), 'Customized: not a default anymore.');
  }

  /**
   * creation
   * The values of the form of creation (POST), with the CSRF token of the form.
   *
   * @param array<string, mixed> $fields
   *
   * @return array<string, array<string, mixed>>
   */
  private function creation(array $fields): array
  {
    $crawler = $this->client->request('GET', '/austral-admin/seo/json-ld/new');
    $token = $crawler->filter('form[name="form"] input[name="form[_token]"]')->attr('value');

    return ['form' => $fields + ['_token' => (string) $token]];
  }

  /**
   * mappings
   * The mappings of a type, read again from the database.
   *
   * @param string $typeKey
   *
   * @return list<JsonLdMapping>
   */
  private function mappings(string $typeKey): array
  {
    $this->doctrine()->clear();

    return $this->doctrine()->getRepository(JsonLdMapping::class)->findBy(['typeKey' => $typeKey]);
  }

  /**
   * domains
   * The domains of the mappings of a type.
   *
   * @param string $typeKey
   *
   * @return list<string|null>
   */
  private function domains(string $typeKey): array
  {
    return array_map(static fn (JsonLdMapping $mapping): ?string => $mapping->getDomainId(), $this->mappings($typeKey));
  }

  /**
   * options
   * The values of the options of a select.
   *
   * @param Crawler $crawler
   * @param string  $name
   *
   * @return list<string>
   */
  private function options(Crawler $crawler, string $name): array
  {
    return $crawler->filter("select[name=\"{$name}\"] option")->each(static fn (Crawler $option): string => (string) $option->attr('value'));
  }
}

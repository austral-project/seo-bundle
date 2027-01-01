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

use Austral\SeoBundle\Bridge\Admin\SeoOptimizationForm;
use Austral\SeoBundle\Bridge\Admin\UrlModuleLocator;
use Austral\SeoBundle\Enum\UrlAccess;
use Austral\SeoBundle\Tests\Fixtures\Admin\Entity\Group;
use Austral\SeoBundle\Tests\Fixtures\Admin\Entity\Role;
use Austral\SeoBundle\Tests\Fixtures\Admin\Entity\User;
use Austral\SeoBundle\Tests\Fixtures\Catalog\Item;
use Austral\SeoBundle\Tests\Fixtures\Entity\News;
use Austral\SeoBundle\Tests\Fixtures\Entity\Page;
use Austral\SeoBundle\Tests\Fixtures\Entity\Redirection;
use Austral\SeoBundle\Tests\Fixtures\Entity\UrlParameter;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The page "SEO optimization" (module seo/seo): one context, one class of object and one page of 100 URLs at a time,
 * the titles, the descriptions and the last segments of the paths of the URLs in three tabs of one form.
 */
final class SeoOptimizationTest extends AdminWebTestCase
{
  /**
   * The page of the module.
   */
  private const string PAGE = '/austral-admin/seo/seo';

  /**
   * Key of the group of the news (the class, "\" replaced by "_").
   */
  private const string NEWS_GROUP = 'Austral_SeoBundle_Tests_Fixtures_Entity_News';

  /**
   * Class of a URL whose object has no admin module.
   */
  private const string ORPHAN_CLASS = Item::class;

  public function testThePageHasThreeTabsInOneForm(): void
  {
    $this->page('Services');
    $this->login('root');

    $crawler = $this->client->request('GET', self::PAGE);

    self::assertResponseIsSuccessful();
    self::assertCount(1, $crawler->filter('form#austral-admin-form'));
    self::assertSame(['titles', 'urls', 'google'], $crawler->filter('[data-tabs] [data-tab-choice]')->each(static fn (Crawler $choice): string => (string) $choice->attr('data-tab-choice')));
    self::assertSame(['titles', 'urls', 'google'], $crawler->filter('[data-tabs] [data-tab]')->each(static fn (Crawler $tab): string => (string) $tab->attr('data-tab')));
    self::assertStringContainsString('open', (string) $crawler->filter('[data-tab="titles"]')->attr('class'));
    self::assertCount(3, $crawler->filter('[data-tabs] > div.fields-rows-container > div[data-tab]'), 'The panels are not the items of a list.');
    self::assertStringContainsString('Titles & descriptions', $crawler->filter('[data-tabs]')->text());
    self::assertStringContainsString('Google results', $crawler->filter('[data-tabs]')->text());
    // One context: no choice of the context
    self::assertCount(0, $crawler->filter('[data-seo-optimization-contexts]'));
    self::assertCount(0, $crawler->filter('.austral-seo-optimization-pagination'));
    self::assertCount(1, $crawler->filter('button[name="_save"]'));
  }

  /**
   * The classes of the context in the order of the navigation of the admin (RoleTree: pages, then news after seo), a
   * class without module at the end; their title: the translated plural name of the module, else its name, else the
   * short name of the class; never a translation key. The current group only is marked current, without link.
   */
  public function testTheGroupsFollowTheNavigationOfTheAdmin(): void
  {
    $this->page('Services');
    $this->page('Contact');
    $this->news('Big news');
    $this->orphanUrl('item');
    $this->login('root');

    $crawler = $this->client->request('GET', self::PAGE);

    self::assertResponseIsSuccessful();
    $groups = $crawler->filter('[data-seo-optimization-groups] a, [data-seo-optimization-groups] [aria-current="page"]');
    $labels = $groups->each(static fn (Crawler $group): string => trim($group->text()));
    self::assertCount(3, $labels);
    self::assertStringContainsString('Pages', $labels[0]);
    self::assertStringContainsString('2', $labels[0]);
    self::assertStringContainsString('Latest news', $labels[1]);
    self::assertStringContainsString('1', $labels[1]);
    self::assertStringContainsString('Item', $labels[2]);
    self::assertStringNotContainsString('pages.names.', $crawler->filter('form#austral-admin-form')->text());
    $current = $crawler->filter('[data-seo-optimization-groups] [aria-current="page"]');
    self::assertCount(1, $current);
    self::assertStringContainsString('Pages', $current->text());
    self::assertNull($current->attr('href'));
    $links = $crawler->filter('[data-seo-optimization-groups] a[href]');
    self::assertCount(2, $links);
    self::assertCount(0, $links->filter('[aria-current]'));
    self::assertCount(0, $crawler->filter('[aria-current="false"]'));
    self::assertCount(2, $crawler->filter('[data-tab="titles"] [data-url-parameter]'));
    self::assertStringContainsString('group='.self::NEWS_GROUP, (string) $links->first()->attr('href'));

    $crawler = $this->client->request('GET', self::PAGE.'?group='.self::NEWS_GROUP);

    self::assertResponseIsSuccessful();
    self::assertStringContainsString('Latest news', $crawler->filter('[data-seo-optimization-groups] [aria-current="page"]')->text());
    self::assertCount(1, $crawler->filter('[data-tab="titles"] [data-url-parameter]'));
  }

  /**
   * A row: the lock of a protected URL (inherited by its sub-pages), the path of its parent before its last segment,
   * the link "edit" to the form of its object.
   */
  public function testTheRowsOfTheUrls(): void
  {
    $services = $this->page('Services');
    $contact = $this->page('Contact', $services);
    $public = $this->page('Public');
    $servicesUrl = $this->urlOf($services);
    self::assertNotNull($servicesUrl);
    $servicesUrl->setAccess(UrlAccess::Protected);
    $this->doctrine()->flush();
    $contactUrl = $this->urlOf($contact);
    $publicUrl = $this->urlOf($public);
    self::assertNotNull($contactUrl);
    self::assertNotNull($publicUrl);
    $this->login('root');

    $crawler = $this->client->request('GET', self::PAGE);

    $titles = $crawler->filter('[data-tab="titles"]');
    self::assertCount(1, $titles->filter("[data-url-parameter=\"{$servicesUrl->getId()}\"][data-url-access=\"protected\"]"));
    self::assertCount(1, $titles->filter("[data-url-parameter=\"{$contactUrl->getId()}\"][data-url-access=\"protected\"]"), 'The protection is inherited.');
    self::assertCount(1, $titles->filter("[data-url-parameter=\"{$publicUrl->getId()}\"][data-url-access=\"public\"]"));
    self::assertCount(1, $titles->filter("[data-url-parameter=\"{$servicesUrl->getId()}\"] [aria-label=\"Protected\"]"));
    self::assertCount(0, $titles->filter("[data-url-parameter=\"{$publicUrl->getId()}\"] [aria-label=\"Protected\"]"));
    // The absolute URL of the page and the form of the object
    $contactRow = $titles->filter("[data-url-parameter=\"{$contactUrl->getId()}\"]");
    self::assertStringContainsString('/services/contact', $contactRow->text());
    self::assertStringEndsWith("/austral-admin/pages/{$contact->getId()}/edit", (string) $contactRow->filter('a')->attr('href'));
    // The path of the parent before the last segment, nothing at the root
    $prefixes = $crawler->filter('[data-tab="urls"] [data-path-prefix]');
    self::assertCount(1, $prefixes);
    self::assertSame('services/', trim($prefixes->text()));
  }

  /**
   * Without module for its class, the link "edit" goes to the form of the URL in the module of the URLs.
   */
  public function testTheLinkOfAUrlWithoutModuleGoesToTheModuleOfTheUrls(): void
  {
    $orphan = $this->orphanUrl('item');
    $this->login('root');

    $crawler = $this->client->request('GET', self::PAGE);

    $row = $crawler->filter("[data-tab=\"titles\"] [data-url-parameter=\"{$orphan->getId()}\"]");
    self::assertCount(1, $row);
    self::assertStringEndsWith("/austral-admin/seo/url/{$orphan->getId()}/edit", (string) $row->filter('a')->attr('href'));
  }

  /**
   * The preview of Google of a URL is refreshed by the fields of the same URL in the other tabs.
   */
  public function testTheGooglePreviewIsRefreshedByTheFieldsOfTheOtherTabs(): void
  {
    $contact = $this->page('Contact', $this->page('Services'));
    $url = $this->urlOf($contact);
    self::assertNotNull($url);
    $this->login('root');

    $crawler = $this->client->request('GET', self::PAGE);

    $google = $crawler->filter('[data-tab="google"]');
    foreach (['titles' => ['seoTitle', 'seoDescription'], 'urls' => ['pathLast']] as $tab => $names)
    {
      foreach ($names as $name)
      {
        $field = $crawler->filter("[data-tab=\"{$tab}\"] [name=\"seo[{$tab}][{$url->getId()}][{$name}]\"]");
        self::assertCount(1, $field, "The field {$name} is in the tab {$tab}.");
        $id = "seo_{$tab}_{$url->getId()}_{$name}";
        self::assertSame($id, $field->attr('id'));
        self::assertCount(1, $google->filter("[data-refresh-value-by=\"#{$id}\"]"), "The preview is refreshed by {$name}.");
      }
    }
    // No field in the tab of the previews
    self::assertCount(0, $google->filter('input, textarea'));
    // The breadcrumb of Google before the last part of the path: host of the context, then the parent path
    self::assertStringContainsString('localhost › services › contact', $google->text());
  }

  /**
   * In the form of a URL (module of the URLs), the preview is refreshed by the fields of that form.
   */
  public function testTheGooglePreviewOfTheFormOfAUrlUsesItsOwnFields(): void
  {
    $url = $this->urlOf($this->page('Services'));
    self::assertNotNull($url);
    $this->login('root');

    $crawler = $this->client->request('GET', "/austral-admin/seo/url/{$url->getId()}/edit");

    self::assertResponseIsSuccessful();
    foreach (['pathLast', 'seoTitle', 'seoDescription'] as $name)
    {
      self::assertCount(1, $crawler->filter("#form_{$name}"));
      self::assertCount(1, $crawler->filter("[data-refresh-value-by=\"#form_{$name}\"]"));
    }
  }

  public function testTheUrlsArePaginatedByOneHundred(): void
  {
    $this->pages(101);
    $this->login('root');

    $crawler = $this->client->request('GET', self::PAGE);

    self::assertResponseIsSuccessful();
    self::assertCount(SeoOptimizationForm::PER_PAGE, $crawler->filter('[data-tab="titles"] [data-url-parameter]'));
    self::assertCount(2, $crawler->filter('.austral-seo-optimization-pagination'), 'At the top and at the bottom.');
    self::assertStringContainsString('101', $crawler->filter('[data-seo-optimization-groups] [aria-current="page"]')->text());

    $crawler = $this->client->request('GET', self::PAGE.'?page=2');

    self::assertResponseIsSuccessful();
    self::assertCount(1, $crawler->filter('[data-tab="titles"] [data-url-parameter]'));
  }

  /**
   * An unknown context, group or page: the defaults (first context, first group, page 1), no error.
   */
  public function testUnknownValuesOfTheQueryGiveTheDefaults(): void
  {
    $this->pages(101);
    $this->login('root');

    $crawler = $this->client->request('GET', self::PAGE.'?page=99&group=Nope&context=nope');

    self::assertResponseIsSuccessful();
    self::assertCount(SeoOptimizationForm::PER_PAGE, $crawler->filter('[data-tab="titles"] [data-url-parameter]'));
    self::assertStringContainsString('Pages', $crawler->filter('[data-seo-optimization-groups] [aria-current="page"]')->text());

    foreach (['page=0', 'page=-1', 'page=abc', 'page=1.5', 'group=', 'context='] as $query)
    {
      $crawler = $this->client->request('GET', self::PAGE.'?'.$query);
      self::assertResponseIsSuccessful($query);
      self::assertCount(SeoOptimizationForm::PER_PAGE, $crawler->filter('[data-tab="titles"] [data-url-parameter]'), $query);
    }
    // An array instead of a value: refused by the request of Symfony (InputBag), a 400 and not an error of the server
    foreach (['page[]=2', 'group[]=x', 'context[]=x'] as $query)
    {
      $this->client->request('GET', self::PAGE.'?'.$query);
      self::assertResponseStatusCodeSame(400, $query);
    }
  }

  public function testTheTitlesAndTheDescriptionAreSaved(): void
  {
    $services = $this->page('Services');
    $contact = $this->page('Contact');
    $this->login('root');

    $crawler = $this->client->request('GET', self::PAGE);
    $contactUrl = $this->urlOf($contact);
    self::assertNotNull($contactUrl);
    $form = $crawler->filter('form#austral-admin-form')->form();
    $form["seo[titles][{$contactUrl->getId()}][seoTitle]"] = 'Contact us';
    $form["seo[titles][{$contactUrl->getId()}][seoDescription]"] = 'Write to us.';
    $this->client->submit($form);

    self::assertResponseRedirects();
    self::assertStringContainsString(self::PAGE.'?', (string) $this->client->getResponse()->headers->get('Location'));
    $contactUrl = $this->urlOf($contact);
    self::assertSame('Contact us', $contactUrl?->getSeoTitle());
    self::assertSame('Write to us.', $contactUrl->getSeoDescription());
    self::assertSame('contact', $contactUrl->getPath());
    self::assertNull($this->urlOf($services)?->getSeoTitle());
    self::assertSame([], $this->redirections());
  }

  /**
   * A page and its sub-page renamed in the same form: the paths made again, exactly the two redirections of the paths
   * that were saved, none from the path the sub-page only had during the flush.
   */
  public function testAPageAndItsSubPageRenamedTogether(): void
  {
    $services = $this->page('Services');
    $contact = $this->page('Contact', $services);
    $servicesUrl = $this->urlOf($services);
    $contactUrl = $this->urlOf($contact);
    self::assertNotNull($servicesUrl);
    self::assertNotNull($contactUrl);
    $this->login('root');

    $crawler = $this->client->request('GET', self::PAGE);
    $form = $crawler->filter('form#austral-admin-form')->form();
    $form["seo[urls][{$servicesUrl->getId()}][pathLast]"] = 'expertises';
    $form["seo[urls][{$contactUrl->getId()}][pathLast]"] = 'write-us';
    $this->client->submit($form);

    self::assertResponseRedirects();
    self::assertSame('expertises', $this->urlOf($services)?->getPath());
    self::assertSame('expertises/write-us', $this->urlOf($contact)?->getPath());
    self::assertSame(['services => expertises', 'services/contact => expertises/write-us'], $this->redirections());
  }

  public function testAPathAlreadyUsedGetsASuffix(): void
  {
    $this->page('Alpha');
    $beta = $this->page('Beta');
    $betaUrl = $this->urlOf($beta);
    self::assertNotNull($betaUrl);
    $this->login('root');

    $crawler = $this->client->request('GET', self::PAGE);
    $form = $crawler->filter('form#austral-admin-form')->form();
    $form["seo[urls][{$betaUrl->getId()}][pathLast]"] = 'alpha';
    $this->client->submit($form);

    self::assertResponseRedirects();
    self::assertSame('alpha-2', $this->urlOf($beta)?->getPath());
  }

  /**
   * The URLs saved are the URLs sent (by id), not the page computed again: a row moved to another page since the page
   * was shown is still saved.
   */
  public function testTheUrlsSentAreSavedWhenThePagesMoved(): void
  {
    $pages = $this->pages(150);
    $this->login('root');

    $crawler = $this->client->request('GET', self::PAGE.'?page=2');
    $id = (string) $crawler->filter('[data-tab="titles"] [data-url-parameter]')->first()->attr('data-url-parameter');
    $form = $crawler->filter('form#austral-admin-form')->form();
    $form["seo[titles][{$id}][seoTitle]"] = 'Moved';
    // A page of the first page of URLs deleted: the first row of the second page goes to the first one
    $first = $this->doctrine()->find(Page::class, $pages[0]->getId());
    self::assertInstanceOf(Page::class, $first);
    $this->doctrine()->remove($first);
    $this->doctrine()->flush();
    $this->client->submit($form);

    self::assertResponseRedirects();
    self::assertStringContainsString('page=2', (string) $this->client->getResponse()->headers->get('Location'));
    $this->doctrine()->clear();
    self::assertSame('Moved', $this->doctrine()->find(UrlParameter::class, $id)?->getSeoTitle());
    self::assertSame(1, $this->countTitled());
  }

  /**
   * An id unknown, of another class or of another context, in the form sent: ignored, the rest saved.
   */
  public function testTheIdsOfOtherUrlsAreIgnored(): void
  {
    $about = $this->page('About');
    $newsUrl = $this->urlOf($this->news('Big news'));
    $aboutUrl = $this->urlOf($about);
    self::assertNotNull($newsUrl);
    self::assertNotNull($aboutUrl);
    $this->login('root');

    $crawler = $this->client->request('GET', self::PAGE);
    $values = $crawler->filter('form#austral-admin-form')->form()->getPhpValues();
    $values['seo']['titles'][$aboutUrl->getId()]['seoTitle'] = 'About us';
    $values['seo']['titles'][$newsUrl->getId()] = ['seoTitle' => 'Hacked', 'seoDescription' => ''];
    $values['seo']['titles']['00000000-0000-0000-0000-000000000000'] = ['seoTitle' => 'Unknown', 'seoDescription' => ''];
    $values['seo']['urls'][$newsUrl->getId()] = ['pathLast' => 'hacked'];
    $this->client->request('POST', self::PAGE, $values);

    self::assertResponseRedirects();
    self::assertSame('About us', $this->urlOf($about)?->getSeoTitle());
    $newsUrl = $this->doctrine()->find(UrlParameter::class, $newsUrl->getId());
    self::assertNull($newsUrl?->getSeoTitle());
    self::assertSame('big-news', $newsUrl->getPath());
    self::assertSame(1, $this->countTitled());
  }

  /**
   * At most 100 URLs loaded by a form sent: the first 100 ids sent.
   */
  public function testAtMostOneHundredUrlsAreSaved(): void
  {
    $pages = $this->pages(101);
    $this->login('root');

    $crawler = $this->client->request('GET', self::PAGE);
    $values = $crawler->filter('form#austral-admin-form')->form()->getPhpValues();
    $titles = [];
    foreach ($pages as $page)
    {
      $url = $this->urlOf($page);
      self::assertNotNull($url);
      $titles[$url->getId()] = ['seoTitle' => 'Title', 'seoDescription' => ''];
    }
    $values['seo']['titles'] = $titles;
    unset($values['seo']['urls']);
    $this->client->request('POST', self::PAGE, $values);

    self::assertResponseRedirects();
    self::assertSame(SeoOptimizationForm::PER_PAGE, $this->countTitled());
    self::assertNull($this->doctrine()->find(UrlParameter::class, (string) array_key_last($titles))?->getSeoTitle());
  }

  /**
   * Without the right to edit in the module of the URLs, the form is read only: no button, the fields disabled, a form
   * sent refused.
   */
  public function testThePageIsReadOnlyWithoutTheRightToEdit(): void
  {
    $about = $this->page('About');
    $this->grant('admin', ['ROLE_SEO', 'ROLE_SEO_URL']);
    $this->login('admin');

    $crawler = $this->client->request('GET', self::PAGE);

    self::assertResponseIsSuccessful();
    self::assertCount(0, $crawler->filter('button[name="_save"]'));
    // The fields of the URLs (seo[titles] and seo[urls]), not the CSRF token
    $fields = $crawler->filter('form#austral-admin-form [name^="seo[titles]"], form#austral-admin-form [name^="seo[urls]"]');
    self::assertSame(3, $fields->count());
    self::assertSame(3, $crawler->filter('form#austral-admin-form [name^="seo[titles]"][disabled], form#austral-admin-form [name^="seo[urls]"][disabled]')->count());

    $url = $this->urlOf($about);
    self::assertNotNull($url);
    $this->client->request('POST', self::PAGE, ['seo' => ['titles' => [$url->getId() => ['seoTitle' => 'Changed']]]]);

    self::assertResponseStatusCodeSame(403);
    self::assertNull($this->urlOf($about)?->getSeoTitle());
  }

  public function testThePageIsRefusedWithoutTheRoleOfTheModuleOfTheUrls(): void
  {
    $this->grant('admin', ['ROLE_SEO']);
    $this->login('admin');

    $this->client->request('GET', self::PAGE);

    self::assertResponseStatusCodeSame(403);
  }

  /**
   * A form with errors answers 422, with the rows of every tab (the previews of Google kept), nothing saved.
   */
  public function testAnInvalidFormAnswers422(): void
  {
    $about = $this->page('About');
    $this->page('Contact');
    $url = $this->urlOf($about);
    self::assertNotNull($url);
    $this->login('root');

    $crawler = $this->client->request('GET', self::PAGE);
    $form = $crawler->filter('form#austral-admin-form')->form();
    $form["seo[titles][{$url->getId()}][seoTitle]"] = str_repeat('x', 300);
    $crawler = $this->client->submit($form);

    self::assertResponseStatusCodeSame(422);
    self::assertCount(2, $crawler->filter('[data-tab="titles"] [data-url-parameter]'));
    self::assertCount(2, $crawler->filter('[data-tab="urls"] [data-url-parameter]'));
    self::assertCount(2, $crawler->filter('[data-tab="google"] [data-url-parameter]'));
    self::assertCount(1, $crawler->filter('button[name="_save"]'));
    self::assertNull($this->urlOf($about)?->getSeoTitle());
  }

  /**
   * A form whose values reach max_input_vars (PHP drops the values after the limit, the CSRF token among them): refused
   * with a message, nothing saved. The browser of the tests does not go through the parsing of PHP: the values are sent
   * as they are, as many as the limit of the PHP running the tests (no "-d max_input_vars" needed).
   */
  public function testAFormCutByMaxInputVarsIsRefused(): void
  {
    $about = $this->page('About');
    $values = $this->valuesWithTitle($about, 'Changed');
    $max = (int) \ini_get('max_input_vars');
    self::assertGreaterThan(0, $max);
    for ($index = 0; self::countValues($values) < $max; ++$index)
    {
      $values['seo']['titles']["filler-{$index}"] = ['seoTitle' => ''];
    }

    $this->client->request('POST', self::PAGE, $values);

    self::assertResponseRedirects();
    $crawler = $this->client->followRedirect();
    self::assertStringContainsString('max_input_vars', $crawler->filter('body')->text());
    self::assertNull($this->urlOf($about)?->getSeoTitle());
  }

  /**
   * One value less than max_input_vars (the values only are counted, not the arrays holding them): the form is
   * processed.
   */
  public function testAFormUnderMaxInputVarsIsProcessed(): void
  {
    $about = $this->page('About');
    $values = $this->valuesWithTitle($about, 'Changed');
    $max = (int) \ini_get('max_input_vars');
    for ($index = 0; self::countValues($values) < $max - 1; ++$index)
    {
      $values['seo']['titles']["filler-{$index}"] = ['seoTitle' => ''];
    }
    self::assertSame($max - 1, self::countValues($values));

    $this->client->request('POST', self::PAGE, $values);

    self::assertResponseRedirects();
    self::assertSame('Changed', $this->urlOf($about)?->getSeoTitle());
  }

  /**
   * The module of the URLs found by its Admin (UrlModuleLocator).
   */
  public function testTheModuleOfTheUrlsIsFound(): void
  {
    $locator = static::getContainer()->get(UrlModuleLocator::class);
    self::assertInstanceOf(UrlModuleLocator::class, $locator);

    self::assertSame('seo/url', $locator->find()?->getPath());
  }

  /**
   * The values of the form of the page (root logged in), with the title of the URL of a page changed.
   *
   * @return array<string, mixed>
   */
  private function valuesWithTitle(Page $page, string $title): array
  {
    $url = $this->urlOf($page);
    self::assertNotNull($url);
    $this->login('root');
    $crawler = $this->client->request('GET', self::PAGE);
    $values = $crawler->filter('form#austral-admin-form')->form()->getPhpValues();
    self::assertIsArray($values['seo'] ?? null);
    $values['seo']['titles'][$url->getId()]['seoTitle'] = $title;

    return $values;
  }

  /**
   * The number of values of a request, as PHP counts them for max_input_vars (the leaves, not the arrays).
   *
   * @param array<mixed> $values
   */
  private static function countValues(array $values): int
  {
    $count = 0;
    array_walk_recursive($values, static function () use (&$count): void {
      ++$count;
    });

    return $count;
  }

  /**
   * Pages saved in the database, named "Page 001", "Page 002"... (paths in the same order).
   *
   * @return list<Page>
   */
  private function pages(int $count): array
  {
    $pages = [];
    for ($index = 1; $index <= $count; ++$index)
    {
      $pages[] = $page = new Page(\sprintf('Page %03d', $index));
      $this->doctrine()->persist($page);
    }
    $this->doctrine()->flush();

    return $pages;
  }

  /**
   * A news saved in the database, with its URL.
   */
  private function news(string $title): News
  {
    $news = new News($title);
    $this->doctrine()->persist($news);
    $this->doctrine()->flush();

    return $news;
  }

  /**
   * A URL of a class without admin module (an object of another application), saved in the database.
   */
  private function orphanUrl(string $path): UrlParameter
  {
    $url = new UrlParameter();
    $url->setObjectClass(self::ORPHAN_CLASS)->setObjectId("{$path}-1")->setLanguage('en')->setPath($path)->setPathLast($path)->setName(ucfirst($path));
    $this->doctrine()->persist($url);
    $this->doctrine()->flush();

    return $url;
  }

  /**
   * The redirections, "source => destination", sorted.
   *
   * @return list<string>
   */
  private function redirections(): array
  {
    $this->doctrine()->clear();
    $redirections = array_map(
      static fn (Redirection $redirection): string => "{$redirection->getUrlSource()} => {$redirection->getUrlDestination()}",
      $this->doctrine()->getRepository(Redirection::class)->findAll(),
    );
    sort($redirections);

    return $redirections;
  }

  /**
   * The number of URLs with a browser title.
   */
  private function countTitled(): int
  {
    $this->doctrine()->clear();

    return \count(array_filter(
      $this->doctrine()->getRepository(UrlParameter::class)->findAll(),
      static fn (UrlParameter $url): bool => null !== $url->getSeoTitle() && '' !== $url->getSeoTitle(),
    ));
  }

  /**
   * Roles given to a user, by a group.
   *
   * @param list<string> $roles
   */
  private function grant(string $username, array $roles): void
  {
    $user = $this->doctrine()->getRepository(User::class)->findOneBy(['username' => $username]);
    self::assertInstanceOf(User::class, $user);
    $group = new Group();
    $group->setName(implode(' ', $roles))->setKeyname(strtolower(implode('-', $roles)));
    foreach ($roles as $name)
    {
      $role = new Role();
      $role->setRole($name)->setName($name);
      $this->doctrine()->persist($role);
      $group->addRole($role);
    }
    $this->doctrine()->persist($group);
    $user->addGroup($group);
    $this->doctrine()->flush();
  }
}

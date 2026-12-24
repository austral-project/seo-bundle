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

use Austral\Contracts\Enum\PublicationStatus;
use Austral\SeoBundle\Bridge\Admin\UrlParameterAdmin;
use Austral\SeoBundle\Entity\Interfaces\PasswordListInterface;
use Austral\SeoBundle\Enum\UrlAccess;
use Austral\SeoBundle\Tests\Fixtures\Admin\AdminUrlContextProvider;
use Austral\SeoBundle\Tests\Fixtures\Admin\Entity\Group;
use Austral\SeoBundle\Tests\Fixtures\Admin\Entity\Role;
use Austral\SeoBundle\Tests\Fixtures\Admin\Entity\User;
use Austral\SeoBundle\Tests\Fixtures\Entity\Page;
use Austral\SeoBundle\Tests\Fixtures\Entity\PasswordList;
use Austral\SeoBundle\Tests\Fixtures\Entity\Redirection;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;

/**
 * The modules of the bridge (URLs, redirections, password lists), the SEO of the form of an object with a URL and the
 * block of the dashboard, in the admin of the test application.
 */
final class SeoModulesTest extends AdminWebTestCase
{
  public function testTheModuleOfTheUrlsShowsTheTreeOfTheUrls(): void
  {
    $products = $this->page('Products');
    $this->page('Shoes', $products);
    $this->login('root');

    $crawler = $this->client->request('GET', '/austral-admin/seo/url');

    self::assertResponseIsSuccessful();
    $content = $crawler->filter('body')->text();
    self::assertStringContainsString('Products', $content);
  }

  public function testTheLastSegmentOfAUrlChangedInItsModule(): void
  {
    $page = $this->page('Products');
    $url = $this->urlOf($page);
    self::assertNotNull($url);
    $this->login('root');

    $crawler = $this->client->request('GET', "/austral-admin/seo/url/{$url->getId()}/edit");
    self::assertResponseIsSuccessful();
    $form = $crawler->filter('form[name="form"]')->form();
    $form['form[pathLast]'] = 'Catalog';
    $form['form[seoTitle]'] = 'Our products';
    $this->client->submit($form);

    self::assertResponseRedirects();
    $url = $this->urlOf($page);
    self::assertSame('catalog', $url?->getPath());
    self::assertSame('Our products', $url->getSeoTitle());
    $redirection = $this->doctrine()->getRepository(Redirection::class)->findOneBy(['urlSource' => 'products']);
    self::assertInstanceOf(Redirection::class, $redirection);
    self::assertSame('catalog', $redirection->getUrlDestination());
    self::assertTrue($redirection->getIsActive());
  }

  public function testTheModuleOfTheUrlsShowsTheSubPages(): void
  {
    $products = $this->page('Products');
    $this->page('Shoes', $products);
    $this->login('root');

    $crawler = $this->client->request('GET', '/austral-admin/seo/url');

    self::assertResponseIsSuccessful();
    self::assertStringContainsString('Shoes', $crawler->filter('body')->text());
  }

  /**
   * The protection of a URL chosen in its module: the access and the password lists.
   */
  public function testAUrlIsProtectedInItsModule(): void
  {
    $page = $this->page('Private');
    $list = new PasswordList();
    $list->setName('Customers');
    $this->doctrine()->persist($list);
    $this->doctrine()->flush();
    $url = $this->urlOf($page);
    self::assertNotNull($url);
    $this->login('root');

    $crawler = $this->client->request('GET', "/austral-admin/seo/url/{$url->getId()}/edit");
    self::assertResponseIsSuccessful();
    $form = $crawler->filter('form[name="form"]')->form();
    // The choices of the access by position: public, protected
    $form['form[access]'] = '1';
    $form['form[passwordLists]'] = [$list->getId()];
    $this->client->submit($form);

    self::assertResponseRedirects();
    $url = $this->urlOf($page);
    self::assertSame(UrlAccess::Protected, $url?->getAccess());
    self::assertSame([$list->getId()], array_map(static fn (PasswordListInterface $passwordList): string => $passwordList->getId(), $url->getPasswordLists()->toArray()));
  }

  /**
   * The list of the objects with a URL shows the status of their URL, and can be filtered by it.
   */
  public function testTheListOfTheObjectsShowsTheStatusOfTheirUrl(): void
  {
    $this->page('About');
    $draft = $this->page('Draft page');
    $url = $this->urlOf($draft);
    self::assertNotNull($url);
    $url->setStatus(PublicationStatus::Draft);
    $this->doctrine()->flush();
    $this->login('root');

    $crawler = $this->client->request('GET', '/austral-admin/pages');

    self::assertResponseIsSuccessful();
    $list = $crawler->filter('tbody')->text();
    self::assertStringContainsString('Published', $list);
    self::assertStringContainsString('Draft', $list);
  }

  /**
   * The status of the URL is changed in the list of the objects (as in 3.1), through the module of the URLs, then
   * back to this list (not to the list of the URLs).
   */
  public function testTheStatusOfTheUrlIsChangedInTheListOfTheObjects(): void
  {
    $page = $this->page('About');
    $url = $this->urlOf($page);
    self::assertNotNull($url);
    $this->login('root');

    $crawler = $this->client->request('GET', '/austral-admin/pages');
    self::assertResponseIsSuccessful();
    self::assertCount(1, $crawler->filter('th.austral-list-header--urlStatus_default_en'), 'A column by context.');
    $cell = $crawler->filter("#list-pages-urlStatus_default_en-{$page->getId()}");
    self::assertStringContainsString('Published', $cell->text());
    $form = $cell->filter("form[action^=\"/austral-admin/seo/url/{$url->getId()}/toggle/status?value=draft&\"]");
    self::assertCount(1, $form, 'The toggle of the module of the URLs.');
    $unpublish = $cell->filter("form[action^=\"/austral-admin/seo/url/{$url->getId()}/toggle/status?value=unpublished&\"] button[type=\"button\"][data-confirm]");
    self::assertCount(1, $unpublish, 'Unpublishing a URL asks for a confirmation first (statusChoices(): confirm).');
    $this->client->submit($form->form());

    self::assertResponseRedirects('/austral-admin/pages', null, 'Back to the list of the pages.');
    self::assertSame(PublicationStatus::Draft, $this->urlOf($page)?->getStatus());
  }

  /**
   * Without the right to change the URLs (TOGGLE of the module seo/url), the status is shown only.
   */
  public function testTheStatusIsReadOnlyWithoutTheRightOfTheModuleOfTheUrls(): void
  {
    $page = $this->page('About');
    $this->grant('admin', ['ROLE_PAGES', 'ROLE_PAGES_EDIT']);
    $this->login('admin');

    $crawler = $this->client->request('GET', '/austral-admin/pages');

    self::assertResponseIsSuccessful();
    $cell = $crawler->filter("#list-pages-urlStatus_default_en-{$page->getId()}");
    self::assertStringContainsString('Published', $cell->text());
    self::assertCount(0, $cell->filter('form'));
  }

  /**
   * The protected URLs in the list of the objects: a lock and the context.
   */
  public function testTheAccessOfTheUrlInTheListOfTheObjects(): void
  {
    $private = $this->page('Private');
    $public = $this->page('Public');
    $url = $this->urlOf($private);
    self::assertNotNull($url);
    $url->setAccess(UrlAccess::Protected);
    $this->doctrine()->flush();
    $this->login('root');

    $crawler = $this->client->request('GET', '/austral-admin/pages');

    self::assertCount(1, $crawler->filter('th.austral-list-header--urlAccess'));
    $privateCell = $crawler->filter("#list-pages-urlAccess-{$private->getId()}");
    self::assertCount(1, $privateCell->filter('svg'));
    self::assertStringContainsString('EN', $privateCell->text());
    self::assertSame('', trim($crawler->filter("#list-pages-urlAccess-{$public->getId()}")->text()));
  }

  public function testTheFormOfAnObjectHasItsSeo(): void
  {
    $this->login('root');

    $crawler = $this->client->request('GET', '/austral-admin/pages/new');
    self::assertResponseIsSuccessful();
    $form = $crawler->filter('form[name="form"]')->form();
    $fields = array_keys($form->all());
    self::assertContains('form[urlParameters][0][pathLast]', $fields);
    self::assertContains('form[urlParameters][0][seoTitle]', $fields);
    self::assertContains('form[urlParameterStatus]', $fields);

    $form['form[name]'] = 'Contact';
    $form['form[urlParameters][0][pathLast]'] = 'contact-us';
    $form['form[urlParameters][0][seoTitle]'] = 'Contact us';
    // The choices of the statuses by position: unpublished, draft, published
    $form['form[urlParameterStatus]'] = '1';
    $this->client->submit($form);

    self::assertResponseRedirects();
    $page = $this->doctrine()->getRepository(Page::class)->findOneBy(['name' => 'Contact']);
    self::assertNotNull($page);
    $url = $this->urlOf($page);
    self::assertSame('contact-us', $url?->getPath());
    self::assertSame('Contact us', $url->getSeoTitle());
    self::assertSame(PublicationStatus::Draft, $url->getStatus());
  }

  /**
   * A parent refused by the provider of the contexts: an error of the form, nothing saved (the exception of the
   * generator stays a safeguard).
   */
  public function testAParentRefusedIsAnErrorOfTheForm(): void
  {
    $locked = $this->page(AdminUrlContextProvider::LOCKED_PARENT);
    $this->login('root');

    $crawler = $this->client->request('GET', '/austral-admin/pages/new');
    $form = $crawler->filter('form[name="form"]')->form();
    $form['form[name]'] = 'Child';
    $form['form[parent]'] = $locked->getId();
    $crawler = $this->client->submit($form);

    self::assertResponseStatusCodeSame(422);
    self::assertStringContainsString('An element of every domain only belongs to a page of every domain.', $crawler->filter('body')->text());
    self::assertNull($this->doctrine()->getRepository(Page::class)->findOneBy(['name' => 'Child']));
  }

  public function testAnAllowedParentGivesItsPath(): void
  {
    $parent = $this->page('Products');
    $this->login('root');

    $crawler = $this->client->request('GET', '/austral-admin/pages/new');
    $form = $crawler->filter('form[name="form"]')->form();
    $form['form[name]'] = 'Shoes';
    $form['form[parent]'] = $parent->getId();
    $this->client->submit($form);

    self::assertResponseRedirects();
    $page = $this->doctrine()->getRepository(Page::class)->findOneBy(['name' => 'Shoes']);
    self::assertNotNull($page);
    self::assertSame('products/shoes', $this->urlOf($page)?->getPath());
  }

  /**
   * The protection of a URL is changed with the role ROLE_SEO_PROTECTION (or root) only: read only otherwise.
   */
  public function testTheProtectionIsChangedWithItsRoleOnly(): void
  {
    $page = $this->page('Private');
    $this->grant('admin', ['ROLE_PAGES', 'ROLE_PAGES_EDIT']);
    $this->login('admin');

    $crawler = $this->client->request('GET', "/austral-admin/pages/{$page->getId()}/edit");
    self::assertResponseIsSuccessful();
    self::assertGreaterThan(0, $crawler->filter('[name="form[urlParameters][0][access]"]')->count(), 'The state of the protection is shown.');
    self::assertCount(0, $crawler->filter('[name="form[urlParameters][0][access]"]:not([disabled])'), 'Read only.');

    $form = $crawler->filter('form[name="form"]')->form();
    $values = $form->getPhpValues();
    // A value forced in the request of a disabled field is ignored by the form
    $values['form']['urlParameters'][0]['access'] = '1';
    $this->client->request('POST', (string) $form->getUri(), $values);
    self::assertResponseRedirects();
    self::assertSame(UrlAccess::Public, $this->urlOf($page)?->getAccess());

    $this->grant('admin', ['ROLE_SEO_PROTECTION']);
    // The roles of the user are read when they log in
    $this->login('admin');
    $crawler = $this->client->request('GET', "/austral-admin/pages/{$page->getId()}/edit");
    self::assertGreaterThan(0, $crawler->filter('[name="form[urlParameters][0][access]"]:not([disabled])')->count(), 'Changed with the role.');
  }

  /**
   * A search in the module of the URLs: a flat list, the sub-pages found at their level.
   */
  public function testASearchInTheModuleOfTheUrlsIsAFlatList(): void
  {
    $products = $this->page('Products');
    $this->page('Running shoes', $products);
    $this->login('root');

    $crawler = $this->client->request('GET', '/austral-admin/seo/url');
    $search = $crawler->filter('input[name$="[search]"]');
    self::assertGreaterThan(0, $search->count(), 'The search of the list.');
    $name = (string) $search->first()->attr('name');
    parse_str($name.'=running', $query);
    self::assertArrayHasKey(UrlParameterAdmin::FILTER_PARAMETER, $query);

    $crawler = $this->client->request('GET', '/austral-admin/seo/url?'.http_build_query($query));

    self::assertResponseIsSuccessful();
    $list = $crawler->filter('tbody')->text();
    self::assertStringContainsString('Running shoes', $list);
    self::assertStringNotContainsString('Products', $list);
  }

  public function testCreateARedirection(): void
  {
    $this->login('root');

    $crawler = $this->client->request('GET', '/austral-admin/seo/redirection/new');
    self::assertResponseIsSuccessful();
    $form = $crawler->filter('form[name="form"]')->form();
    $form['form[urlSource]'] = '/old-page/';
    $form['form[urlDestination]'] = 'https://www.partner.test/page';
    $this->client->submit($form);

    self::assertResponseRedirects();
    $redirection = $this->doctrine()->getRepository(Redirection::class)->findOneBy(['urlSource' => 'old-page']);
    self::assertInstanceOf(Redirection::class, $redirection);
    self::assertSame('https://www.partner.test/page', $redirection->getUrlDestination());
    self::assertSame('en', $redirection->getLanguage());
  }

  /**
   * A destination that is neither a path of the site nor an http / https URL is refused.
   */
  public function testAnUnsafeDestinationIsRefused(): void
  {
    $this->login('root');

    $crawler = $this->client->request('GET', '/austral-admin/seo/redirection/new');
    $form = $crawler->filter('form[name="form"]')->form();
    $form['form[urlSource]'] = 'old-page';
    $form['form[urlDestination]'] = '//evil.test/page';
    $this->client->submit($form);

    self::assertResponseStatusCodeSame(422);
    self::assertNull($this->doctrine()->getRepository(Redirection::class)->findOneBy(['urlSource' => 'old-page']));
  }

  /**
   * AllowedDomain: an absolute destination to a host that is not allowed is refused (no open redirection).
   */
  public function testARedirectionToAnotherHostIsRefused(): void
  {
    $this->login('root');

    $crawler = $this->client->request('GET', '/austral-admin/seo/redirection/new');
    $form = $crawler->filter('form[name="form"]')->form();
    $form['form[urlSource]'] = 'old-page';
    $form['form[urlDestination]'] = 'https://evil.test/page';
    $this->client->submit($form);

    self::assertResponseStatusCodeSame(422);
    self::assertNull($this->doctrine()->getRepository(Redirection::class)->findOneBy(['urlSource' => 'old-page']));
  }

  public function testTheModuleOfThePasswordLists(): void
  {
    $this->login('root');

    $crawler = $this->client->request('GET', '/austral-admin/seo/password-list/new');
    self::assertResponseIsSuccessful();
    $form = $crawler->filter('form[name="form"]')->form();
    $form['form[name]'] = 'Customers';
    $this->client->submit($form);

    self::assertResponseRedirects();
    $list = $this->doctrine()->getRepository(PasswordList::class)->findOneBy(['name' => 'Customers']);
    self::assertInstanceOf(PasswordList::class, $list);
  }

  /**
   * The block of the dashboard uses a message of the domain austral+intl-icu: the tiles of the numbers of URLs, links
   * to the module of the URLs for a user who can list it.
   */
  #[RequiresPhpExtension('intl')]
  public function testTheDashboardCountsTheUrls(): void
  {
    $this->page('About');
    $this->page('Contact');
    $this->login('root');

    $crawler = $this->client->request('GET', '/austral-admin/');

    self::assertResponseIsSuccessful();
    $published = $crawler->filter('.tile--urls-published');
    self::assertSame('2', $published->filter('.tile-value')->text(), 'The value above the title, as in 3.1.');
    self::assertStringContainsString('Urls', $published->filter('.tile-title')->text());
    self::assertSame('/austral-admin/seo/url', $published->filter('a.tile-link')->attr('href'), 'A link to the module of the URLs.');
    self::assertSame('0', $crawler->filter('.tile--urls-draft .tile-value')->text());
    self::assertCount(2, $crawler->filter('.austral-admin-dashboard-block--tiles .tile--urls-published, .austral-admin-dashboard-block--tiles .tile--urls-draft'), 'In the tiles of the admin.');
    $statuses = $crawler->filter('.austral-admin-dashboard-block--statuses .details-item')->each(static fn ($item): string => $item->filter('.details-label-value')->text().' '.$item->filter('.status-area')->text());
    self::assertSame(['Index Yes', 'Follow Yes', 'Sitemap Yes', 'HTTPS No'], $statuses, 'The statuses of the context, then the one of the admin.');

    // A user who cannot list the URLs: tiles of information
    $this->grant('admin', ['ROLE_ADMIN_ACCESS']);
    $this->login('admin');
    $crawler = $this->client->request('GET', '/austral-admin/');
    self::assertResponseIsSuccessful();
    self::assertSame('2', $crawler->filter('.tile--urls-published .tile-value')->text());
    self::assertCount(0, $crawler->filter('.tile--urls-published a'));
    self::assertCount(1, $crawler->filter('.tile--urls-published div.tile-info'));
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

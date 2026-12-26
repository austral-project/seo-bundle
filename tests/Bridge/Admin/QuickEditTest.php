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

use Austral\AdminBundle\Event\AdminEvents;
use Austral\AdminBundle\Event\FormAdminEvent;
use Austral\Contracts\Enum\PublicationStatus;
use Austral\FormBundle\Field\TextField;
use Austral\SeoBundle\Enum\UrlAccess;
use Austral\SeoBundle\Routing\UrlResolver;
use Austral\SeoBundle\Tests\Fixtures\Admin\Entity\Group;
use Austral\SeoBundle\Tests\Fixtures\Admin\Entity\Role;
use Austral\SeoBundle\Tests\Fixtures\Admin\Entity\User;
use Austral\SeoBundle\Tests\Fixtures\Entity\Page;
use Austral\SeoBundle\Tests\Fixtures\Entity\UrlParameter;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Twig\Environment;

/**
 * The SEO of the URL displayed in the quick edit of its object, opened from the website (component Austral:QuickEdit of
 * admin-bundle). In French and English: the objects have two URLs.
 */
final class QuickEditTest extends AdminWebTestCase
{
  /**
   * Prefix of the names of the fields of the URL.
   */
  private const string URL_FIELDS = 'quick_edit[urlParameters][0]';

  /**
   * @var list<string>
   */
  protected static array $languages = ['fr', 'en'];

  /**
   * testTheButtonOpensTheFormOfTheUrlDisplayed
   *
   * @return void
   */
  public function testTheButtonOpensTheFormOfTheUrlDisplayed(): void
  {
    $url = $this->savedUrl($this->page('Services'), 'fr');

    self::assertSame($this->formUrl($url), $this->frame($url));
    self::assertNull($this->frame(null), 'A page without URL.');
  }

  /**
   * testTheFormHasTheMainFieldsOfTheUrlDisplayedOnly
   *
   * @return void
   */
  public function testTheFormHasTheMainFieldsOfTheUrlDisplayedOnly(): void
  {
    $page = $this->page('Services');
    $url = $this->savedUrl($page, 'fr');
    $url->setSeoTitle('Nos services');
    $this->doctrine()->flush();
    $this->login('root');

    $crawler = $this->client->request('GET', $this->formUrl($url));

    self::assertResponseIsSuccessful();
    self::assertSame('Nos services', $crawler->filter('[name="'.self::URL_FIELDS.'[seoTitle]"]')->attr('value'));
    self::assertCount(0, $crawler->filter('[name^="quick_edit[urlParameters][1]"]'), 'The URL of the other language.');
    $names = $crawler->filter('form [name^="'.self::URL_FIELDS.'"]')->each(static fn (Crawler $field): string => explode('[', substr((string) $field->attr('name'), \strlen(self::URL_FIELDS) + 1))[0]);
    self::assertEqualsCanonicalizing(['status]', 'seoTitle]', 'seoDescription]', 'isIndex]', 'isFollow]', 'access]', 'passwordLists]'], array_values(array_unique($names)));
  }

  /**
   * testTheSaveChangesTheUrlDisplayedOnly
   *
   * @return void
   */
  public function testTheSaveChangesTheUrlDisplayedOnly(): void
  {
    $page = $this->page('Services');
    $url = $this->savedUrl($page, 'fr');
    $url->setSeoCanonical('https://www.partner.test/services');
    $this->doctrine()->flush();
    $path = $url->getPath();
    $this->login('root');
    $form = $this->client->request('GET', $this->formUrl($url))->filter('form')->form();
    $isIndex = $this->choice($form, self::URL_FIELDS.'[isIndex]');
    $isIndex->untick();

    $crawler = $this->client->submit($form, [
      self::URL_FIELDS.'[seoTitle]' => 'Nouveau titre',
      self::URL_FIELDS.'[seoDescription]' => 'Nouvelle description',
      self::URL_FIELDS.'[status]' => '2',
      self::URL_FIELDS.'[access]' => '1',
    ]);

    self::assertResponseIsSuccessful();
    self::assertCount(1, $crawler->filter('[data-quick-edit-saved]'));
    $saved = $this->savedUrl($page, 'fr');
    self::assertSame('Nouveau titre', $saved->getSeoTitle());
    self::assertSame('Nouvelle description', $saved->getSeoDescription());
    self::assertSame(PublicationStatus::Published, $saved->getStatus());
    self::assertSame(UrlAccess::Protected, $saved->getAccess());
    self::assertFalse($saved->getIsIndex());
    self::assertSame($path, $saved->getPath());
    self::assertSame('https://www.partner.test/services', $saved->getSeoCanonical());
    $other = $this->savedUrl($page, 'en');
    self::assertNull($other->getSeoTitle());
    self::assertTrue($other->getIsIndex());
  }

  /**
   * testTheProtectionNeedsItsRole
   * Without ROLE_SEO_PROTECTION, the protection is shown read only: a value sent is ignored.
   *
   * @param list<string> $roles
   * @param bool         $granted
   *
   * @return void
   */
  #[DataProvider('protectionRoles')]
  public function testTheProtectionNeedsItsRole(array $roles, bool $granted): void
  {
    $page = $this->page('Services');
    $this->grant('admin', ['ROLE_PAGES', 'ROLE_PAGES_EDIT', ...$roles]);
    $url = $this->savedUrl($page, 'fr');
    $this->login('admin');
    $crawler = $this->client->request('GET', $this->formUrl($url));
    self::assertResponseIsSuccessful();
    self::assertSame($granted, 0 === $crawler->filter('[name^="'.self::URL_FIELDS.'[access]"][disabled]')->count());
    $values = $crawler->filter('form')->form()->getPhpValues();
    $values['quick_edit']['urlParameters'][0]['access'] = '1';

    $this->client->request('POST', $this->formUrl($url), $values);

    self::assertResponseIsSuccessful();
    self::assertSame($granted ? UrlAccess::Protected : UrlAccess::Public, $this->savedUrl($page, 'fr')->getAccess());
  }

  /**
   * protectionRoles
   *
   * @return iterable<string, array{list<string>, bool}>
   */
  public static function protectionRoles(): iterable
  {
    yield 'without the role' => [[], false];
    yield 'with the role' => [['ROLE_SEO_PROTECTION'], true];
  }

  /**
   * testTheUrlOfAnotherObjectIsNotShown
   *
   * @return void
   */
  public function testTheUrlOfAnotherObjectIsNotShown(): void
  {
    $page = $this->page('Services');
    $other = $this->savedUrl($this->page('Contact'), 'fr');
    $dispatcher = static::getContainer()->get('event_dispatcher');
    self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
    // Another field, to have a form without SEO
    $dispatcher->addListener(AdminEvents::FORM_QUICK_CONFIGURE, static function (FormAdminEvent $event): void {
      $event->getMapper()->add(TextField::create('name'));
    });
    $this->login('root');

    foreach (['', '?url=', '?url=unknown', '?url[]=unknown', '?url='.$other->getId()] as $query)
    {
      $crawler = $this->client->request('GET', "/austral-admin/pages/{$page->getId()}/quick-edit{$query}");

      self::assertResponseIsSuccessful();
      self::assertCount(1, $crawler->filter('[name="quick_edit[name]"]'), $query);
      self::assertCount(0, $crawler->filter('[name^="quick_edit[urlParameters]"]'), $query);
    }
  }

  /**
   * frame
   * The URL of the form given by the button of a page of the website, for the user "root".
   *
   * @param UrlParameter|null $url URL displayed
   *
   * @return string|null Null without button
   */
  private function frame(?UrlParameter $url): ?string
  {
    $container = static::getContainer();
    $request = Request::create('/services');
    $request->setSession(new Session(new MockArraySessionStorage()));
    if (null !== $url)
    {
      $request->attributes->set(UrlResolver::REQUEST_ATTRIBUTE, $url);
    }
    $user = $this->doctrine()->getRepository(User::class)->findOneBy(['username' => 'root']);
    self::assertInstanceOf(User::class, $user);
    $tokenStorage = $container->get('security.token_storage');
    self::assertInstanceOf(TokenStorageInterface::class, $tokenStorage);
    $requestStack = $container->get('request_stack');
    self::assertInstanceOf(RequestStack::class, $requestStack);
    $twig = $container->get('twig');
    self::assertInstanceOf(Environment::class, $twig);
    $tokenStorage->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));
    $requestStack->push($request);
    try
    {
      $frame = new Crawler($twig->createTemplate('<div><twig:Austral:QuickEdit/></div>')->render())->filter('[data-austral-quick-edit-frame]');

      return $frame->count() > 0 ? $frame->attr('data-austral-quick-edit-frame') : null;
    }
    finally
    {
      $requestStack->pop();
      $tokenStorage->setToken(null);
    }
  }

  /**
   * formUrl
   *
   * @param UrlParameter $url
   *
   * @return string
   */
  private function formUrl(UrlParameter $url): string
  {
    return "/austral-admin/pages/{$url->getObjectId()}/quick-edit?url={$url->getId()}";
  }

  /**
   * savedUrl
   *
   * @param Page   $page
   * @param string $language
   *
   * @return UrlParameter
   */
  private function savedUrl(Page $page, string $language): UrlParameter
  {
    $url = $this->urlOf($page, $language);
    self::assertNotNull($url);

    return $url;
  }

  /**
   * grant
   * A group with these roles, given to a user.
   *
   * @param string       $username
   * @param list<string> $roles
   *
   * @return void
   */
  private function grant(string $username, array $roles): void
  {
    $user = $this->doctrine()->getRepository(User::class)->findOneBy(['username' => $username]);
    self::assertInstanceOf(User::class, $user);
    $group = new Group();
    $group->setName('Quick edit')->setKeyname('quick-edit');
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

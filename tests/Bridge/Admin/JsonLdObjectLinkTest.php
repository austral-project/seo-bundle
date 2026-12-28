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

use Austral\FormBundle\Mapper\FormMapper;
use Austral\SeoBundle\Bridge\Admin\Filter\JsonLdObjectFilter;
use Austral\SeoBundle\Bridge\Admin\JsonLdMappingAdmin;
use Austral\SeoBundle\Bridge\Admin\JsonLdObjectLink;
use Austral\SeoBundle\Bridge\Admin\Listener\FormListener;
use Austral\SeoBundle\Enum\JsonLdMappingTarget;
use Austral\SeoBundle\Tests\Fixtures\Admin\Entity\Group;
use Austral\SeoBundle\Tests\Fixtures\Admin\Entity\Role;
use Austral\SeoBundle\Tests\Fixtures\Admin\Entity\User;
use Austral\SeoBundle\Tests\Fixtures\Entity\JsonLdMapping;
use Austral\SeoBundle\Tests\Fixtures\Entity\JsonLdMappingObject;
use Austral\SeoBundle\Tests\Fixtures\Entity\Page;
use Austral\SeoBundle\Tests\Fixtures\Entity\UrlParameter;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/**
 * Nothing of the structured data is set in the form of an object (site in en and fr): one fieldset "Structured data"
 * in the column on the right, once for the page (not once by URL), with the number of types enabled for the page
 * (enabled on at least one of its URLs, after the priorities: the site, every page of its type, the pages chosen that
 * include it, its URLs) and a link to the list of the module filtered on the page; shown with the right "list" of the
 * module only, never on a new object. The list filtered on a page (JsonLdObjectFilter): the mappings that apply to it
 * (the site, every page of its type, the pages chosen that include it, its URLs), every domain, never the pages chosen
 * of another page, the URLs of another page nor the defaults #[JsonLd]; an unknown value is ignored.
 */
#[CoversClass(JsonLdObjectLink::class)]
#[CoversClass(JsonLdObjectFilter::class)]
#[CoversClass(JsonLdMappingAdmin::class)]
#[CoversClass(FormListener::class)]
final class JsonLdObjectLinkTest extends AdminWebTestCase
{
  /**
   * The column on the right of a form: ".fields-right" in the layout of the admin, the class of the fieldsets placed
   * there (Fieldset::POSITION_RIGHT) in the admin-bundle of the tests, which has no such wrapper.
   */
  private const string RIGHT_COLUMN = ':is(.fields-right, .fieldset-position-right)';

  /**
   * {@inheritDoc}
   */
  protected static array $languages = ['en', 'fr'];

  /**
   * The form of a page in two languages: the fieldset "Structured data" once, in the column on the right, with the
   * number of types enabled for the page (the site gives Organization, the type of page Article and Event, the pages
   * chosen disable Article and add a FAQPage, the French URL adds a WebPage) and the button to the list filtered on
   * the page; no field of structured data, the form saved changes no mapping; the link leads to the mappings that
   * apply to the page.
   */
  public function testTheLinkInTheFormOfAnObject(): void
  {
    $page = $this->page('Pricing');
    $this->page('Contact');
    $this->mapping('organization', null);
    $this->mapping('article', Page::class);
    $this->mapping('event', Page::class);
    $this->mapping('article', Page::class, false, $page->getId());
    $this->mapping('faq_page', Page::class, true, $page->getId());
    $this->mapping('web_page', Page::class, true, null, $this->urlOf($page, 'fr'));
    $this->login('root');

    $crawler = $this->client->request('GET', "/austral-admin/pages/{$page->getId()}/edit");
    self::assertResponseIsSuccessful();
    $block = $crawler->filter('.field-row-json-ld-object-link');
    self::assertCount(1, $block, 'Once for the page, not once by URL (en, fr).');
    self::assertCount(1, $crawler->filter(self::RIGHT_COLUMN.' .field-row-json-ld-object-link'), 'In the column on the right.');
    $fieldset = $crawler->filter('fieldset.fieldset-'.JsonLdObjectLink::FIELDSET);
    self::assertCount(1, $fieldset, 'Its own fieldset.');
    self::assertStringContainsString('fieldset-position-right', (string) $fieldset->attr('class'));
    self::assertSame('Structured data', trim($fieldset->filter('.fieldset-title')->text()), 'The title of the fieldset.');
    self::assertCount(0, $crawler->filter('.fieldset-seoParameters .field-row-json-ld-object-link'), 'Not in the fieldset SEO of the URLs.');
    self::assertSame('Types of structured data enabled for this page: 4', trim($block->filter('.text-area')->text()), 'Organization (site), Event (type), FAQPage (pages chosen), WebPage (French URL); Article disabled on the pages chosen.');
    $link = $block->filter('a');
    self::assertCount(1, $link);
    self::assertStringContainsString('Manage the structured data', $link->text());
    $href = (string) $link->attr('href');
    self::assertStringStartsWith('/austral-admin/seo/json-ld?', $href);
    self::assertStringContainsString(rawurlencode('filters[default][jsonLdObject]').'='.rawurlencode(Page::class.'#'.$page->getId()), $href);

    $form = $crawler->filter('form[name="form"]')->form();
    self::assertSame([], array_values(array_filter(array_keys($form->all()), static fn (string $name): bool => str_contains($name, 'jsonLd'))), 'No field of structured data.');
    $before = $this->snapshot();
    $this->client->submit($form);
    self::assertResponseRedirects();
    self::assertSame($before, $this->snapshot(), 'The form of the page changes no mapping.');

    $crawler = $this->client->request('GET', $href);
    self::assertResponseIsSuccessful();
    $rows = $this->rows($crawler);
    self::assertCount(6, $rows, 'The site, the 2 mappings of the type, the 2 of the pages chosen and the one of its French URL: '.implode(' | ', $rows));

    // The French translations of the block
    $translator = static::getContainer()->get('translator');
    self::assertSame('Données structurées', $translator->trans('fieldset.jsonLd', [], 'austral', 'fr'));
    self::assertSame('Types de données structurées activés pour cette page : 3', $translator->trans('json_ld.objectLink.count', ['%count%' => 3], 'austral', 'fr'));
    self::assertSame('Gérer les données structurées', $translator->trans('json_ld.objectLink.button', [], 'austral', 'fr'));
  }

  /**
   * The number follows the mappings of the page: a type disabled on the type of page and enabled on the pages chosen
   * is counted, a type of a disabled mapping of the type of page is not, a type of the site is; the defaults
   * #[JsonLd] of a class are counted by MappingResolver::resolveObjectPage() (MappingResolverTest).
   */
  public function testTheNumberFollowsTheMappingsOfTheObject(): void
  {
    $page = $this->page('Pricing');
    $this->login('root');
    $count = function () use ($page): string {
      $crawler = $this->client->request('GET', "/austral-admin/pages/{$page->getId()}/edit");
      self::assertResponseIsSuccessful();

      return trim($crawler->filter('.field-row-json-ld-object-link .text-area')->text());
    };

    self::assertSame('Types of structured data enabled for this page: 0', $count(), 'No mapping: the link anyway.');
    $this->mapping('event', Page::class, false);
    self::assertSame('Types of structured data enabled for this page: 0', $count(), 'Disabled on the type of page.');
    $this->mapping('event', Page::class, true, $page->getId());
    self::assertSame('Types of structured data enabled for this page: 1', $count(), 'Enabled on the pages chosen.');
    $this->mapping('website', null);
    self::assertSame('Types of structured data enabled for this page: 2', $count(), 'The site.');
  }

  /**
   * The number of types of a page, computed by the link itself (the form of an object is tested above): the types
   * enabled on at least one of its URLs after the priorities: the site, every page of its type, the pages chosen that
   * include it (all its URLs), a URL (one language); a URL to choose, the pages chosen of another page and a type
   * disabled on every URL are not counted.
   */
  public function testTheNumberOfTypesOfAPage(): void
  {
    $page = $this->page('Pricing');
    $other = $this->page('Contact');
    $this->mapping('website', null);
    $this->mapping('article', Page::class);
    $this->mapping('event', Page::class, false);
    $this->mapping('article', Page::class, false, $page->getId());
    $this->mapping('faq_page', Page::class, true, $other->getId());
    $this->mapping('person', Page::class, true, $page->getId(), target: JsonLdMappingTarget::Url);
    $this->mapping('event', Page::class, true, null, $this->urlOf($page, 'fr'));
    $count = function (Page $page): int {
      $user = $this->doctrine()->getRepository(User::class)->findOneBy(['username' => 'root']);
      self::assertInstanceOf(User::class, $user);
      static::getContainer()->get('security.token_storage')->setToken(new UsernamePasswordToken($user, 'austral_admin', $user->getRoles()));
      $link = static::getContainer()->get(JsonLdObjectLink::class);
      self::assertInstanceOf(JsonLdObjectLink::class, $link);
      $this->doctrine()->clear();
      $mapper = new FormMapper();
      $link->configure($mapper, Page::class, $page->getId(), array_values(array_filter([$this->urlOf($page, 'en'), $this->urlOf($page, 'fr')])));
      $count = $mapper->getField('jsonLdObjectLink')?->getTemplateVars()['count'] ?? null;
      self::assertIsInt($count);

      return $count;
    };

    self::assertSame(2, $count($page), 'WebSite (site) and Event (French URL); Article disabled on the page chosen.');
    self::assertSame(3, $count($other), 'WebSite, Article (type), FAQPage (its pages chosen).');
  }

  /**
   * The block follows the rights of the module "Structured data": without its role no block; with the right "list"
   * only, the block, and the filtered list without the action "create"; never on a new object.
   */
  public function testTheLinkFollowsTheRightsOfTheModule(): void
  {
    $page = $this->page('Pricing');
    $this->login('root');
    $crawler = $this->client->request('GET', '/austral-admin/pages/new');
    self::assertResponseIsSuccessful();
    self::assertCount(0, $crawler->filter('.field-row-json-ld-object-link'), 'A new object: no link.');

    $this->grant('admin', ['ROLE_PAGES', 'ROLE_PAGES_EDIT']);
    $this->login('admin');
    $crawler = $this->client->request('GET', "/austral-admin/pages/{$page->getId()}/edit");
    self::assertResponseIsSuccessful();
    self::assertCount(0, $crawler->filter('.field-row-json-ld-object-link'), 'Without the right of the module.');
    self::assertCount(0, $crawler->filter('fieldset.fieldset-'.JsonLdObjectLink::FIELDSET), 'No fieldset either.');

    $this->grant('admin', ['ROLE_SEO_JSON_LD']);
    $this->login('admin');
    $crawler = $this->client->request('GET', "/austral-admin/pages/{$page->getId()}/edit");
    self::assertCount(1, $crawler->filter(self::RIGHT_COLUMN.' .field-row-json-ld-object-link a'), 'With the right "list".');
    $crawler = $this->client->request('GET', (string) $crawler->filter('.field-row-json-ld-object-link a')->attr('href'));
    self::assertResponseIsSuccessful();
    self::assertCount(0, $crawler->filter('a.austral-list-action--create'), 'No action "create" without the right.');
  }

  /**
   * The list filtered on a page: the mappings that apply to it (the site, every page of its type, the pages chosen
   * that include it, its URLs), never the pages chosen of another page, the URLs of another page, a URL to choose,
   * nor the defaults #[JsonLd]; the action "create" prefills the page. An unknown value (not an object with URLs) is
   * ignored: every row, no prefill. The choices of the filter include the page asked.
   */
  public function testTheListFilteredOnAnObject(): void
  {
    $page = $this->page('Pricing');
    $other = $this->page('Contact');
    $this->mapping('website', null);
    $this->mapping('article', Page::class);
    $this->mapping('event', Page::class, true, $page->getId());
    $this->mapping('faq_page', Page::class, true, null, $this->urlOf($page, 'fr'));
    $this->mapping('event', Page::class, true, $other->getId());
    $this->mapping('faq_page', Page::class, true, null, $this->urlOf($other, 'en'));
    $this->mapping('person', Page::class, true, $page->getId(), target: JsonLdMappingTarget::Url);
    $this->login('root');

    $crawler = $this->client->request('GET', '/austral-admin/seo/json-ld');
    self::assertResponseIsSuccessful();
    $all = $this->rows($crawler);
    self::assertCount(8, $all, '7 mappings and the default #[JsonLd] of News: '.implode(' | ', $all));
    self::assertStringContainsString('Defined in the code', implode(' ', $all));

    $value = Page::class.'#'.$page->getId();
    $crawler = $this->filtered($value);
    $rows = $this->rows($crawler);
    self::assertCount(4, $rows, 'The site, every page of the type, its page chosen, its French URL: '.implode(' | ', $rows));
    self::assertStringContainsString('The whole site', implode(' ', $rows));
    self::assertStringNotContainsString('URL to choose', implode(' ', $rows));
    self::assertStringContainsString('Pricing', implode(' ', $rows));
    self::assertStringNotContainsString('Contact', implode(' ', $rows));
    self::assertStringNotContainsString('Defined in the code', implode(' ', $rows), 'No default #[JsonLd] on a filtered list.');
    self::assertStringContainsString(JsonLdMappingAdmin::PARAMETER_OBJECT.'='.rawurlencode($value), (string) $crawler->filter('a.austral-list-action--create')->attr('href'));
    self::assertContains($value, $crawler->filter('select[name*="jsonLdObject"] option')->each(static fn (Crawler $option): string => (string) $option->attr('value')), 'The object in the choices of the filter.');

    self::assertCount(4, $this->rows($this->filtered(Page::class.'#'.$other->getId())));
    self::assertCount(2, $this->rows($this->filtered(Page::class.'#'.$this->page('No mapping')->getId())), 'A page without mapping of its own: the site and every page of its type.');

    foreach (['Nope#1', Page::class, 'App\\Entity\\User#1'] as $invalid)
    {
      $crawler = $this->filtered($invalid);
      self::assertResponseIsSuccessful($invalid);
      self::assertCount(\count($all), $this->rows($crawler), "{$invalid}: ignored.");
      self::assertStringNotContainsString(JsonLdMappingAdmin::PARAMETER_OBJECT.'=', (string) $crawler->filter('a.austral-list-action--create')->attr('href'), $invalid);
    }
  }

  /**
   * The list of the module filtered on a page.
   */
  private function filtered(string $value): Crawler
  {
    return $this->client->request('GET', '/austral-admin/seo/json-ld', [JsonLdMappingAdmin::FILTER_PARAMETER => ['default' => [JsonLdMappingAdmin::FILTER_OBJECT => $value]]]);
  }

  /**
   * The rows of the list of the module, as texts.
   *
   * @return list<string>
   */
  private function rows(Crawler $crawler): array
  {
    return $crawler->filter('#list-seo-json-ld tbody tr')->each(static fn (Crawler $row): string => trim(preg_replace('/\s+/', ' ', $row->text()) ?? ''));
  }

  /**
   * Every mapping with its state, to compare before and after a save.
   *
   * @return array<string, array<array-key, mixed>>
   */
  private function snapshot(): array
  {
    $this->doctrine()->clear();
    $mappings = [];
    foreach ($this->doctrine()->getRepository(JsonLdMapping::class)->findAll() as $mapping)
    {
      $mappings[$mapping->getId()] = [$mapping->getTarget(), $mapping->getTypeKey(), $mapping->getIsEnabled(), $mapping->getPropertyValues(), $mapping->getObjectIds(), $mapping->getUrlParameter()?->getId()];
    }
    ksort($mappings);

    return $mappings;
  }

  /**
   * A mapping saved: of the site (no class), of every page of a type, of a page chosen, of a URL (its page), of a URL
   * to choose (its page, the target given).
   */
  private function mapping(string $typeKey, ?string $objectClass, bool $enabled = true, ?string $objectId = null, ?UrlParameter $url = null, ?JsonLdMappingTarget $target = null): string
  {
    $mapping = new JsonLdMapping();
    $mapping->setCurrentLanguage('en');
    $mapping->createNewTranslateByLanguage();
    $mapping->setTarget($target ?? (null !== $url ? JsonLdMappingTarget::Url : (null !== $objectClass ? JsonLdMappingTarget::ObjectClass : JsonLdMappingTarget::Site)))->setObjectClass($objectClass);
    if (null !== $url)
    {
      $managed = $this->doctrine()->find(UrlParameter::class, $url->getId());
      self::assertInstanceOf(UrlParameter::class, $managed);
      $mapping->setUrlParameter($managed);
      $objectId = (string) $managed->getObjectId();
    }
    if (null !== $objectId)
    {
      $mapping->addObject(new JsonLdMappingObject()->setObjectId($objectId));
    }
    $mapping->setTypeKey($typeKey)->setIsEnabled($enabled);
    $this->doctrine()->persist($mapping);
    $this->doctrine()->flush();
    $this->doctrine()->clear();

    return $mapping->getId();
  }

  /**
   * Gives roles to a user (a group with these roles).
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

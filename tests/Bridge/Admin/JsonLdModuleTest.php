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

use Austral\SeoBundle\Bridge\Admin\JsonLdCustomizeAdmin;
use Austral\SeoBundle\Bridge\Admin\JsonLdDefaults;
use Austral\SeoBundle\Bridge\Admin\JsonLdMappingAdmin;
use Austral\SeoBundle\Bridge\Admin\JsonLdMappingFields;
use Austral\SeoBundle\Bridge\Admin\JsonLdMappingInspector;
use Austral\SeoBundle\Bridge\Admin\Listener\JsonLdListListener;
use Austral\SeoBundle\Enum\JsonLdMappingTarget;
use Austral\SeoBundle\Tests\Fixtures\Admin\Entity\Group;
use Austral\SeoBundle\Tests\Fixtures\Admin\Entity\Role;
use Austral\SeoBundle\Tests\Fixtures\Admin\Entity\User;
use Austral\SeoBundle\Tests\Fixtures\Entity\JsonLdMapping;
use Austral\SeoBundle\Tests\Fixtures\Entity\JsonLdMappingObject;
use Austral\SeoBundle\Tests\Fixtures\Entity\News;
use Austral\SeoBundle\Tests\Fixtures\Entity\Page;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The module "Structured data" (seo/json-ld) of the admin: the list of the mappings with their pages, the creation of a
 * mapping (a type of page and a type of the catalog, then the source of each property), an unknown variable refused,
 * the preview of the JSON-LD on a real page, "Duplicate" (a duplicate cannot be enabled from the list), the rights of
 * the module; the structured data by default of the entities (#[JsonLd]) in the same list, "Customize" (POST + CSRF
 * token, right "create": a mapping of every page of the type). The targets (the whole site, the pages chosen of a
 * type of page, a URL) and the creation in two steps are tested in JsonLdTargetsTest and JsonLdTargetDomainsTest, the
 * link of the form of an object in JsonLdObjectLinkTest.
 */
#[CoversClass(JsonLdMappingAdmin::class)]
#[CoversClass(JsonLdMappingFields::class)]
#[CoversClass(JsonLdMappingInspector::class)]
#[CoversClass(JsonLdCustomizeAdmin::class)]
#[CoversClass(JsonLdDefaults::class)]
#[CoversClass(JsonLdListListener::class)]
final class JsonLdModuleTest extends AdminWebTestCase
{
  /**
   * The action "customize" of the default #[JsonLd] NewsArticle of the entity News.
   */
  private const string CUSTOMIZE_NEWS = '/austral-admin/seo/json-ld/customize?class=Austral%5CSeoBundle%5CTests%5CFixtures%5CEntity%5CNews&type=article';

  /**
   * The list: the type, the type of page or the page, the number of pages (read in the index of the URLs); the number
   * of pages with a required property missing is computed in the form of the line only (preview).
   */
  public function testTheListOfTheMappings(): void
  {
    $this->page('About');
    $this->page('Contact');
    $this->mapping('event', Page::class);
    $this->login('root');

    $crawler = $this->client->request('GET', '/austral-admin/seo/json-ld');

    self::assertResponseIsSuccessful();
    $list = $crawler->filter('tbody')->text();
    self::assertStringContainsString('Event', $list);
    self::assertStringContainsString('Page', $list);
    $id = $this->mappingId('event');
    self::assertSame('Page', $crawler->filter("#list-seo-json-ld-objectClass-{$id}")->text());
    self::assertSame('2', $crawler->filter("#list-seo-json-ld-jsonLdPages-{$id}")->text(), 'Two pages of the type.');
    self::assertCount(0, $crawler->filter("#list-seo-json-ld-jsonLdPagesMissing-{$id}"), 'Not computed in the list.');

    $crawler = $this->client->request('GET', "/austral-admin/seo/json-ld/{$id}/edit");
    self::assertResponseIsSuccessful();
    self::assertSame(['2', '2'], $crawler->filter('.field-row-json-ld-preview dl dd')->each(static fn (Crawler $dd): string => trim($dd->text())), 'Two pages, two with a required property missing (start date and place of an Event).');
  }

  /**
   * A mapping is created in two steps: the type of page and the type of JSON-LD, then the source of each property
   * (variable of the right type, text with variables), with the preview on the first page of the type of page.
   */
  public function testCreateAMapping(): void
  {
    $this->page('About us');
    $this->login('root');

    $crawler = $this->client->request('GET', '/austral-admin/seo/json-ld/new');
    self::assertResponseIsSuccessful();
    $form = $crawler->filter('form[name="form"]')->form();
    $form['form[objectClass]'] = Page::class;
    $form['form[typeKey]'] = 'article';
    $this->client->submit($form);

    self::assertResponseRedirects();
    $mapping = $this->savedMapping('article');
    self::assertSame(Page::class, $mapping->getObjectClass());
    self::assertNull($mapping->getUrlParameter());

    $crawler = $this->client->request('GET', "/austral-admin/seo/json-ld/{$mapping->getId()}/edit");
    self::assertResponseIsSuccessful();
    $form = $crawler->filter('form[name="form"]')->form();
    $fields = array_keys($form->all());
    self::assertContains('form[subType]', $fields);
    self::assertContains('form[jsonLdSource_headline]', $fields);
    self::assertContains('form[jsonLdVariable_headline]', $fields);
    self::assertContains('form[jsonLdText_headline]', $fields);
    self::assertContains('form[jsonLdSource_datePublished]', $fields);
    $dateVariables = $this->options($crawler, 'form[jsonLdVariable_datePublished]');
    self::assertNotContains('object.name', $dateVariables, 'Only the variables of the type of the property.');
    self::assertNotContains('page.title', $dateVariables);
    $textVariables = $this->options($crawler, 'form[jsonLdVariable_headline]');
    self::assertContains('object.name', $textVariables);
    self::assertContains('site.name', $textVariables);
    self::assertNotContains('object.domainId', $this->options($crawler, 'form[jsonLdVariable_datePublished]'));

    $form['form[subType]'] = 'NewsArticle';
    $form['form[jsonLdSource_headline]'] = 'text';
    $form['form[jsonLdText_headline]'] = '%object.name% (100%%)';
    $this->client->submit($form);

    self::assertResponseRedirects();
    $mapping = $this->savedMapping('article');
    self::assertSame('NewsArticle', $mapping->getSubType());
    self::assertSame(['source' => 'text'], $mapping->getPropertyValue('headline'));
    self::assertSame('%object.name% (100%%)', $this->text($mapping, 'en', 'headline'));

    $crawler = $this->client->request('GET', "/austral-admin/seo/json-ld/{$mapping->getId()}/edit");
    self::assertResponseIsSuccessful();
    $preview = $crawler->filter('.field-row-json-ld-preview');
    self::assertCount(1, $preview);
    self::assertStringContainsString('https://search.google.com/test/rich-results?url=', (string) $preview->html());
    $json = json_decode($preview->filter('pre')->text(), true, 512, \JSON_THROW_ON_ERROR);
    self::assertIsArray($json);
    self::assertSame('NewsArticle', $json['@type'] ?? null);
    self::assertSame('About us (100%)', $json['headline'] ?? null, 'The preview on the first page of the type of page.');
    $page = $preview->filter('.text-area')->first();
    self::assertSame('Page of the preview:', trim($page->text()), 'The text of the page alone (Austral:Text).');
    self::assertSame('code', $page->nextAll()->nodeName(), 'The URL of the page in its own code, after the text.');
    self::assertStringEndsWith('/about-us', trim($page->nextAll()->first()->text()));
  }

  /**
   * A text with an unknown variable is refused with the name of the variable; a field outside of the closed list is
   * an unknown variable too.
   */
  public function testAnUnknownVariableIsRefused(): void
  {
    $this->page('About');
    $mapping = $this->mapping('article', Page::class);
    $this->login('root');

    foreach (['%object.titre%' => 'Unknown variable: %object.titre%.', 'Secret %object.domainId% %object.parent.parent.name%' => 'Unknown variable: %object.parent.parent.name%.'] as $text => $message)
    {
      $crawler = $this->client->request('GET', "/austral-admin/seo/json-ld/{$mapping}/edit");
      $form = $crawler->filter('form[name="form"]')->form();
      $form['form[jsonLdSource_headline]'] = 'text';
      $form['form[jsonLdText_headline]'] = $text;
      $crawler = $this->client->submit($form);

      self::assertResponseStatusCodeSame(422, $text);
      self::assertStringContainsString($message, $crawler->filter('form[name="form"]')->text());
      self::assertNull($this->text($this->savedMapping('article'), 'en', 'headline'), 'Not saved.');
    }
  }

  /**
   * A variable of another type than the property (a text for a date) or outside of the list is refused by the
   * select.
   */
  public function testAVariableOutsideOfTheChoicesIsRefused(): void
  {
    $this->page('About');
    $mapping = $this->mapping('article', Page::class);
    $this->login('root');

    $crawler = $this->client->request('GET', "/austral-admin/seo/json-ld/{$mapping}/edit");
    $form = $crawler->filter('form[name="form"]')->form();
    $form['form[jsonLdSource_datePublished]'] = 'variable';
    $this->choice($form, 'form[jsonLdVariable_datePublished]')->disableValidation()->setValue('object.name');
    $this->client->submit($form);

    self::assertResponseStatusCodeSame(422);
    self::assertNull($this->savedMapping('article')->getPropertyValue('datePublished'));
  }

  /**
   * "Duplicate" copies a mapping of pages chosen (with its texts and its pages): the copy is disabled with the message
   * of its target, its form refuses it under its pages while it has the pages of its source (its target and its type
   * are fixed), and its switch is not clickable; once the source is deleted, the copy can be enabled from the list.
   */
  public function testDuplicateAMapping(): void
  {
    $about = $this->page('About');
    $mapping = $this->mapping('article', Page::class, ['headline' => ['source' => 'text']], ['headline' => 'Fixed'], [$about->getId()]);
    $this->login('root');

    $crawler = $this->client->request('GET', '/austral-admin/seo/json-ld');
    self::assertCount(1, $crawler->filter("[data-confirm-url=\"/austral-admin/seo/json-ld/{$mapping}/duplicate\"]"), 'The action "Duplicate" of the list.');
    $this->client->request('POST', "/austral-admin/seo/json-ld/{$mapping}/duplicate", ['_token' => $this->csrfToken('/austral-admin/seo/json-ld')]);
    self::assertResponseRedirects();
    $crawler = $this->client->followRedirect();
    self::assertStringContainsString('The copy is disabled: change its pages before enabling it.', (string) $this->client->getResponse()->getContent(), 'The message of a copy of pages chosen.');

    $this->doctrine()->clear();
    $mappings = $this->doctrine()->getRepository(JsonLdMapping::class)->findBy(['typeKey' => 'article']);
    self::assertCount(2, $mappings);
    $enabled = [];
    foreach ($mappings as $one)
    {
      self::assertSame(['headline' => ['source' => 'text']], $one->getPropertyValues());
      self::assertSame('Fixed', $this->text($one, 'en', 'headline'));
      self::assertSame(JsonLdMappingTarget::ObjectClass, $one->getTarget());
      self::assertSame([$about->getId()], $one->getObjectIds());
      $enabled[$one->getId()] = $one->getIsEnabled();
    }
    self::assertTrue($enabled[$mapping], 'The original stays enabled.');
    self::assertSame([false], array_values(array_diff_key($enabled, [$mapping => true])), 'The copy is disabled (same target).');

    // The copy cannot be saved while it has the same pages: the error under its pages
    $copy = (string) array_key_first(array_diff_key($enabled, [$mapping => true]));
    $crawler = $this->client->request('GET', "/austral-admin/seo/json-ld/{$copy}/edit");
    $form = $crawler->filter('form[name="form"]')->form();
    $crawler = $this->client->submit($form);
    self::assertResponseStatusCodeSame(422);
    self::assertSame('Another structured data of this type and this domain already has these pages: About.', trim($crawler->filter('#form_jsonLdObjects_errors')->text()), 'Under the pages chosen.');
    self::assertCount(1, $crawler->filter('select[name="form[typeKey]"][disabled]'), 'The type is fixed: not a way to save the copy.');

    // The copy cannot be enabled from the list: its switch has no URL, a forged POST is refused
    $crawler = $this->client->request('GET', '/austral-admin/seo/json-ld');
    $cell = $crawler->filter("#list-seo-json-ld-isEnabled-{$copy}");
    self::assertCount(1, $cell);
    self::assertCount(0, $cell->filter('form, a, [data-url]'), 'The switch of a duplicate is not clickable.');
    self::assertCount(1, $crawler->filter("#list-seo-json-ld-isEnabled-{$mapping} form"), 'The switch of the original is.');
    $this->client->request('POST', "/austral-admin/seo/json-ld/{$copy}/toggle/isEnabled?value=1", ['_token' => $this->csrfToken('/austral-admin/seo/json-ld')]);
    self::assertResponseStatusCodeSame(403);
    $this->doctrine()->clear();
    self::assertFalse($this->doctrine()->find(JsonLdMapping::class, $copy)?->getIsEnabled(), 'Still disabled.');

    // Once the original is deleted, the copy can be enabled from the list
    $original = $this->doctrine()->find(JsonLdMapping::class, $mapping);
    self::assertNotNull($original);
    $this->doctrine()->remove($original);
    $this->doctrine()->flush();
    $crawler = $this->client->request('GET', '/austral-admin/seo/json-ld');
    self::assertCount(1, $crawler->filter("#list-seo-json-ld-isEnabled-{$copy} form"));
  }

  /**
   * On a site with a single domain, the copy of a mapping of the site or of every page of a type could never be valid
   * (its target and its type are fixed, no domain to change): "Duplicate" is not proposed in the list nor in its form,
   * a forged POST is refused (400) and creates nothing; a mapping of pages chosen can be duplicated.
   */
  public function testTheMappingsOfEveryPageCannotBeDuplicatedOnASingleDomain(): void
  {
    $about = $this->page('About');
    $site = $this->mapping('website', null);
    $class = $this->mapping('article', Page::class);
    $pages = $this->mapping('faq_page', Page::class, [], [], [$about->getId()]);
    $this->login('root');

    $crawler = $this->client->request('GET', '/austral-admin/seo/json-ld');
    self::assertCount(0, $crawler->filter("[data-confirm-url=\"/austral-admin/seo/json-ld/{$site}/duplicate\"]"), 'The site: no action.');
    self::assertCount(0, $crawler->filter("[data-confirm-url=\"/austral-admin/seo/json-ld/{$class}/duplicate\"]"), 'Every page of a type: no action.');
    self::assertCount(1, $crawler->filter("[data-confirm-url=\"/austral-admin/seo/json-ld/{$pages}/duplicate\"]"), 'Pages chosen: the action.');
    foreach ([$site => 0, $class => 0, $pages => 1] as $id => $count)
    {
      $crawler = $this->client->request('GET', "/austral-admin/seo/json-ld/{$id}/edit");
      self::assertResponseIsSuccessful();
      self::assertCount($count, $crawler->filter("form[action=\"/austral-admin/seo/json-ld/{$id}/duplicate\"]"), "The action \"Duplicate\" of the form: {$count}.");
    }
    foreach ([$site, $class] as $id)
    {
      $this->client->request('POST', "/austral-admin/seo/json-ld/{$id}/duplicate", ['_token' => $this->csrfToken('/austral-admin/seo/json-ld')]);
      self::assertResponseStatusCodeSame(400, $id);
    }
    self::assertCount(3, $this->doctrine()->getRepository(JsonLdMapping::class)->findAll(), 'Nothing created.');
  }

  /**
   * Unicity: a second line with the same type of page, domain and type is refused; another type is accepted.
   */
  public function testTheSameTargetIsRefused(): void
  {
    $this->page('About');
    $this->mapping('article', Page::class);
    $this->login('root');

    foreach (['article' => 422, 'event' => 302] as $type => $status)
    {
      $crawler = $this->client->request('GET', '/austral-admin/seo/json-ld/new');
      $form = $crawler->filter('form[name="form"]')->form();
      $form['form[objectClass]'] = Page::class;
      $form['form[typeKey]'] = $type;
      $crawler = $this->client->submit($form);
      self::assertResponseStatusCodeSame($status, $type);
    }
    self::assertCount(2, $this->doctrine()->getRepository(JsonLdMapping::class)->findAll());
  }

  /**
   * A fixed value of a property that is not a text is checked: a URL, a date, a number, a boolean.
   */
  public function testTheFixedValuesAreChecked(): void
  {
    $this->page('About');
    $mapping = $this->mapping('article', Page::class);
    $this->login('root');

    foreach ([['datePublished', 'tomorrow', 'Enter a date'], ['image', 'javascript:alert(1)', 'Enter an absolute http or https URL.'], ['isAccessibleForFree', 'maybe', 'Enter true or false.']] as [$property, $value, $message])
    {
      $crawler = $this->client->request('GET', "/austral-admin/seo/json-ld/{$mapping}/edit");
      $form = $crawler->filter('form[name="form"]')->form();
      $form["form[jsonLdSource_{$property}]"] = 'text';
      $form["form[jsonLdText_{$property}]"] = $value;
      $crawler = $this->client->submit($form);
      self::assertResponseStatusCodeSame(422, $property);
      self::assertStringContainsString($message, $crawler->filter('form[name="form"]')->text(), $property);
    }

    $crawler = $this->client->request('GET', "/austral-admin/seo/json-ld/{$mapping}/edit");
    $form = $crawler->filter('form[name="form"]')->form();
    $form['form[jsonLdSource_datePublished]'] = 'text';
    $form['form[jsonLdText_datePublished]'] = '2026-12-23';
    $this->client->submit($form);
    self::assertResponseRedirects();
    $saved = $this->savedMapping('article');
    self::assertSame(['source' => 'text', 'value' => '2026-12-23'], $saved->getPropertyValue('datePublished'), 'A fixed value that is not a text: in the mapping, for every language.');
    self::assertNull($this->text($saved, 'en', 'datePublished'), 'Not in the translation.');
  }

  /**
   * The type of a nested node ("itemReviewed.@type" of a Review) is chosen in a closed list, without variable.
   */
  public function testTheTypeOfANestedNodeIsAList(): void
  {
    $this->page('About');
    $mapping = $this->mapping('review', Page::class);
    $this->login('root');

    $crawler = $this->client->request('GET', "/austral-admin/seo/json-ld/{$mapping}/edit");
    self::assertResponseIsSuccessful();
    $selects = $crawler->filter('select[name*="itemReviewed_type"]');
    self::assertGreaterThan(0, $selects->count(), 'A select of the types.');
    $values = [];
    foreach ($selects->filter('option')->each(static fn (Crawler $option): string => (string) $option->attr('value')) as $value)
    {
      $values[] = $value;
    }
    self::assertContains('Recipe', $values);
    self::assertNotContains('object.name', $values, 'No variable.');
    self::assertNotContains('Thing', $values);
  }

  /**
   * The rights of the module (ROLE_SEO_JSON_LD and its actions): without them, the module and its action "customize"
   * answer 403; with the role of the module only, the list (with the defaults, without their button) but no creation
   * nor customization.
   */
  public function testTheRightsOfTheModule(): void
  {
    $mapping = $this->mapping('article', Page::class);
    $this->login('admin');

    foreach (['/austral-admin/seo/json-ld', '/austral-admin/seo/json-ld/new', "/austral-admin/seo/json-ld/{$mapping}/edit"] as $url)
    {
      $this->client->request('GET', $url);
      self::assertResponseStatusCodeSame(403, $url);
    }
    $this->client->request('POST', self::CUSTOMIZE_NEWS);
    self::assertResponseStatusCodeSame(403, 'Customize without the role of the module.');

    $this->grant('admin', ['ROLE_SEO_JSON_LD']);
    $this->login('admin');
    $crawler = $this->client->request('GET', '/austral-admin/seo/json-ld');
    self::assertResponseIsSuccessful();
    self::assertStringContainsString('Defined in the code', $crawler->filter('tbody')->text(), 'The defaults are listed.');
    self::assertCount(0, $crawler->filter('form[action*="/austral-admin/seo/json-ld/customize"]'), 'No button "Customize" without the right to create.');
    $this->client->request('GET', '/austral-admin/seo/json-ld/new');
    self::assertResponseStatusCodeSame(403, 'Creation: ROLE_SEO_JSON_LD_CREATE.');
    $this->client->request('POST', self::CUSTOMIZE_NEWS, ['_token' => $this->csrfToken('/austral-admin/seo/json-ld')]);
    self::assertResponseStatusCodeSame(403, 'Customize a default: the right to create in the module.');
    self::assertCount(0, $this->doctrine()->getRepository(JsonLdMapping::class)->findBy(['objectClass' => News::class]));
  }

  /**
   * A single list: the mappings of the database and the structured data by default of the entities (#[JsonLd]) not
   * customized, with the badge "Defined in the code" and the button "Customize" (a form POST with the CSRF token of the admin).
   * Customizing copies the default in a mapping of every page of the type (free texts in the translation), opens its
   * form, and the default leaves the list; a default already customized or unknown is refused with a message.
   */
  public function testTheDefaultsOfTheEntities(): void
  {
    $this->mapping('event', Page::class);
    $this->login('root');

    $crawler = $this->client->request('GET', '/austral-admin/seo/json-ld');
    self::assertResponseIsSuccessful();
    $list = $crawler->filter('tbody')->text();
    self::assertStringContainsString('Event', $list, 'A mapping of the database.');
    self::assertStringContainsString('Defined in the code', $list, 'The badge of a default.');
    self::assertStringContainsString('Actuality', $crawler->filter('#list-seo-json-ld-objectClass-default-Austral_SeoBundle_Tests_Fixtures_Entity_News_article')->text());
    self::assertStringContainsString('NewsArticle', $crawler->filter('#list-seo-json-ld-typeKey-default-Austral_SeoBundle_Tests_Fixtures_Entity_News_article')->text());
    self::assertCount(0, $crawler->filter('#list-seo-json-ld-isEnabled-default-Austral_SeoBundle_Tests_Fixtures_Entity_News_article form'), 'A default has no switch.');
    $forms = $crawler->filter('form[action*="/austral-admin/seo/json-ld/customize"]');
    self::assertCount(1, $forms, 'One default not customized: one button.');
    self::assertSame('post', strtolower((string) $forms->attr('method')));
    self::assertSame(self::CUSTOMIZE_NEWS, $forms->attr('action'));
    self::assertCount(1, $forms->filter('input[name="_token"]'));

    $this->client->submit($forms->form());
    self::assertResponseRedirects();
    $mapping = $this->savedMapping('article');
    self::assertSame(News::class, $mapping->getObjectClass());
    self::assertSame(JsonLdMappingTarget::ObjectClass, $mapping->getTarget(), 'A mapping of the type of page.');
    self::assertSame([], $mapping->getObjectIds(), 'Every page of the type.');
    self::assertNull($mapping->getUrlParameter());
    self::assertSame('NewsArticle', $mapping->getSubType());
    self::assertSame(['source' => 'variable', 'variable' => 'object.title'], $mapping->getPropertyValue('headline'));
    self::assertSame(['source' => 'text'], $mapping->getPropertyValue('author'));
    self::assertSame('The newsroom', $this->text($mapping, 'en', 'author'), 'A free text in the translation.');
    self::assertStringEndsWith("/austral-admin/seo/json-ld/{$mapping->getId()}/edit", (string) $this->client->getResponse()->headers->get('Location'));

    $crawler = $this->client->request('GET', '/austral-admin/seo/json-ld');
    self::assertCount(0, $crawler->filter('form[action*="/austral-admin/seo/json-ld/customize"]'), 'Customized: not a default anymore.');
    self::assertStringNotContainsString('Defined in the code', $crawler->filter('tbody')->text());
    $this->client->request('POST', self::CUSTOMIZE_NEWS, ['_token' => $this->csrfToken('/austral-admin/seo/json-ld')]);
    self::assertResponseRedirects();
    self::assertStringEndsWith('/austral-admin/seo/json-ld', (string) $this->client->getResponse()->headers->get('Location'));
    self::assertCount(2, $this->doctrine()->getRepository(JsonLdMapping::class)->findAll(), 'Not customized twice.');
    $this->client->request('POST', '/austral-admin/seo/json-ld/customize?class='.rawurlencode(Page::class).'&type=article', ['_token' => $this->csrfToken('/austral-admin/seo/json-ld')]);
    self::assertResponseRedirects();
    self::assertCount(2, $this->doctrine()->getRepository(JsonLdMapping::class)->findAll(), 'A default that does not exist: nothing created.');
  }

  /**
   * A default #[JsonLd] replaced by an enabled mapping of the site of the same type stays in the list, "replaced by"
   * the mapping (its target and its domain), with its badge and its button "Customize"; a disabled mapping replaces
   * nothing.
   */
  public function testADefaultReplacedByTheSite(): void
  {
    $id = $this->mapping('article', null);
    $this->login('root');
    $cell = '#list-seo-json-ld-typeKey-default-Austral_SeoBundle_Tests_Fixtures_Entity_News_article';

    $crawler = $this->client->request('GET', '/austral-admin/seo/json-ld');
    self::assertResponseIsSuccessful();
    $text = $crawler->filter($cell)->text();
    self::assertStringContainsString('NewsArticle', $text);
    self::assertStringContainsString('(replaced by: The whole site, Every domain)', $text);
    self::assertStringContainsString('Defined in the code', $text);
    self::assertCount(1, $crawler->filter('form[action="'.self::CUSTOMIZE_NEWS.'"]'), 'Still customizable.');

    $mapping = $this->doctrine()->find(JsonLdMapping::class, $id);
    self::assertInstanceOf(JsonLdMapping::class, $mapping);
    $mapping->setIsEnabled(false);
    $this->doctrine()->flush();
    $this->doctrine()->clear();
    $crawler = $this->client->request('GET', '/austral-admin/seo/json-ld');
    self::assertStringNotContainsString('replaced by', $crawler->filter($cell)->text(), 'A disabled mapping replaces nothing.');
  }

  /**
   * "Customize" writes in the database: a POST only (GET: 405) with the CSRF token of the admin (403 without it or
   * with a false one).
   */
  public function testCustomizingADefaultNeedsTheCsrfToken(): void
  {
    $this->login('root');

    $this->client->request('GET', self::CUSTOMIZE_NEWS);
    self::assertResponseStatusCodeSame(405, 'GET.');
    $this->client->request('POST', self::CUSTOMIZE_NEWS);
    self::assertResponseStatusCodeSame(403, 'Without token.');
    $this->client->request('POST', self::CUSTOMIZE_NEWS, ['_token' => 'forged']);
    self::assertResponseStatusCodeSame(403, 'With a false token.');

    self::assertCount(0, $this->doctrine()->getRepository(JsonLdMapping::class)->findAll(), 'Nothing created.');
  }

  /**
   * A mapping saved: of the site (no class), of every page of a type, of the pages chosen of a type.
   *
   * @param array<string, array<string, mixed>> $values
   * @param array<string, string>               $texts     English texts by path
   * @param list<string>                        $objectIds The pages chosen
   */
  private function mapping(string $typeKey, ?string $objectClass, array $values = [], array $texts = [], array $objectIds = []): string
  {
    $mapping = new JsonLdMapping();
    $mapping->setCurrentLanguage('en');
    $mapping->createNewTranslateByLanguage();
    $mapping->setTarget(null !== $objectClass ? JsonLdMappingTarget::ObjectClass : JsonLdMappingTarget::Site);
    $mapping->setTypeKey($typeKey)->setObjectClass($objectClass)->setPropertyValues($values);
    foreach ($objectIds as $objectId)
    {
      $mapping->addObject(new JsonLdMappingObject()->setObjectId($objectId));
    }
    foreach ($texts as $path => $text)
    {
      $mapping->setText($path, $text);
    }
    $this->doctrine()->persist($mapping);
    $this->doctrine()->flush();
    // The next request reads the objects from the database (as a new request does)
    $this->doctrine()->clear();

    return $mapping->getId();
  }

  /**
   * The id of the mapping of a type.
   */
  private function mappingId(string $typeKey): string
  {
    return $this->savedMapping($typeKey)->getId();
  }

  /**
   * The mapping of a type read again from the database.
   */
  private function savedMapping(string $typeKey): JsonLdMapping
  {
    $this->doctrine()->clear();
    $mapping = $this->doctrine()->getRepository(JsonLdMapping::class)->findOneBy(['typeKey' => $typeKey]);
    self::assertInstanceOf(JsonLdMapping::class, $mapping);

    return $mapping;
  }

  /**
   * The values of the options of a select.
   *
   * @return list<string>
   */
  private function options(Crawler $crawler, string $name): array
  {
    return $crawler->filter("select[name=\"{$name}\"] option")->each(static fn (Crawler $option): string => (string) $option->attr('value'));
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

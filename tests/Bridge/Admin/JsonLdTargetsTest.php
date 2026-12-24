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
use Austral\SeoBundle\Bridge\Admin\JsonLdMappingFields;
use Austral\SeoBundle\Bridge\Admin\JsonLdMappingInspector;
use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Enum\JsonLdMappingTarget;
use Austral\SeoBundle\JsonLd\JsonLdContext;
use Austral\SeoBundle\JsonLd\Mapping\MappingResolver;
use Austral\SeoBundle\JsonLd\Mapping\MappingRow;
use Austral\SeoBundle\Tests\Fixtures\Entity\JsonLdMapping;
use Austral\SeoBundle\Tests\Fixtures\Entity\JsonLdMappingObject;
use Austral\SeoBundle\Tests\Fixtures\Entity\News;
use Austral\SeoBundle\Tests\Fixtures\Entity\Page;
use Austral\SeoBundle\Tests\Fixtures\Entity\UrlParameter;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The targets of the structured data in the module, on a site in two languages (en, fr): the whole site (the pages
 * without object included), a type of page (every page of the type, or only the pages chosen, all their languages and
 * URLs), a URL (one page in one language). A mapping is created in two steps: its target, its type of page (and the
 * page of a URL) and its type of JSON-LD, saved; then the rest (the pages chosen, the URL of the page, the values, the
 * state). Once created, the target, the type of page, the page of a URL and the type of JSON-LD are fixed: read only,
 * a value forged is ignored. The doubles are refused (422): the same target, domain and type; a page chosen in two
 * mappings of the same type (named). The filter of a list by a relation of the class, set in the module.
 */
#[CoversClass(JsonLdMappingAdmin::class)]
#[CoversClass(JsonLdMappingFields::class)]
#[CoversClass(JsonLdMappingInspector::class)]
#[CoversClass(MappingResolver::class)]
final class JsonLdTargetsTest extends AdminWebTestCase
{
  /**
   * {@inheritDoc}
   */
  protected static array $languages = ['en', 'fr'];

  /**
   * The creation: the target (a type of page by default, its three choices), the type of page and the type of JSON-LD
   * only (no state, no domain on a single domain, no page, no URL, no value); saved, the form of the mapping: the
   * target, the type of page and the type of JSON-LD read only, the pages chosen of the type, the state and the values.
   */
  public function testTheCreationInTwoSteps(): void
  {
    $pricing = $this->page('Pricing');
    $contact = $this->page('Contact');
    $this->login('root');

    $crawler = $this->client->request('GET', '/austral-admin/seo/json-ld/new');
    self::assertResponseIsSuccessful();
    $form = $crawler->filter('form[name="form"]')->form();
    self::assertSame(['jsonLdTarget', 'objectClass', 'typeKey', '_token'], array_keys($form->getPhpValues()['form'] ?? []), 'The target, the type of page and the type only.');
    self::assertSame(['site', 'class', 'url'], $this->options($crawler, 'form[jsonLdTarget]'));
    self::assertSame('class', $form['form[jsonLdTarget]']->getValue(), 'A type of page by default.');
    self::assertSame(['The whole site', 'Type of page', 'URL'], $crawler->filter('select[name="form[jsonLdTarget]"] option')->each(static fn (Crawler $option): string => trim($option->text())));
    $form['form[objectClass]'] = Page::class;
    $form['form[typeKey]'] = 'article';
    $this->client->submit($form);
    self::assertResponseRedirects();
    $mapping = $this->only('article');
    self::assertStringEndsWith("/austral-admin/seo/json-ld/{$mapping->getId()}/edit", (string) $this->client->getResponse()->headers->get('Location'), 'The form of the mapping, to set the rest.');
    self::assertSame(JsonLdMappingTarget::ObjectClass, $mapping->getTarget());
    self::assertSame(Page::class, $mapping->getObjectClass());
    self::assertSame([], $mapping->getObjectIds(), 'Every page of the type.');
    self::assertNull($mapping->getUrlParameter());
    self::assertNull($mapping->getDomainId());

    $crawler = $this->client->request('GET', "/austral-admin/seo/json-ld/{$mapping->getId()}/edit");
    self::assertResponseIsSuccessful();
    foreach (['jsonLdTarget', 'objectClass', 'typeKey'] as $name)
    {
      self::assertCount(1, $crawler->filter("select[name=\"form[{$name}]\"][disabled]"), "{$name}: read only.");
    }
    self::assertStringContainsString('Fixed once the row is created', $crawler->filter('form[name="form"]')->text());
    self::assertEqualsCanonicalizing([$pricing->getId(), $contact->getId()], $this->options($crawler, 'form[jsonLdObjects][]'), 'The pages of the type, once each (en, fr).');
    self::assertCount(1, $crawler->filter('select[name="form[jsonLdObjects][]"][multiple]'));
    self::assertCount(0, $crawler->filter('select[name="form[urlParameter]"]'), 'A type of page: no URL.');
    self::assertCount(0, $crawler->filter('select[name="form[domainId]"]'), 'A single domain: no domain.');
    $fields = array_keys($crawler->filter('form[name="form"]')->form()->all());
    self::assertContains('form[isEnabled]', $fields);
    self::assertContains('form[jsonLdSource_headline]', $fields);
  }

  /**
   * The whole site: created without type of page (a type of page sent is ignored), the variables of the page and of
   * the site only (an object variable refused, none proposed); on every page, the pages without object included; a
   * second line of the site of the same type is refused at the creation (422, nothing saved), another type accepted.
   */
  public function testTheWholeSite(): void
  {
    $pricing = $this->page('Pricing');
    $this->login('root');

    $values = $this->creation(['jsonLdTarget' => 'site', 'objectClass' => Page::class, 'typeKey' => 'website']);
    $this->client->request('POST', '/austral-admin/seo/json-ld/new', $values);
    self::assertResponseRedirects();
    $site = $this->only('website');
    self::assertSame(JsonLdMappingTarget::Site, $site->getTarget());
    self::assertNull($site->getObjectClass(), 'The type of page sent is ignored.');
    self::assertSame([], $site->getObjectIds());

    $crawler = $this->client->request('GET', "/austral-admin/seo/json-ld/{$site->getId()}/edit");
    self::assertResponseIsSuccessful();
    self::assertCount(0, $crawler->filter('select[name="form[objectClass]"]'), 'No type of page.');
    self::assertCount(0, $crawler->filter('select[name="form[jsonLdObjects][]"]'), 'No page.');
    $variables = $this->options($crawler, 'form[jsonLdVariable_name]');
    self::assertContains('site.name', $variables);
    self::assertContains('page.title', $variables);
    self::assertSame([], array_values(array_filter($variables, static fn (string $variable): bool => str_starts_with($variable, 'object.'))), 'No variable of an object.');
    $form = $crawler->filter('form[name="form"]')->form();
    $form['form[jsonLdSource_name]'] = 'text';
    $form['form[jsonLdText_name]'] = '%object.name%';
    $crawler = $this->client->submit($form);
    self::assertResponseStatusCodeSame(422);
    self::assertStringContainsString('Unknown variable: %object.name%.', $crawler->filter('form[name="form"]')->text());
    $form = $crawler->filter('form[name="form"]')->form();
    $form['form[jsonLdSource_name]'] = 'text';
    $form['form[jsonLdText_name]'] = '%site.name% - %page.title%';
    $this->client->submit($form);
    self::assertResponseRedirects();
    self::assertSame('%site.name% - %page.title%', $this->text($this->find($site->getId()), 'en', 'name'));

    $crawler = $this->client->request('GET', '/austral-admin/seo/json-ld');
    self::assertSame('The whole site', $crawler->filter("#list-seo-json-ld-objectClass-{$site->getId()}")->text(), 'The target in the list.');

    // An object variable written in the database (out of the form): nothing in the preview, even on a page with object
    $written = $this->find($site->getId());
    $written->setCurrentLanguage('en');
    $written->setText('name', 'Site %object.name%');
    $this->doctrine()->flush();
    $crawler = $this->client->request('GET', "/austral-admin/seo/json-ld/{$site->getId()}/edit");
    self::assertResponseIsSuccessful();
    $preview = $crawler->filter('.field-row-json-ld-preview pre');
    self::assertCount(1, $preview);
    self::assertStringEndsWith('/pricing', trim($crawler->filter('.field-row-json-ld-preview code')->first()->text()), 'The preview on the page of an object.');
    self::assertStringNotContainsString('Pricing', $preview->text(), 'The variables of the objects are never read for the site.');
    $json = json_decode($preview->text(), true, 512, \JSON_THROW_ON_ERROR);
    self::assertIsArray($json);
    self::assertSame('Site', $json['name'] ?? null, 'The fixed text, the object variable empty.');

    // On every page: a page of a type, a page without object
    self::assertArrayHasKey('website', $this->rows($pricing, 'en'));
    self::assertArrayHasKey('website', $this->rows($pricing, 'fr'));
    self::assertSame(['website'], array_keys($this->rowsWithoutObject()), 'A page without object.');

    // The same site and type again: refused; another type: accepted
    $crawler = $this->client->request('POST', '/austral-admin/seo/json-ld/new', $this->creation(['jsonLdTarget' => 'site', 'typeKey' => 'website']));
    self::assertResponseStatusCodeSame(422);
    self::assertStringContainsString('Another structured data already has this target (the whole site, every page of the type or URL), this domain and this type.', $crawler->filter('form[name="form"]')->text());
    self::assertCount(1, $this->all(), 'Nothing saved.');
    $this->client->request('POST', '/austral-admin/seo/json-ld/new', $this->creation(['jsonLdTarget' => 'site', 'typeKey' => 'organization']));
    self::assertResponseRedirects();
    self::assertCount(2, $this->all());
  }

  /**
   * The pages chosen of a type of page: several pages saved (one row each), shown in the list; on these pages only,
   * over every page of the type; a page already chosen in another mapping of the same type is refused with its name;
   * a page of another type forged is refused; no page anymore: every page of the type again (refused while another
   * line of every page of the type exists, even disabled).
   */
  public function testThePagesChosen(): void
  {
    $pricing = $this->page('Pricing');
    $contact = $this->page('Contact');
    $about = $this->page('About');
    $news = new News('First news');
    $this->doctrine()->persist($news);
    $this->doctrine()->flush();
    $this->mapping('faq_page', Page::class, enabled: false);
    $id = $this->mapping('faq_page', Page::class, objectIds: [$pricing->getId()]);
    $other = $this->mapping('faq_page', Page::class, objectIds: [$about->getId()]);
    $this->login('root');

    $crawler = $this->client->request('GET', "/austral-admin/seo/json-ld/{$id}/edit");
    $form = $crawler->filter('form[name="form"]')->form();
    self::assertSame([$pricing->getId()], $form['form[jsonLdObjects]']->getValue(), 'The page chosen selected.');
    $this->choice($form, 'form[jsonLdObjects]')->select([$pricing->getId(), $contact->getId()]);
    $this->client->submit($form);
    self::assertResponseRedirects();
    self::assertEqualsCanonicalizing([$pricing->getId(), $contact->getId()], $this->find($id)->getObjectIds());
    self::assertSame(3, $this->doctrine()->getRepository(JsonLdMappingObject::class)->count([]), 'One row by page chosen.');

    $crawler = $this->client->request('GET', '/austral-admin/seo/json-ld');
    $target = $crawler->filter("#list-seo-json-ld-objectClass-{$id}")->text();
    self::assertStringStartsWith('Page: ', $target);
    self::assertStringContainsString('Pricing', $target);
    self::assertStringContainsString('Contact', $target);
    self::assertSame('2', $crawler->filter("#list-seo-json-ld-jsonLdPages-{$id}")->text(), 'Two pages, whatever their languages (en, fr).');

    // On the pages chosen only (all their languages), the type disabled on every page of the type
    self::assertArrayHasKey('faq_page', $this->rows($pricing, 'en'));
    self::assertArrayHasKey('faq_page', $this->rows($contact, 'fr'));
    self::assertArrayHasKey('faq_page', $this->rows($about, 'en'), 'The page of the other mapping.');
    $alone = $this->page('Alone');
    self::assertArrayNotHasKey('faq_page', $this->rows($alone, 'en'), 'A page not chosen: every page of the type.');

    // A page chosen in another mapping of the same type: refused, named
    $crawler = $this->client->request('GET', "/austral-admin/seo/json-ld/{$other}/edit");
    $form = $crawler->filter('form[name="form"]')->form();
    $this->choice($form, 'form[jsonLdObjects]')->select([$about->getId(), $pricing->getId()]);
    $crawler = $this->client->submit($form);
    self::assertResponseStatusCodeSame(422);
    self::assertSame('Another structured data of this type and this domain already has these pages: Pricing.', trim($crawler->filter('#form_jsonLdObjects_errors')->text()), 'Under the pages chosen.');
    self::assertSame([$about->getId()], $this->find($other)->getObjectIds(), 'Nothing saved.');

    // A page of another type forged: refused
    $values = $form->getPhpValues();
    $values['form']['jsonLdObjects'] = [$about->getId(), $news->getId()];
    $this->client->request('POST', $form->getUri(), $values);
    self::assertResponseStatusCodeSame(422);
    self::assertSame([$about->getId()], $this->find($other)->getObjectIds());

    // No page anymore: every page of the type, refused while the line of every page of the type exists (a double,
    // even disabled), saved once it is deleted
    $crawler = $this->client->request('GET', "/austral-admin/seo/json-ld/{$id}/edit");
    $form = $crawler->filter('form[name="form"]')->form();
    $values = $form->getPhpValues();
    $values['form']['jsonLdObjects'] = [];
    $crawler = $this->client->request('POST', $form->getUri(), $values);
    self::assertResponseStatusCodeSame(422);
    self::assertStringContainsString('Another structured data already has this target (the whole site, every page of the type or URL), this domain and this type.', $crawler->filter('form[name="form"]')->text());
    self::assertCount(2, $this->find($id)->getObjectIds());
    $this->doctrine()->clear();
    foreach ($this->doctrine()->getRepository(JsonLdMapping::class)->findBy(['typeKey' => 'faq_page', 'isEnabled' => false]) as $disabled)
    {
      $this->doctrine()->remove($disabled);
    }
    $this->doctrine()->flush();
    $this->client->request('POST', $form->getUri(), $values);
    self::assertResponseRedirects();
    self::assertSame([], $this->find($id)->getObjectIds());
    self::assertArrayHasKey('faq_page', $this->rows($alone, 'en'), 'Every page of the type.');
    self::assertSame(1, $this->doctrine()->getRepository(JsonLdMappingObject::class)->count([]), 'The rows of the pages removed.');
  }

  /**
   * Once created, a value forged for the target, the type of page, the type of JSON-LD (a type of page) or the page
   * (a URL) is ignored: the mapping keeps them, the rest of the form is saved.
   */
  public function testTheFixedFieldsIgnoreTheValuesForged(): void
  {
    $pricing = $this->page('Pricing');
    $contact = $this->page('Contact');
    $class = $this->mapping('article', Page::class);
    $french = $this->urlOf($pricing, 'fr');
    self::assertNotNull($french);
    $url = $this->mapping('event', Page::class, objectIds: [$pricing->getId()], url: $french->getId());
    $this->login('root');

    $crawler = $this->client->request('GET', "/austral-admin/seo/json-ld/{$class}/edit");
    $form = $crawler->filter('form[name="form"]')->form();
    $values = $form->getPhpValues();
    $values['form']['jsonLdTarget'] = 'site';
    $values['form']['objectClass'] = News::class;
    $values['form']['typeKey'] = 'event';
    $values['form']['jsonLdSource_headline'] = 'text';
    $values['form']['jsonLdText_headline'] = 'Saved';
    $this->client->request('POST', $form->getUri(), $values);
    self::assertResponseRedirects();
    $mapping = $this->find($class);
    self::assertSame(JsonLdMappingTarget::ObjectClass, $mapping->getTarget());
    self::assertSame(Page::class, $mapping->getObjectClass());
    self::assertSame('article', $mapping->getTypeKey());
    self::assertSame('Saved', $this->text($mapping, 'en', 'headline'), 'The rest is saved.');

    $crawler = $this->client->request('GET', "/austral-admin/seo/json-ld/{$url}/edit");
    $form = $crawler->filter('form[name="form"]')->form();
    self::assertCount(1, $crawler->filter('select[name="form[jsonLdObject]"][disabled]'), 'The page of the URL: read only.');
    $values = $form->getPhpValues();
    $values['form']['jsonLdTarget'] = 'class';
    $values['form']['jsonLdObject'] = $contact->getId();
    $values['form']['typeKey'] = 'article';
    $this->client->request('POST', $form->getUri(), $values);
    self::assertResponseRedirects();
    $mapping = $this->find($url);
    self::assertSame(JsonLdMappingTarget::Url, $mapping->getTarget());
    self::assertSame([$pricing->getId()], $mapping->getObjectIds());
    self::assertSame('event', $mapping->getTypeKey());
    self::assertSame($french->getId(), $mapping->getUrlParameter()?->getId());
  }

  /**
   * A URL: created with its type of page and its page (no page: refused with its message, nothing saved), without
   * URL: it applies to no page, the list shows "URL to choose"; then its URL is required, one of the URLs of its page
   * (a URL of another page forged is refused); saved, on this URL only (one language).
   */
  public function testAUrl(): void
  {
    $pricing = $this->page('Pricing');
    $contact = $this->page('Contact');
    $this->login('root');

    $crawler = $this->client->request('POST', '/austral-admin/seo/json-ld/new', $this->creation(['jsonLdTarget' => 'url', 'objectClass' => Page::class, 'typeKey' => 'event']));
    self::assertResponseStatusCodeSame(422);
    self::assertStringContainsString('Choose a page, then save to choose one of its URLs.', $crawler->filter('form[name="form"]')->text());
    self::assertEqualsCanonicalizing(['', $pricing->getId(), $contact->getId()], $this->options($crawler, 'form[jsonLdObject]'), 'The pages of the type sent.');
    self::assertCount(0, $crawler->filter('select[name="form[urlParameter]"]'), 'No URL at the creation.');
    self::assertSame([], $this->all(), 'Nothing saved.');
    $crawler = $this->client->request('POST', '/austral-admin/seo/json-ld/new', $this->creation(['jsonLdTarget' => 'url', 'typeKey' => 'event']));
    self::assertResponseStatusCodeSame(422);
    self::assertStringContainsString('Choose a type of page.', $crawler->filter('form[name="form"]')->text());

    $this->client->request('POST', '/austral-admin/seo/json-ld/new', $this->creation(['jsonLdTarget' => 'url', 'objectClass' => Page::class, 'jsonLdObject' => $pricing->getId(), 'typeKey' => 'event']));
    self::assertResponseRedirects();
    $mapping = $this->only('event');
    self::assertSame(JsonLdMappingTarget::Url, $mapping->getTarget());
    self::assertSame(Page::class, $mapping->getObjectClass());
    self::assertSame([$pricing->getId()], $mapping->getObjectIds(), 'Its page.');
    self::assertNull($mapping->getUrlParameter(), 'Its URL is chosen after the creation.');
    $id = $mapping->getId();
    self::assertArrayNotHasKey('event', $this->rows($pricing, 'en'), 'A URL to choose applies to no page.');
    self::assertArrayNotHasKey('event', $this->rows($pricing, 'fr'));
    $crawler = $this->client->request('GET', '/austral-admin/seo/json-ld');
    self::assertSame('URL to choose: Pricing', $crawler->filter("#list-seo-json-ld-objectClass-{$id}")->text());
    self::assertSame('0', $crawler->filter("#list-seo-json-ld-jsonLdPages-{$id}")->text());

    $french = $this->urlOf($pricing, 'fr');
    $english = $this->urlOf($pricing, 'en');
    self::assertNotNull($french);
    self::assertNotNull($english);
    $crawler = $this->client->request('GET', "/austral-admin/seo/json-ld/{$id}/edit");
    self::assertResponseIsSuccessful();
    self::assertSame($pricing->getId(), $crawler->filter('select[name="form[jsonLdObject]"][disabled] option[selected]')->attr('value'), 'Its page, read only.');
    self::assertEqualsCanonicalizing([$english->getId(), $french->getId()], array_values(array_filter($this->options($crawler, 'form[urlParameter]'))), 'The URLs of its page only.');
    self::assertCount(0, $crawler->filter('select[name="form[domainId]"]'), 'No domain on a URL.');
    $form = $crawler->filter('form[name="form"]')->form();
    $crawler = $this->client->submit($form);
    self::assertResponseStatusCodeSame(422, 'The URL is required.');
    self::assertSame('Choose a URL of the page.', trim($crawler->filter('#form_urlParameter_errors')->text()));

    $values = $form->getPhpValues();
    $values['form']['urlParameter'] = (string) $this->urlOf($contact, 'fr')?->getId();
    $this->client->request('POST', $form->getUri(), $values);
    self::assertResponseStatusCodeSame(422, 'A URL of another page.');
    self::assertNull($this->find($id)->getUrlParameter());

    $form['form[urlParameter]'] = $french->getId();
    $this->client->submit($form);
    self::assertResponseRedirects();
    self::assertSame($french->getId(), $this->find($id)->getUrlParameter()?->getId());
    self::assertArrayHasKey('event', $this->rows($pricing, 'fr'), 'On its URL.');
    self::assertArrayNotHasKey('event', $this->rows($pricing, 'en'), 'One language.');
    $crawler = $this->client->request('GET', '/austral-admin/seo/json-ld');
    self::assertStringStartsWith('URL: Pricing', $crawler->filter("#list-seo-json-ld-objectClass-{$id}")->text());
    self::assertSame('1', $crawler->filter("#list-seo-json-ld-jsonLdPages-{$id}")->text(), 'One page.');

    // A second mapping of the same URL and type: created (its URL is chosen after), then refused on the URL taken
    $this->client->request('POST', '/austral-admin/seo/json-ld/new', $this->creation(['jsonLdTarget' => 'url', 'objectClass' => Page::class, 'jsonLdObject' => $pricing->getId(), 'typeKey' => 'event']));
    self::assertResponseRedirects();
    $second = (string) preg_replace('#^.*/json-ld/([^/]+)/edit$#', '$1', (string) $this->client->getResponse()->headers->get('Location'));
    $crawler = $this->client->request('GET', "/austral-admin/seo/json-ld/{$second}/edit");
    $form = $crawler->filter('form[name="form"]')->form();
    $form['form[urlParameter]'] = $french->getId();
    $crawler = $this->client->submit($form);
    self::assertResponseStatusCodeSame(422);
    self::assertStringContainsString('Another structured data already has this target', $crawler->filter('#form_urlParameter_errors')->text(), 'Under the URL.');
  }

  /**
   * The target changed during the creation (without JavaScript: the fields of the target chosen before sent with
   * it): the fields of another target are accepted and ignored, never saved.
   */
  public function testTheFieldsOfAnotherTargetAreIgnoredAtTheCreation(): void
  {
    $pricing = $this->page('Pricing');
    $this->login('root');

    $this->client->request('POST', '/austral-admin/seo/json-ld/new', $this->creation(['jsonLdTarget' => 'site', 'objectClass' => Page::class, 'jsonLdObject' => $pricing->getId(), 'jsonLdObjects' => [$pricing->getId()], 'typeKey' => 'website']));
    self::assertResponseRedirects();
    $site = $this->only('website');
    self::assertSame(JsonLdMappingTarget::Site, $site->getTarget());
    self::assertNull($site->getObjectClass());
    self::assertSame([], $site->getObjectIds());

    $this->client->request('POST', '/austral-admin/seo/json-ld/new', $this->creation(['jsonLdTarget' => 'class', 'objectClass' => Page::class, 'jsonLdObject' => $pricing->getId(), 'typeKey' => 'article']));
    self::assertResponseRedirects();
    $class = $this->only('article');
    self::assertSame(JsonLdMappingTarget::ObjectClass, $class->getTarget());
    self::assertSame([], $class->getObjectIds(), 'The page of a URL sent: ignored.');

    $this->client->request('POST', '/austral-admin/seo/json-ld/new', $this->creation(['jsonLdTarget' => 'url', 'objectClass' => Page::class, 'jsonLdObject' => $pricing->getId(), 'jsonLdObjects' => [], 'typeKey' => 'event']));
    self::assertResponseRedirects();
    $url = $this->only('event');
    self::assertSame(JsonLdMappingTarget::Url, $url->getTarget());
    self::assertSame([$pricing->getId()], $url->getObjectIds(), 'The pages chosen sent: ignored, the page of the URL kept.');
  }

  /**
   * Security, in the preview: a variable of the object written in the database in a mapping of the site (out of the
   * form) never comes out, even overridden by the pages chosen and by a URL (chain site → pages chosen → URL); the
   * values of the more precise mappings are read with the object.
   */
  public function testThePreviewNeverReadsTheObjectForTheSite(): void
  {
    $pricing = $this->page('Pricing');
    $french = $this->urlOf($pricing, 'fr');
    self::assertNotNull($french);
    $text = ['source' => 'text'];
    $siteTexts = ['description' => 'Site %object.name%', 'author' => 'Site %object.name%'];
    $this->mapping('article', null, ['headline' => ['source' => 'variable', 'variable' => 'object.name'], 'description' => $text, 'author' => $text], ['en' => $siteTexts, 'fr' => $siteTexts]);
    $pages = $this->mapping('article', Page::class, ['description' => $text], ['en' => ['description' => 'Chosen %object.name%'], 'fr' => ['description' => 'Choisie %object.name%']], objectIds: [$pricing->getId()]);
    $url = $this->mapping('article', Page::class, ['author' => $text], ['fr' => ['author' => 'URL %object.name%']], url: $french->getId());
    $this->login('root');

    $preview = $this->preview($pages);
    self::assertArrayNotHasKey('headline', $preview, 'The variable of the site: never the object.');
    self::assertSame('Chosen Pricing', $preview['description'] ?? null, 'The pages chosen: the object.');
    self::assertSame(['@type' => 'Person', 'name' => 'Site'], $preview['author'] ?? null, 'The text of the site: the variable of the object empty.');

    $preview = $this->preview($url);
    self::assertArrayNotHasKey('headline', $preview);
    self::assertSame('Choisie Pricing', $preview['description'] ?? null);
    self::assertSame(['@type' => 'Person', 'name' => 'URL Pricing'], $preview['author'] ?? null, 'The URL: the object.');
  }

  /**
   * The action "create" of a list filtered on a page prefills the type of page and this page as page chosen, from the
   * creation (?object=class#id), even for a page beyond the limit of the select of the pages; saved, a mapping of this
   * page only; the same page and type again: refused at the creation (422, the page named). An invalid value or an
   * object without URL is ignored: no page chosen, no select of the pages.
   */
  public function testCreateFromAListFilteredOnAPage(): void
  {
    for ($index = 0; $index < JsonLdMappingFields::CHOICES_LIMIT; ++$index)
    {
      $this->doctrine()->persist(new Page(\sprintf('Page %04d', $index)));
    }
    $this->doctrine()->flush();
    // Its path comes after the others ("z…"): beyond the limit of the select
    $last = $this->page('zz Last');
    $this->doctrine()->clear();
    $this->login('root');
    $value = Page::class.'#'.$last->getId();

    $crawler = $this->client->request('GET', '/austral-admin/seo/json-ld', [JsonLdMappingAdmin::FILTER_PARAMETER => ['default' => [JsonLdMappingAdmin::FILTER_OBJECT => $value]]]);
    self::assertResponseIsSuccessful();
    $create = $crawler->filter('a.austral-list-action--create');
    self::assertCount(1, $create);
    self::assertStringContainsString(JsonLdMappingAdmin::PARAMETER_OBJECT.'='.rawurlencode($value), (string) $create->attr('href'));

    $crawler = $this->client->request('GET', (string) $create->attr('href'));
    self::assertResponseIsSuccessful();
    $form = $crawler->filter('form[name="form"]')->form();
    self::assertSame('class', $form['form[jsonLdTarget]']->getValue());
    self::assertSame(Page::class, $form['form[objectClass]']->getValue());
    self::assertSame([$last->getId()], $form['form[jsonLdObjects]']->getValue(), 'This page chosen, beyond the limit.');
    self::assertCount(JsonLdMappingFields::CHOICES_LIMIT + 1, $this->options($crawler, 'form[jsonLdObjects][]'));
    $form['form[typeKey]'] = 'faq_page';
    $this->client->submit($form);
    self::assertResponseRedirects();
    $mapping = $this->only('faq_page');
    self::assertSame(JsonLdMappingTarget::ObjectClass, $mapping->getTarget());
    self::assertSame([$last->getId()], $mapping->getObjectIds());

    $crawler = $this->client->request('GET', (string) $create->attr('href'));
    $form = $crawler->filter('form[name="form"]')->form();
    $form['form[typeKey]'] = 'faq_page';
    $crawler = $this->client->submit($form);
    self::assertResponseStatusCodeSame(422, 'The same page and type.');
    self::assertStringContainsString('already has these pages: zz Last', $crawler->filter('form[name="form"]')->text());
    self::assertCount(1, $this->all());

    foreach (['Nope#1', Page::class, Page::class.'#', Page::class.'#999999', 'App\\Entity\\User#1'] as $invalid)
    {
      $crawler = $this->client->request('GET', '/austral-admin/seo/json-ld/new', [JsonLdMappingAdmin::PARAMETER_OBJECT => $invalid]);
      self::assertResponseIsSuccessful($invalid);
      self::assertSame('', $crawler->filter('form[name="form"]')->form()['form[objectClass]']->getValue(), $invalid);
      self::assertCount(0, $crawler->filter('select[name="form[jsonLdObjects][]"]'), $invalid);
      self::assertStringNotContainsString('(999999)', $crawler->filter('form[name="form"]')->text(), 'No label of fallback.');
    }
  }

  /**
   * The complete override of the pages chosen, in the module: every property is proposed (date, image, boolean,
   * sub-type), a fixed date, a sub-type and a boolean are saved, on the pages chosen in every language (the other
   * pages keep every page of the type); the type disabled on the pages chosen; a type absent of the type of page added
   * to a page (from the list filtered on it), for all its languages.
   */
  public function testTheCompleteOverrideOfThePagesChosen(): void
  {
    $page = $this->page('Pricing');
    $other = $this->page('Contact');
    $this->mapping('article', Page::class, ['headline' => ['source' => 'variable', 'variable' => 'object.name']]);
    $id = $this->mapping('article', Page::class, objectIds: [$page->getId()]);
    $this->login('root');

    $crawler = $this->client->request('GET', "/austral-admin/seo/json-ld/{$id}/edit");
    self::assertResponseIsSuccessful();
    $form = $crawler->filter('form[name="form"]')->form();
    $fields = array_keys($form->all());
    foreach (['headline', 'datePublished', 'author', 'image', 'isAccessibleForFree'] as $property)
    {
      self::assertContains("form[jsonLdSource_{$property}]", $fields, $property);
    }
    self::assertContains('form[subType]', $fields);
    self::assertNotContains('page.title', $this->options($crawler, 'form[jsonLdVariable_datePublished]'), 'The variables of the type of the property.');
    self::assertContains('object.name', $this->options($crawler, 'form[jsonLdVariable_headline]'), 'The variables of the objects of the type of page.');
    $form['form[jsonLdSource_datePublished]'] = 'text';
    $form['form[jsonLdText_datePublished]'] = '2026-12-23';
    $form['form[jsonLdSource_isAccessibleForFree]'] = 'text';
    $form['form[jsonLdText_isAccessibleForFree]'] = 'false';
    $form['form[subType]'] = 'NewsArticle';
    $this->client->submit($form);
    self::assertResponseRedirects();

    $mapping = $this->find($id);
    self::assertSame(['source' => 'text', 'value' => '2026-12-23'], $mapping->getPropertyValue('datePublished'));
    self::assertSame(['source' => 'text', 'value' => 'false'], $mapping->getPropertyValue('isAccessibleForFree'));
    self::assertSame('NewsArticle', $mapping->getSubType());
    foreach (['en', 'fr'] as $language)
    {
      $row = $this->rows($page, $language)['article'];
      self::assertSame('2026-12-23', $row->getValue('datePublished')?->text, "{$language}: the fixed date of the page chosen.");
      self::assertSame('NewsArticle', $row->subType, $language);
    }
    self::assertNull($this->rows($other, 'en')['article']->getValue('datePublished'), 'The other pages keep every page of the type.');

    // Disabled on the pages chosen
    $crawler = $this->client->request('GET', "/austral-admin/seo/json-ld/{$id}/edit");
    $form = $crawler->filter('form[name="form"]')->form();
    $form['form[isEnabled]'] = '0';
    $this->client->submit($form);
    self::assertResponseRedirects();
    self::assertFalse($this->find($id)->getIsEnabled());
    self::assertArrayNotHasKey('article', $this->rows($page, 'en'));
    self::assertArrayNotHasKey('article', $this->rows($page, 'fr'));
    self::assertArrayHasKey('article', $this->rows($other, 'en'), 'Disabled on the pages chosen only.');

    // A type added to a page
    $crawler = $this->client->request('GET', '/austral-admin/seo/json-ld/new', [JsonLdMappingAdmin::PARAMETER_OBJECT => Page::class.'#'.$page->getId()]);
    $form = $crawler->filter('form[name="form"]')->form();
    $form['form[typeKey]'] = 'faq_page';
    $this->client->submit($form);
    self::assertResponseRedirects();
    self::assertArrayHasKey('faq_page', $this->rows($page, 'en'));
    self::assertArrayHasKey('faq_page', $this->rows($page, 'fr'));
    self::assertArrayNotHasKey('faq_page', $this->rows($other, 'en'));
  }

  /**
   * The complete override of a URL (one language), in the module: every property (not only the texts), a fixed date,
   * a boolean, a sub-type over the pages chosen; a type disabled on the pages chosen enabled again on one URL (the most
   * precise level wins); a type disabled on one URL only.
   */
  public function testTheCompleteOverrideOfAUrl(): void
  {
    $page = $this->page('Pricing');
    $this->mapping('article', Page::class);
    $this->mapping('article', Page::class, [], [], enabled: false, objectIds: [$page->getId()]);
    $this->mapping('event', Page::class);
    $french = $this->urlOf($page, 'fr');
    $english = $this->urlOf($page, 'en');
    self::assertNotNull($french);
    self::assertNotNull($english);
    $article = $this->mapping('article', Page::class, url: $french->getId());
    $event = $this->mapping('event', Page::class, enabled: false, url: $english->getId());
    $this->login('root');
    self::assertArrayHasKey('article', $this->rows($page, 'fr'), 'Disabled on the page chosen, enabled on the French URL.');
    self::assertArrayNotHasKey('article', $this->rows($page, 'en'));
    self::assertArrayNotHasKey('event', $this->rows($page, 'en'), 'Disabled on the English URL only.');
    self::assertArrayHasKey('event', $this->rows($page, 'fr'));

    $crawler = $this->client->request('GET', "/austral-admin/seo/json-ld/{$article}/edit");
    self::assertResponseIsSuccessful();
    self::assertSame($french->getId(), $crawler->filter('select[name="form[urlParameter]"] option[selected]')->attr('value'));
    $form = $crawler->filter('form[name="form"]')->form();
    $fields = array_keys($form->all());
    foreach (['headline', 'datePublished', 'image', 'isAccessibleForFree'] as $property)
    {
      self::assertContains("form[jsonLdSource_{$property}]", $fields, "Every property on a URL: {$property}.");
    }
    $form['form[jsonLdSource_datePublished]'] = 'text';
    $form['form[jsonLdText_datePublished]'] = '2026-12-24';
    $form['form[jsonLdSource_isAccessibleForFree]'] = 'text';
    $form['form[jsonLdText_isAccessibleForFree]'] = 'true';
    $form['form[subType]'] = 'BlogPosting';
    $this->client->submit($form);
    self::assertResponseRedirects();

    $mapping = $this->find($article);
    self::assertSame($french->getId(), $mapping->getUrlParameter()?->getId());
    self::assertSame(['source' => 'text', 'value' => '2026-12-24'], $mapping->getPropertyValue('datePublished'));
    self::assertSame(['source' => 'text', 'value' => 'true'], $mapping->getPropertyValue('isAccessibleForFree'));
    $row = $this->rows($page, 'fr')['article'];
    self::assertSame('2026-12-24', $row->getValue('datePublished')?->text);
    self::assertSame('BlogPosting', $row->subType);

    // Enabled again on the English URL
    $crawler = $this->client->request('GET', "/austral-admin/seo/json-ld/{$event}/edit");
    $form = $crawler->filter('form[name="form"]')->form();
    $form['form[isEnabled]'] = '1';
    $this->client->submit($form);
    self::assertResponseRedirects();
    self::assertArrayHasKey('event', $this->rows($page, 'en'));
  }

  /**
   * "Duplicate" a mapping of pages chosen: the copy keeps its target, its type of page and its pages (rows of its
   * own), disabled; it cannot be saved while it has the same pages; with other pages, it is saved and enabled.
   */
  public function testDuplicateKeepsTheTargetAndThePages(): void
  {
    $pricing = $this->page('Pricing');
    $contact = $this->page('Contact');
    $id = $this->mapping('faq_page', Page::class, objectIds: [$pricing->getId()]);
    $this->login('root');

    $this->client->request('POST', "/austral-admin/seo/json-ld/{$id}/duplicate", ['_token' => $this->csrfToken('/austral-admin/seo/json-ld')]);
    self::assertResponseRedirects();
    $this->client->followRedirect();
    self::assertStringContainsString('The copy is disabled: change its pages before enabling it.', (string) $this->client->getResponse()->getContent());
    $copies = array_values(array_filter($this->all(), static fn (JsonLdMapping $mapping): bool => $mapping->getId() !== $id));
    self::assertCount(1, $copies);
    $copy = $copies[0];
    self::assertSame(JsonLdMappingTarget::ObjectClass, $copy->getTarget());
    self::assertSame(Page::class, $copy->getObjectClass());
    self::assertSame([$pricing->getId()], $copy->getObjectIds());
    self::assertFalse($copy->getIsEnabled());
    self::assertSame([$pricing->getId()], $this->find($id)->getObjectIds(), 'The source keeps its page.');
    self::assertSame(2, $this->doctrine()->getRepository(JsonLdMappingObject::class)->count([]), 'A row of its own.');

    $crawler = $this->client->request('GET', "/austral-admin/seo/json-ld/{$copy->getId()}/edit");
    $form = $crawler->filter('form[name="form"]')->form();
    $crawler = $this->client->submit($form);
    self::assertResponseStatusCodeSame(422);
    self::assertStringContainsString('already has these pages: Pricing', $crawler->filter('#form_jsonLdObjects_errors')->text());

    $form = $crawler->filter('form[name="form"]')->form();
    $this->choice($form, 'form[jsonLdObjects]')->select([$contact->getId()]);
    $form['form[isEnabled]'] = '1';
    $this->client->submit($form);
    self::assertResponseRedirects();
    $saved = $this->find($copy->getId());
    self::assertSame([$contact->getId()], $saved->getObjectIds());
    self::assertTrue($saved->getIsEnabled());
    self::assertSame([$pricing->getId()], $this->find($id)->getObjectIds());
  }

  /**
   * "Duplicate" a mapping of a URL: the copy keeps its page and its URL, disabled, with the message of a URL; it is
   * refused under its URL while it has the URL of its source, saved with another URL of the page.
   */
  public function testDuplicateAUrl(): void
  {
    $pricing = $this->page('Pricing');
    $french = $this->urlOf($pricing, 'fr');
    $english = $this->urlOf($pricing, 'en');
    self::assertNotNull($french);
    self::assertNotNull($english);
    $id = $this->mapping('event', Page::class, url: $french->getId());
    $this->login('root');

    $crawler = $this->client->request('GET', '/austral-admin/seo/json-ld');
    self::assertCount(1, $crawler->filter("[data-confirm-url=\"/austral-admin/seo/json-ld/{$id}/duplicate\"]"));
    $crawler = $this->client->request('GET', "/austral-admin/seo/json-ld/{$id}/edit");
    self::assertCount(1, $crawler->filter("form[action=\"/austral-admin/seo/json-ld/{$id}/duplicate\"]"), 'The action of the form.');
    $this->client->request('POST', "/austral-admin/seo/json-ld/{$id}/duplicate", ['_token' => $this->csrfToken('/austral-admin/seo/json-ld')]);
    self::assertResponseRedirects();
    $this->client->followRedirect();
    self::assertStringContainsString('The copy is disabled: choose another URL of the page before enabling it.', (string) $this->client->getResponse()->getContent());
    $copies = array_values(array_filter($this->all(), static fn (JsonLdMapping $mapping): bool => $mapping->getId() !== $id));
    self::assertCount(1, $copies);
    $copy = $copies[0];
    self::assertSame(JsonLdMappingTarget::Url, $copy->getTarget());
    self::assertSame([$pricing->getId()], $copy->getObjectIds());
    self::assertSame($french->getId(), $copy->getUrlParameter()?->getId());
    self::assertFalse($copy->getIsEnabled());

    $crawler = $this->client->request('GET', "/austral-admin/seo/json-ld/{$copy->getId()}/edit");
    $form = $crawler->filter('form[name="form"]')->form();
    $crawler = $this->client->submit($form);
    self::assertResponseStatusCodeSame(422);
    self::assertStringContainsString('Another structured data already has this target', $crawler->filter('#form_urlParameter_errors')->text(), 'Under the URL.');
    $form = $crawler->filter('form[name="form"]')->form();
    $form['form[urlParameter]'] = $english->getId();
    $form['form[isEnabled]'] = '1';
    $this->client->submit($form);
    self::assertResponseRedirects();
    self::assertSame($english->getId(), $this->find($copy->getId())->getUrlParameter()?->getId());
    self::assertTrue($this->find($copy->getId())->getIsEnabled());
  }

  /**
   * The filter of the list of an ItemList in the module: the relations of the class in a select (closed list), then
   * its objects in a select multiple; saved in the source of the list. A value that is not an object of the relation
   * is refused; the values are emptied when the relation or the class changes in the same POST (they were chosen for
   * the relation saved); a value saved that is not an object anymore is removed by the next save.
   */
  public function testTheFilterByARelationInTheModule(): void
  {
    $blog = $this->page('Blog');
    $news = $this->page('News');
    $id = $this->mapping('item_list', Page::class, [], [], ['class' => Page::class]);
    $this->login('root');

    $crawler = $this->client->request('GET', "/austral-admin/seo/json-ld/{$id}/edit");
    self::assertResponseIsSuccessful();
    self::assertSame(['', 'parent'], $this->options($crawler, 'form[listSourceFilterField]'), 'The relations of the class only.');
    $directions = $crawler->filter('select[name="form[listSourceOrderDirection]"] option')->each(static fn (Crawler $option): string => trim($option->text()));
    self::assertContains('Ascending', $directions, 'The directions translated (choices.jsonLd.orderDirection).');
    self::assertContains('Descending', $directions);
    $translator = static::getContainer()->get('translator');
    self::assertSame('Croissant', $translator->trans('choices.jsonLd.orderDirection.asc', [], 'austral', 'fr'));
    self::assertSame('Décroissant', $translator->trans('choices.jsonLd.orderDirection.desc', [], 'austral', 'fr'));
    $form = $crawler->filter('form[name="form"]')->form();
    $form['form[listSourceFilterField]'] = 'parent';
    $this->client->submit($form);
    self::assertResponseRedirects();

    $crawler = $this->client->request('GET', "/austral-admin/seo/json-ld/{$id}/edit");
    $values = $this->options($crawler, 'form[listSourceFilterValues][]');
    self::assertContains($blog->getId(), $values);
    self::assertContains($news->getId(), $values);
    $form = $crawler->filter('form[name="form"]')->form();
    $this->choice($form, 'form[listSourceFilterValues]')->select([$blog->getId(), $news->getId()]);
    $this->client->submit($form);
    self::assertResponseRedirects();

    $source = $this->find($id)->getListSource();
    self::assertSame('parent', $source['filterField'] ?? null);
    self::assertEqualsCanonicalizing([$blog->getId(), $news->getId()], $source['filterValues'] ?? null);

    $crawler = $this->client->request('GET', "/austral-admin/seo/json-ld/{$id}/edit");
    $form = $crawler->filter('form[name="form"]')->form();
    $this->choice($form, 'form[listSourceFilterField]')->disableValidation()->setValue('name');
    $this->client->submit($form);
    self::assertNotSame('name', $this->find($id)->getListSource()['filterField'] ?? null, 'A field out of the closed list is not saved.');

    // A value forged (not an object of the relation): refused
    $crawler = $this->client->request('GET', "/austral-admin/seo/json-ld/{$id}/edit");
    $form = $crawler->filter('form[name="form"]')->form();
    $values = $form->getPhpValues();
    $values['form']['listSourceFilterValues'] = [$blog->getId(), 'forged-id'];
    $this->client->request('POST', $form->getUri(), $values);
    self::assertResponseStatusCodeSame(422);
    self::assertEqualsCanonicalizing([$blog->getId(), $news->getId()], $this->find($id)->getListSource()['filterValues'] ?? null, 'Nothing changed.');

    // The relation emptied in the same POST: the values chosen for the relation saved are emptied
    $values = $form->getPhpValues();
    $values['form']['listSourceFilterField'] = '';
    $values['form']['listSourceFilterValues'] = [$blog->getId()];
    $this->client->request('POST', $form->getUri(), $values);
    self::assertResponseRedirects();
    $source = $this->find($id)->getListSource();
    self::assertNull($source['filterField'] ?? null);
    self::assertSame([], $source['filterValues'] ?? [], 'The relation changed: the values emptied.');

    // The class changed in the same POST: the values emptied too (two saves to change the relation)
    $this->listSource($id, ['class' => Page::class, 'filterField' => 'parent', 'filterValues' => [$blog->getId()]]);
    $crawler = $this->client->request('GET', "/austral-admin/seo/json-ld/{$id}/edit");
    $form = $crawler->filter('form[name="form"]')->form();
    self::assertSame([$blog->getId()], $form['form[listSourceFilterValues]']->getValue());
    $form['form[listSourceClass]'] = News::class;
    $this->client->submit($form);
    self::assertResponseRedirects();
    $source = $this->find($id)->getListSource();
    self::assertSame(News::class, $source['class'] ?? null);
    self::assertSame([], $source['filterValues'] ?? [], 'The class changed: the values emptied.');

    // A value saved that is not an object anymore: absent from the select, removed by the next save
    $this->listSource($id, ['class' => Page::class, 'filterField' => 'parent', 'filterValues' => [$blog->getId(), 'removed-id']]);
    $crawler = $this->client->request('GET', "/austral-admin/seo/json-ld/{$id}/edit");
    self::assertNotContains('removed-id', $this->options($crawler, 'form[listSourceFilterValues][]'));
    $this->client->submit($crawler->filter('form[name="form"]')->form());
    self::assertResponseRedirects();
    self::assertSame([$blog->getId()], $this->find($id)->getListSource()['filterValues'] ?? null);
  }

  /**
   * preview
   * The JSON-LD of the preview of the form of a mapping.
   *
   * @param string $id
   *
   * @return array<string, mixed>
   */
  private function preview(string $id): array
  {
    $crawler = $this->client->request('GET', "/austral-admin/seo/json-ld/{$id}/edit");
    self::assertResponseIsSuccessful();
    $pre = $crawler->filter('.field-row-json-ld-preview pre');
    self::assertCount(1, $pre);
    $json = json_decode($pre->text(), true, 512, \JSON_THROW_ON_ERROR);
    self::assertIsArray($json);

    return $json;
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
   * listSource
   * Writes the source of the list of a mapping in the database.
   *
   * @param string               $id
   * @param array<string, mixed> $listSource
   *
   * @return void
   */
  private function listSource(string $id, array $listSource): void
  {
    $mapping = $this->find($id);
    $mapping->setListSource($listSource);
    $this->doctrine()->flush();
    $this->doctrine()->clear();
  }

  /**
   * rows
   * The enabled mappings of a page in a language (a new request).
   *
   * @param Page   $page
   * @param string $language
   *
   * @return array<string, MappingRow>
   */
  private function rows(Page $page, string $language): array
  {
    $resolver = $this->resolver();
    $url = $this->urlOf($page, $language);
    self::assertNotNull($url);

    return $resolver->resolve(new JsonLdContext($url->getContext(), $url));
  }

  /**
   * rowsWithoutObject
   * The enabled mappings of a page without object (a search, a controller of the application), in English.
   *
   * @return array<string, MappingRow>
   */
  private function rowsWithoutObject(): array
  {
    return $this->resolver()->resolve(new JsonLdContext(new UrlContext(null, 'en'), null));
  }

  /**
   * resolver
   * The resolver of the mappings, reset (a new request).
   *
   * @return MappingResolver
   */
  private function resolver(): MappingResolver
  {
    $resolver = static::getContainer()->get(MappingResolver::class);
    self::assertInstanceOf(MappingResolver::class, $resolver);
    $resolver->reset();
    $this->doctrine()->clear();

    return $resolver;
  }

  /**
   * all
   * Every mapping, read again from the database.
   *
   * @return list<JsonLdMapping>
   */
  private function all(): array
  {
    $this->doctrine()->clear();

    return $this->doctrine()->getRepository(JsonLdMapping::class)->findAll();
  }

  /**
   * only
   * The only mapping of a type, read again from the database.
   *
   * @param string $typeKey
   *
   * @return JsonLdMapping
   */
  private function only(string $typeKey): JsonLdMapping
  {
    $this->doctrine()->clear();
    $mappings = $this->doctrine()->getRepository(JsonLdMapping::class)->findBy(['typeKey' => $typeKey]);
    self::assertCount(1, $mappings, $typeKey);

    return $mappings[0];
  }

  /**
   * find
   * A mapping read again from the database.
   *
   * @param string $id
   *
   * @return JsonLdMapping
   */
  private function find(string $id): JsonLdMapping
  {
    $this->doctrine()->clear();
    $mapping = $this->doctrine()->find(JsonLdMapping::class, $id);
    self::assertInstanceOf(JsonLdMapping::class, $mapping);

    return $mapping;
  }

  /**
   * mapping
   * A mapping saved, with its texts by language: the site (no class), a type of page (every page, or the pages
   * chosen) or a URL (its page).
   *
   * @param string                               $typeKey
   * @param string|null                          $objectClass
   * @param array<string, array<string, mixed>>  $values
   * @param array<string, array<string, string>> $texts       language => path => text
   * @param array<string, mixed>|null            $listSource
   * @param bool                                 $enabled
   * @param list<string>                         $objectIds   The pages chosen (a type of page), the page (a URL)
   * @param string|null                          $url         The identifier of the URL of a mapping of a URL
   *
   * @return string
   */
  private function mapping(string $typeKey, ?string $objectClass, array $values = [], array $texts = [], ?array $listSource = null, bool $enabled = true, array $objectIds = [], ?string $url = null): string
  {
    $mapping = new JsonLdMapping();
    $mapping->setCurrentLanguage('en');
    $mapping->createNewTranslateByLanguage();
    $mapping->setTarget(null !== $url ? JsonLdMappingTarget::Url : (null !== $objectClass ? JsonLdMappingTarget::ObjectClass : JsonLdMappingTarget::Site))->setObjectClass($objectClass);
    if (null !== $url)
    {
      $urlParameter = $this->doctrine()->find(UrlParameter::class, $url);
      self::assertInstanceOf(UrlParameter::class, $urlParameter);
      $mapping->setUrlParameter($urlParameter);
      $objectIds = [(string) $urlParameter->getObjectId()];
    }
    foreach ($objectIds as $objectId)
    {
      $mapping->addObject(new JsonLdMappingObject()->setObjectId($objectId));
    }
    $mapping->setTypeKey($typeKey)->setPropertyValues($values)->setListSource($listSource)->setIsEnabled($enabled);
    foreach ($texts as $language => $languageTexts)
    {
      $mapping->setCurrentLanguage($language);
      if (null === $mapping->getTranslateByLanguage($language))
      {
        $mapping->createNewTranslateByLanguage();
      }
      foreach ($languageTexts as $path => $text)
      {
        $mapping->setText($path, $text);
      }
    }
    $this->doctrine()->persist($mapping);
    $this->doctrine()->flush();
    $this->doctrine()->clear();

    return $mapping->getId();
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

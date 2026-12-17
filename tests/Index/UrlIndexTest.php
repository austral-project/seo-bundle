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

namespace Austral\SeoBundle\Tests\Index;

use Austral\Contracts\Enum\PublicationStatus;
use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Enum\UrlAccess;
use Austral\SeoBundle\Index\IndexedUrl;
use Austral\SeoBundle\Index\UrlIndex;
use Austral\SeoBundle\Tests\Fixtures\Entity\Document;
use Austral\SeoBundle\Tests\Fixtures\Entity\Page;
use Austral\SeoBundle\Tests\Fixtures\Entity\UrlParameter;
use Austral\SeoBundle\Tests\Fixtures\MultiDomainUrlContextProvider;
use Austral\SeoBundle\Tests\Fixtures\SeoKit;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;

/**
 * The compact index of the URLs of a context: loaded once (memory, then cache), dropped when the URLs are saved and
 * between two requests, with the access inherited from the protected parents.
 */
#[CoversClass(UrlIndex::class)]
#[CoversClass(IndexedUrl::class)]
final class UrlIndexTest extends TestCase
{
  public function testTheUrlOfAnObject(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('About');
    $kit->save();
    $url = $kit->url($page);
    self::assertInstanceOf(UrlParameter::class, $url);

    $indexedUrl = $kit->index->find(Page::class, $page->getId());

    self::assertInstanceOf(IndexedUrl::class, $indexedUrl);
    self::assertSame($url->getId(), $indexedUrl->getId());
    self::assertSame(Page::class, $indexedUrl->objectClass);
    self::assertSame($page->getId(), $indexedUrl->objectId);
    self::assertSame('about', $indexedUrl->getPath());
    self::assertSame('About', $indexedUrl->getName());
    self::assertSame(PublicationStatus::Published, $indexedUrl->getStatus());
    self::assertTrue($indexedUrl->isPublished());
    self::assertFalse($indexedUrl->isProtected());
    self::assertFalse($indexedUrl->isHomepage());
    self::assertSame(SeoKit::DEFAULT_LANGUAGE, $indexedUrl->getLanguage());
    self::assertNull($indexedUrl->getDomainId());
    self::assertSame(Page::class.'::'.$page->getId(), $indexedUrl->getObjectKey());
    self::assertEquals($indexedUrl, $kit->index->findByObject($page));
    self::assertEquals($indexedUrl, $kit->index->findById($url->getId()));
  }

  public function testNothingForAnObjectWithoutUrl(): void
  {
    $kit = new SeoKit();

    self::assertNull($kit->index->find(Page::class, 'unknown'));
    self::assertNull($kit->index->findByObject(new Document()));
    self::assertNull($kit->index->findByObject(new \stdClass()));
    self::assertNull($kit->index->findById('unknown'));
  }

  public function testTheIndexOfAContextIsLoadedOnce(): void
  {
    $kit = new SeoKit();
    $about = $kit->page('About');
    $contact = $kit->page('Contact');
    $kit->save();
    $kit->queries->clear();

    $kit->index->find(Page::class, $about->getId());
    $selects = \count($kit->queries->selects());
    $kit->index->find(Page::class, $contact->getId());
    $kit->index->findByObject($about);
    $kit->index->all($kit->context());

    self::assertGreaterThan(0, $selects);
    self::assertLessThanOrEqual(2, $selects, 'The URLs and their password lists.');
    self::assertCount($selects, $kit->queries->selects(), 'No query after the first load.');
  }

  public function testTheIndexIsKeptInTheCache(): void
  {
    $cache = new TagAwareAdapter(new ArrayAdapter());
    $kit = new SeoKit([], null, $cache);
    $page = $kit->page('About');
    $kit->save();
    $kit->index->find(Page::class, $page->getId());
    $kit->queries->clear();

    $other = new UrlIndex($kit->urlParameters, $kit->contextProvider, $kit->registry, $cache);

    self::assertSame('about', $other->find(Page::class, $page->getId())?->path);
    self::assertSame([], $kit->queries->selects(), 'Read from the cache.');
  }

  /**
   * The index is dropped when URLs are saved (postFlush), in the memory and in the cache.
   */
  public function testTheIndexIsInvalidatedWhenTheUrlsAreSaved(): void
  {
    $cache = new TagAwareAdapter(new ArrayAdapter());
    $kit = new SeoKit([], null, $cache);
    $page = $kit->page('About');
    $kit->save();
    self::assertSame('about', $kit->index->find(Page::class, $page->getId())?->path);

    $url = $kit->url($page);
    self::assertInstanceOf(UrlParameter::class, $url);
    $url->setPathLast('who-we-are');
    $kit->save();

    self::assertSame('who-we-are', $kit->index->find(Page::class, $page->getId())?->path);
    $other = new UrlIndex($kit->urlParameters, $kit->contextProvider, $kit->registry, $cache);
    self::assertSame('who-we-are', $other->find(Page::class, $page->getId())?->path);
  }

  public function testANewObjectIsInTheIndexAfterItIsSaved(): void
  {
    $kit = new SeoKit();
    $kit->page('About');
    $kit->save();
    self::assertCount(1, $kit->index->all($kit->context()));

    $page = $kit->page('Contact');
    $kit->save();

    self::assertSame('contact', $kit->index->find(Page::class, $page->getId())?->path);
  }

  public function testTheIndexIsInvalidatedWhenAPasswordListIsDeleted(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('Private');
    $kit->save();
    $list = $kit->passwordList('Customers', ['secret']);
    $kit->protect($page, [$list]);
    self::assertSame([$list->getId()], $kit->index->find(Page::class, $page->getId())?->passwordListIds);

    $list = $kit->doctrine->find($list::class, $list->getId());
    self::assertNotNull($list);
    $kit->doctrine->remove($list);
    $kit->save();

    self::assertSame([], $kit->index->find(Page::class, $page->getId())?->passwordListIds);
  }

  /**
   * kernel.reset: the next request reads the index again.
   */
  public function testResetDropsTheLoadedContexts(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('About');
    $kit->save();
    $kit->index->find(Page::class, $page->getId());
    // Changed without the flush of the bundle (another process)
    $kit->doctrine->getConnection()->executeStatement("UPDATE austral_seo_url_parameter SET path = 'changed'");
    self::assertSame('about', $kit->index->find(Page::class, $page->getId())?->path);

    $kit->index->reset();

    self::assertSame('changed', $kit->index->find(Page::class, $page->getId())?->path);
  }

  public function testTheUnpublishedUrlsAreInTheIndex(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('Draft');
    $kit->save();
    $url = $kit->url($page);
    self::assertInstanceOf(UrlParameter::class, $url);
    $url->setStatus(PublicationStatus::Draft);
    $kit->save();

    $indexedUrl = $kit->index->find(Page::class, $page->getId());
    self::assertSame(PublicationStatus::Draft, $indexedUrl?->getStatus());
    self::assertFalse($indexedUrl->isPublished());
  }

  /**
   * The protection of a parent is inherited by its sub-pages (with its password lists), not by a page whose path only
   * starts with the same characters; a protected sub-page keeps its own lists.
   */
  public function testTheProtectionIsInheritedByTheSubPages(): void
  {
    $kit = new SeoKit();
    $private = $kit->page('Private');
    $child = $kit->page('Child', $private);
    $grandChild = $kit->page('Grand child', $child);
    $ownList = $kit->page('Own list', $private);
    $sibling = $kit->page('Private area', null, 'private-area');
    $public = $kit->page('Public');
    $kit->save();
    $customers = $kit->passwordList('Customers', ['secret']);
    $partners = $kit->passwordList('Partners', ['other']);
    $kit->protect($private, [$customers]);
    $kit->protect($ownList, [$partners]);

    foreach ([$private, $child, $grandChild] as $page)
    {
      $indexedUrl = $kit->index->find(Page::class, $page->getId());
      self::assertSame(UrlAccess::Protected, $indexedUrl?->access, $page->getName());
      self::assertTrue($indexedUrl->isProtected());
      self::assertSame([$customers->getId()], $indexedUrl->passwordListIds, $page->getName());
    }
    self::assertSame([$partners->getId()], $kit->index->find(Page::class, $ownList->getId())?->passwordListIds);
    self::assertFalse($kit->index->find(Page::class, $sibling->getId())?->isProtected());
    self::assertFalse($kit->index->find(Page::class, $public->getId())?->isProtected());
    // The entity keeps its own access: the inheritance is in the index only
    self::assertSame(UrlAccess::Public, $kit->url($child)?->getAccess());
  }

  public function testAProtectedParentWithoutListIsInheritedWithoutList(): void
  {
    $kit = new SeoKit();
    $members = $kit->page('Members');
    $child = $kit->page('News', $members);
    $kit->save();
    $kit->protect($members);

    $indexedUrl = $kit->index->find(Page::class, $child->getId());
    self::assertTrue($indexedUrl?->isProtected());
    self::assertSame([], $indexedUrl->passwordListIds);
  }

  /**
   * The URLs of the same object in the other languages of its domain, in the order of the contexts.
   */
  public function testTheAlternatesAreTheOtherLanguagesOfTheDomain(): void
  {
    $contexts = [new UrlContext('a', 'fr'), new UrlContext('a', 'en'), new UrlContext('b', 'fr'), new UrlContext('a', 'de')];
    $provider = new MultiDomainUrlContextProvider($contexts);
    $kit = new SeoKit([], $provider);
    $page = $kit->page('Event');
    $provider->objectContexts = static fn (): array => [$contexts[0], $contexts[1], $contexts[2]];
    $kit->save();

    $indexedUrl = $kit->index->find(Page::class, $page->getId(), $contexts[0]);
    self::assertInstanceOf(IndexedUrl::class, $indexedUrl);

    $alternates = $kit->index->getAlternates($indexedUrl);
    self::assertCount(1, $alternates);
    self::assertSame('en', $alternates[0]->getLanguage());
    self::assertSame('a', $alternates[0]->getDomainId());
  }

  /**
   * findById() looks in the context given first, then in the other contexts.
   */
  public function testAUrlIsFoundByItsIdentifierInAnyContext(): void
  {
    $kit = new SeoKit(['languages' => ['fr', 'en']]);
    $page = $kit->page('About');
    $kit->save();
    $english = $kit->url($page, $kit->context('en'));
    self::assertInstanceOf(UrlParameter::class, $english);

    $indexedUrl = $kit->index->findById($english->getId(), $kit->context('fr'));

    self::assertSame('en', $indexedUrl?->getLanguage());
  }

  public function testTheCurrentContextByDefault(): void
  {
    $contexts = [new UrlContext(null, 'fr'), new UrlContext(null, 'en')];
    $provider = new MultiDomainUrlContextProvider($contexts);
    $kit = new SeoKit([], $provider);
    $page = $kit->page('About');
    $kit->save();

    $provider->current = $contexts[1];

    self::assertSame('en', $kit->index->find(Page::class, $page->getId())?->getLanguage());
    self::assertSame('en', $kit->index->findByObject($page)?->getLanguage());
  }

  /**
   * UrlParameterTrait: the URL of a loaded object from the index, without query, without creating anything.
   */
  public function testTheLoadedObjectsReadTheirUrlFromTheIndex(): void
  {
    $kit = new SeoKit(['languages' => ['fr', 'en']]);
    $page = $kit->page('About');
    $kit->save();
    $kit->index->all($kit->context('fr'));
    $kit->index->all($kit->context('en'));

    $page = $kit->doctrine->find(Page::class, $page->getId());
    self::assertInstanceOf(Page::class, $page);
    $kit->queries->clear();

    self::assertSame('about', $page->getUrlParameter()?->path);
    self::assertSame('en', $page->getUrlParameter($kit->context('en'))?->getLanguage());
    self::assertSame([], $kit->queries->selects());
    self::assertNull($page->getUrlParameter(new UrlContext('other', 'fr')));
  }

  public function testANewObjectHasNoUrlBeforeItIsSaved(): void
  {
    self::assertNull(new Page('New')->getUrlParameter());
  }

  public function testTheHomepageIsTheEmptyPath(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('Home', null, '');
    $kit->save();

    self::assertTrue($kit->index->find(Page::class, $page->getId())?->isHomepage());
  }
}

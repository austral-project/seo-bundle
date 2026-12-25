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

namespace Austral\SeoBundle\Tests\Generator;

use Austral\Contracts\Entity\EntityInterface;
use Austral\Contracts\Enum\PublicationStatus;
use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Event\TreePageParentEvent;
use Austral\SeoBundle\Exception\InvalidTreePageParentException;
use Austral\SeoBundle\Generator\UrlParameterGenerator;
use Austral\SeoBundle\Listener\DoctrineListener;
use Austral\SeoBundle\Tests\Fixtures\Entity\Document;
use Austral\SeoBundle\Tests\Fixtures\Entity\News;
use Austral\SeoBundle\Tests\Fixtures\Entity\Page;
use Austral\SeoBundle\Tests\Fixtures\Entity\Product;
use Austral\SeoBundle\Tests\Fixtures\Entity\ProductTranslate;
use Austral\SeoBundle\Tests\Fixtures\Entity\UrlParameter;
use Austral\SeoBundle\Tests\Fixtures\MultiDomainUrlContextProvider;
use Austral\SeoBundle\Tests\Fixtures\SeoKit;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The URLs are generated when the objects are written (flush), never when they are read: one URL by context of the
 * object, a path "<parent>/<slug>" unique in its context, the paths of the descendants following their parent, the
 * copy of an object unpublished.
 */
#[CoversClass(UrlParameterGenerator::class)]
#[CoversClass(DoctrineListener::class)]
#[CoversClass(TreePageParentEvent::class)]
final class UrlParameterGeneratorTest extends TestCase
{
  public function testANewObjectGetsItsUrlWhenItIsSaved(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('Hello World');
    $kit->save();

    $url = $kit->url($page);
    self::assertInstanceOf(UrlParameter::class, $url);
    self::assertSame('hello-world', $url->getPath());
    self::assertSame('hello-world', $url->getPathLast());
    self::assertSame('Hello World', $url->getName());
    self::assertSame(Page::class, $url->getObjectClass());
    self::assertSame($page->getId(), $url->getObjectId());
    self::assertNull($url->getDomainId());
    self::assertSame(SeoKit::DEFAULT_LANGUAGE, $url->getLanguage());
    self::assertSame(PublicationStatus::Published, $url->getStatus());
    self::assertFalse($url->getIsCreate());
  }

  /**
   * Reading an object never creates its URL (3.1 created it on postLoad): it is created when the object is written.
   */
  public function testReadingAnObjectDoesNotCreateItsUrl(): void
  {
    $kit = new SeoKit();
    $kit->doctrine->getConnection()->insert('test_page', ['id' => 'page-1', 'name' => 'Legacy', 'slug' => null, 'parent_id' => null]);

    $page = $kit->doctrine->find(Page::class, 'page-1');
    self::assertInstanceOf(Page::class, $page);
    self::assertNull($page->getUrlParameter());
    $kit->doctrine->flush();
    self::assertSame([], $kit->paths());

    $page = $kit->doctrine->find(Page::class, 'page-1');
    self::assertInstanceOf(Page::class, $page);
    $page->setName('Legacy page');
    $kit->save();
    self::assertSame(['Legacy page' => 'legacy-page'], $kit->paths());
  }

  public function testAnObjectWithoutUrlParameterObjectHasNoUrl(): void
  {
    $kit = new SeoKit();
    $kit->doctrine->persist(new Document());
    $kit->save();

    self::assertSame([], $kit->paths());
  }

  /**
   * Without methodGenerateLastPath nor methodUrlName: __toString() of the object.
   */
  public function testTheNameAndTheSlugComeFromToStringByDefault(): void
  {
    $kit = new SeoKit();
    $news = new News('Big News');
    $kit->doctrine->persist($news);
    $kit->save();

    self::assertSame(['Big News' => 'big-news'], $kit->paths());
  }

  public function testTheSlugIsUniqueInItsContext(): void
  {
    $kit = new SeoKit();
    $kit->page('About', null, 'about');
    $kit->save();
    $kit->page('About 2', null, 'about');
    $kit->page('About 3', null, 'about');
    $kit->save();

    self::assertSame(['About' => 'about', 'About 2' => 'about-2', 'About 3' => 'about-3'], $kit->paths());
  }

  /**
   * A path that only starts with the slug ("about-us") does not take it.
   */
  public function testAPathStartingWithTheSlugDoesNotTakeIt(): void
  {
    $kit = new SeoKit();
    $kit->page('About us', null, 'about-us');
    $kit->save();
    $kit->page('About', null, 'about');
    $kit->save();

    self::assertSame(['About' => 'about', 'About us' => 'about-us'], $kit->paths());
  }

  public function testTheSameSlugInTwoLanguagesIsNotADuplicate(): void
  {
    $kit = new SeoKit(['languages' => ['fr', 'en']]);
    $page = $kit->page('About');
    $kit->save();

    self::assertSame('about', $kit->url($page, $kit->context('fr'))?->getPath());
    self::assertSame('about', $kit->url($page, $kit->context('en'))?->getPath());
  }

  public function testThePathIsTheParentPathThenTheSlug(): void
  {
    $kit = new SeoKit();
    $products = $kit->page('Products');
    $shoes = $kit->page('Shoes', $products);
    $kit->page('Running', $shoes);
    $kit->save();

    self::assertSame(['Products' => 'products', 'Running' => 'products/shoes/running', 'Shoes' => 'products/shoes'], $kit->paths());
  }

  /**
   * The parent saved in the same flush, after its child: its URL is generated first.
   */
  public function testTheUrlOfTheParentIsGeneratedFirst(): void
  {
    $kit = new SeoKit();
    $products = new Page('Products');
    $kit->doctrine->persist(new Page('Shoes', $products));
    $kit->doctrine->persist($products);
    $kit->save();

    self::assertSame(['Products' => 'products', 'Shoes' => 'products/shoes'], $kit->paths());
  }

  public function testTheSlugIsUniqueUnderItsParentOnly(): void
  {
    $kit = new SeoKit();
    $women = $kit->page('Women');
    $men = $kit->page('Men');
    $kit->page('Shoes W', $women, 'shoes');
    $kit->page('Shoes M', $men, 'shoes');
    $kit->page('Shoes', null, 'shoes');
    $kit->save();

    self::assertSame([
      'Men' => 'men',
      'Shoes' => 'shoes',
      'Shoes M' => 'men/shoes',
      'Shoes W' => 'women/shoes',
      'Women' => 'women',
    ], $kit->paths());
  }

  /**
   * 3.1: the URL is kept when the name of the object changes, only its name follows.
   */
  public function testTheNameChangesButThePathIsKept(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('Contact');
    $kit->save();

    $page = $kit->doctrine->find(Page::class, $page->getId());
    self::assertInstanceOf(Page::class, $page);
    $page->setName('Contact us');
    $kit->save();

    self::assertSame(['Contact us' => 'contact'], $kit->paths());
    self::assertSame([], $kit->redirections());
  }

  /**
   * The descendants follow the path of their parent, each with its automatic redirection.
   */
  public function testTheDescendantsFollowTheNewPathOfTheirParent(): void
  {
    $kit = new SeoKit();
    $products = $kit->page('Products');
    $shoes = $kit->page('Shoes', $products);
    $kit->page('Running', $shoes);
    $kit->page('Productsale', null, 'products-sale');
    $kit->save();

    $url = $kit->url($products);
    self::assertInstanceOf(UrlParameter::class, $url);
    $url->setPathLast('catalog');
    $kit->save();

    self::assertSame([
      'Products' => 'catalog',
      'Productsale' => 'products-sale',
      'Running' => 'catalog/shoes/running',
      'Shoes' => 'catalog/shoes',
    ], $kit->paths());
    self::assertSame([
      'products => catalog',
      'products/shoes => catalog/shoes',
      'products/shoes/running => catalog/shoes/running',
    ], $kit->redirections());
  }

  public function testAPageMovedUnderAnotherParentTakesItsPath(): void
  {
    $kit = new SeoKit();
    $women = $kit->page('Women');
    $men = $kit->page('Men');
    $shoes = $kit->page('Shoes', $women);
    $kit->page('Boots', $shoes);
    $kit->save();

    $shoes = $kit->doctrine->find(Page::class, $shoes->getId());
    $men = $kit->doctrine->find(Page::class, $men->getId());
    self::assertInstanceOf(Page::class, $shoes);
    self::assertInstanceOf(Page::class, $men);
    $shoes->setParent($men);
    $kit->save();

    self::assertSame(['Boots' => 'men/shoes/boots', 'Men' => 'men', 'Shoes' => 'men/shoes', 'Women' => 'women'], $kit->paths());
    self::assertSame(['women/shoes => men/shoes', 'women/shoes/boots => men/shoes/boots'], $kit->redirections());
  }

  /**
   * The last segment changed in the module of the URLs: a free one is unique too.
   */
  public function testTheLastSegmentChangedWithoutItsObjectStaysUnique(): void
  {
    $kit = new SeoKit();
    $kit->page('News', null, 'news');
    $page = $kit->page('Blog');
    $kit->save();

    $url = $kit->url($page);
    self::assertInstanceOf(UrlParameter::class, $url);
    $url->setPathLast('News');
    $kit->save();

    self::assertSame(['Blog' => 'news-2', 'News' => 'news'], $kit->paths());
  }

  /**
   * An empty last segment in the module of the URLs: the saved one is kept (the object is not there to make it).
   */
  public function testAnEmptyLastSegmentWithoutItsObjectKeepsTheSavedOne(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('Blog');
    $kit->save();

    $url = $kit->url($page);
    self::assertInstanceOf(UrlParameter::class, $url);
    $url->setPathLast('');
    $kit->save();

    self::assertSame('blog', $kit->url($page)?->getPath());
    self::assertSame('blog', $kit->url($page)->getPathLast());
  }

  public function testTheCopyOfAnObjectIsUnpublishedWithACopySlug(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('About');
    $kit->save();
    $url = $kit->url($page);
    self::assertInstanceOf(UrlParameter::class, $url);
    $url->setSeoTitle('About us')->setSeoDescription('Who we are');
    $kit->save();

    $source = $kit->doctrine->find(Page::class, $page->getId());
    self::assertInstanceOf(Page::class, $source);
    $copy = $kit->pages->duplicate($source);
    $kit->doctrine->persist($copy);
    $kit->pages->flush();
    $secondCopy = $kit->pages->duplicate($source);
    $kit->doctrine->persist($secondCopy);
    $kit->pages->flush();

    $copyUrl = $kit->url($copy);
    self::assertInstanceOf(UrlParameter::class, $copyUrl);
    self::assertSame('about-copy', $copyUrl->getPath());
    self::assertSame(PublicationStatus::Unpublished, $copyUrl->getStatus());
    self::assertSame('About us', $copyUrl->getSeoTitle());
    self::assertSame('Who we are', $copyUrl->getSeoDescription());
    self::assertNotSame($url->getId(), $copyUrl->getId());
    self::assertSame('about-copy-2', $kit->url($secondCopy)?->getPath());
    // The source is untouched
    self::assertSame('about', $kit->url($page)?->getPath());
    self::assertSame(PublicationStatus::Published, $kit->url($page)->getStatus());
  }

  public function testTheUrlsOfADeletedObjectAreDeleted(): void
  {
    $kit = new SeoKit(['languages' => ['fr', 'en']]);
    $page = $kit->page('About');
    $kit->page('Contact');
    $kit->save();

    $page = $kit->doctrine->find(Page::class, $page->getId());
    self::assertInstanceOf(Page::class, $page);
    $kit->doctrine->remove($page);
    $kit->save();

    self::assertSame(['Contact' => 'contact'], $kit->paths($kit->context('fr')));
    self::assertSame(['Contact' => 'contact'], $kit->paths($kit->context('en')));
  }

  /**
   * The path of a deleted object is free again once it is deleted (in the same flush, the row is still in the
   * database when the new path is chosen: Doctrine inserts before it deletes).
   */
  public function testThePathOfADeletedObjectIsFree(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('About');
    $kit->save();
    $page = $kit->doctrine->find(Page::class, $page->getId());
    self::assertInstanceOf(Page::class, $page);
    $kit->doctrine->remove($page);
    $kit->save();
    $kit->page('About');
    $kit->save();

    self::assertSame(['About' => 'about'], $kit->paths());
  }

  /**
   * An object for all the domains: one URL by domain, the same path.
   */
  public function testAnObjectForAllTheDomainsHasOneUrlByDomain(): void
  {
    $contexts = [new UrlContext('a', 'fr'), new UrlContext('b', 'fr')];
    $kit = new SeoKit([], new MultiDomainUrlContextProvider($contexts));
    $page = $kit->page('Event');
    $kit->save();

    $first = $kit->url($page, $contexts[0]);
    $second = $kit->url($page, $contexts[1]);
    self::assertSame('event', $first?->getPath());
    self::assertSame('event', $second?->getPath());
    self::assertSame('a', $first->getDomainId());
    self::assertSame('b', $second->getDomainId());
    self::assertNotSame($first->getId(), $second->getId());
  }

  /**
   * The slug of a domain does not change the slug of another one.
   */
  public function testTheSlugIsUniqueByDomain(): void
  {
    $contexts = [new UrlContext('a', 'fr'), new UrlContext('b', 'fr')];
    $provider = new MultiDomainUrlContextProvider($contexts);
    $kit = new SeoKit([], $provider);
    $provider->objectContexts = static fn (): array => [$contexts[0]];
    $kit->page('Event A');
    $kit->save();
    $provider->objectContexts = null;
    $page = $kit->page('Event');
    $kit->save();

    self::assertSame('event', $kit->url($page, $contexts[1])?->getPath());
  }

  /**
   * An object of several domains: the same last segment at the creation, made unique in each domain ("event" on A,
   * "event-3" on B when "event" and "event-2" are taken on B).
   */
  public function testTheLastSegmentIsUniqueInEachDomain(): void
  {
    $contexts = [new UrlContext('a', 'fr'), new UrlContext('b', 'fr')];
    $provider = new MultiDomainUrlContextProvider($contexts);
    $kit = new SeoKit([], $provider);
    $provider->objectContexts = static fn (): array => [$contexts[1]];
    $kit->page('Event B', null, 'event');
    $kit->page('Event B 2', null, 'event-2');
    $kit->save();
    $provider->objectContexts = null;

    $page = $kit->page('Event');
    $kit->save();

    self::assertSame('event', $kit->url($page, $contexts[0])?->getPath());
    self::assertSame('event-3', $kit->url($page, $contexts[1])?->getPath());
  }

  /**
   * Each domain and each language has its own URL: the last segment changed in one context changes neither the other
   * domains nor the other languages; the redirection is in this context only.
   */
  public function testTheLastSegmentChangedInOneContextOnly(): void
  {
    $contexts = [new UrlContext('a', 'fr'), new UrlContext('b', 'fr'), new UrlContext('a', 'en')];
    $kit = new SeoKit([], new MultiDomainUrlContextProvider($contexts));
    $page = $kit->page('Event');
    $kit->save();

    $url = $kit->url($page, $contexts[0]);
    self::assertInstanceOf(UrlParameter::class, $url);
    $url->setPathLast('festival');
    $kit->save();

    self::assertSame('festival', $kit->url($page, $contexts[0])?->getPath());
    self::assertSame('event', $kit->url($page, $contexts[1])?->getPath());
    self::assertSame('event', $kit->url($page, $contexts[2])?->getPath());
    self::assertSame(['event => festival'], $kit->redirections($contexts[0]));
    self::assertSame([], $kit->redirections($contexts[1], false));
    self::assertSame([], $kit->redirections($contexts[2], false));
  }

  /**
   * The paths of the sub-pages follow their parent in its context only.
   */
  public function testTheCascadeStaysInItsContext(): void
  {
    $contexts = [new UrlContext('a', 'fr'), new UrlContext('b', 'fr')];
    $kit = new SeoKit([], new MultiDomainUrlContextProvider($contexts));
    $parent = $kit->page('Events');
    $child = $kit->page('Summer', $parent);
    $kit->save();

    $url = $kit->url($parent, $contexts[1]);
    self::assertInstanceOf(UrlParameter::class, $url);
    $url->setPathLast('agenda');
    $kit->save();

    self::assertSame('events/summer', $kit->url($child, $contexts[0])?->getPath());
    self::assertSame('agenda/summer', $kit->url($child, $contexts[1])?->getPath());
    self::assertSame([], $kit->redirections($contexts[0], false));
    self::assertSame(['events => agenda', 'events/summer => agenda/summer'], $kit->redirections($contexts[1]));
  }

  /**
   * The allocator of the paths: the first free last segment of a URL under its parent, in its context only.
   */
  public function testThePathAllocator(): void
  {
    $contexts = [new UrlContext('a', 'fr'), new UrlContext('b', 'fr')];
    $provider = new MultiDomainUrlContextProvider($contexts);
    $provider->objectContexts = static fn (): array => [$contexts[0]];
    $kit = new SeoKit([], $provider);
    $kit->page('News', null, 'news');
    $kit->save();
    $row = new UrlParameter();
    $row->setDomainId('a')->setLanguage('fr');
    $other = new UrlParameter();
    $other->setDomainId('b')->setLanguage('fr');

    self::assertSame('news-2', $kit->pathAllocator->allocate($row, '', 'news'));
    self::assertSame('news', $kit->pathAllocator->allocate($row, 'blog', 'news'), 'Free under another parent.');
    self::assertSame('news', $kit->pathAllocator->allocate($other, '', 'news'), 'Free in another domain.');

    $kit->pathAllocator->reserve($row, 'news-2');
    $second = new UrlParameter();
    $second->setDomainId('a')->setLanguage('fr');
    self::assertSame('news-3', $kit->pathAllocator->allocate($second, '', 'news'), 'Reserved in memory.');
    self::assertSame('news-2', $kit->pathAllocator->allocate($row, '', 'news-2'), 'Its own path is free for itself.');

    $kit->pathAllocator->release($row);
    self::assertSame('news-2', $kit->pathAllocator->allocate($second, '', 'news'));
    $kit->pathAllocator->reserve($row, 'news-2');
    $kit->pathAllocator->reset();
    self::assertSame('news-2', $kit->pathAllocator->allocate($second, '', 'news'), 'reset() frees the reservations.');
    self::assertSame('blog/news', $kit->pathAllocator->join('blog', 'news'));
    self::assertSame('blog', $kit->pathAllocator->join('blog', ''));
    self::assertSame('news', $kit->pathAllocator->join('', 'news'));
  }

  /**
   * A URL whose values do not change is not written again (nor its index dropped).
   */
  public function testAnUnchangedUrlIsNotWrittenAgain(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('About');
    $kit->save();
    $page = $kit->doctrine->find(Page::class, $page->getId());
    self::assertInstanceOf(Page::class, $page);
    $kit->index->find(Page::class, $page->getId());
    $kit->queries->clear();

    // The slug of the object is only read when the URL has no last segment
    $page->setSlug('other');
    $kit->save();

    $writes = array_filter($kit->queries->queries, static fn (string $sql): bool => str_contains($sql, 'austral_seo_url_parameter') && !str_starts_with(ltrim($sql), 'SELECT'));
    self::assertSame([], array_values($writes));
    $kit->queries->clear();
    $kit->index->find(Page::class, $page->getId());
    self::assertSame([], $kit->queries->selects(), 'The index is kept.');
  }

  /**
   * The provider decides which parents are allowed (an object for all the domains under an object of one domain is
   * refused): the flush fails.
   */
  public function testAParentRefusedByTheProviderFailsTheFlush(): void
  {
    $contexts = [new UrlContext('a', 'fr'), new UrlContext('b', 'fr')];
    $provider = new MultiDomainUrlContextProvider($contexts);
    $provider->allowedParent = static fn (EntityInterface $object, EntityInterface $parent): bool => !$parent instanceof Page || 'Domain A only' !== $parent->getName();
    $kit = new SeoKit([], $provider);
    $parent = $kit->page('Domain A only');
    $kit->page('For all', $parent);

    $this->expectException(InvalidTreePageParentException::class);
    $this->expectExceptionMessageMatches('/cannot belong to the page/');
    $kit->doctrine->flush();
  }

  public function testAParentAllowedByTheProviderGivesItsPathInEachDomain(): void
  {
    $contexts = [new UrlContext('a', 'fr'), new UrlContext('b', 'fr')];
    $provider = new MultiDomainUrlContextProvider($contexts);
    $provider->allowedParent = static fn (): bool => true;
    $kit = new SeoKit([], $provider);
    $parent = $kit->page('Events');
    $child = $kit->page('Summer', $parent);
    $kit->save();

    self::assertSame('events/summer', $kit->url($child, $contexts[0])?->getPath());
    self::assertSame('events/summer', $kit->url($child, $contexts[1])?->getPath());
  }

  /**
   * The parent is asked to the other bundles only for an object without parent in memory for the domain.
   */
  public function testTheParentIsAskedOnlyWithoutParentInMemory(): void
  {
    $kit = new SeoKit();
    $asked = $this->askedNews($kit);
    $blog = $kit->page('Blog');
    $withParent = new News('With parent');
    $withParent->addTreePageParent($blog);
    $withoutParent = new News('Without parent');
    $kit->doctrine->persist($withParent);
    $kit->doctrine->persist($withoutParent);
    $kit->save();

    self::assertSame(['Without parent'], $asked->getArrayCopy());
    self::assertSame(['Blog' => 'blog', 'With parent' => 'blog/with-parent', 'Without parent' => 'without-parent'], $kit->paths());
  }

  /**
   * The parent given by a listener gives its path and is kept on the object: it is not asked again for the other
   * contexts of the same domain.
   */
  public function testTheParentGivenByAListenerIsUsedAndKept(): void
  {
    $kit = new SeoKit(['languages' => ['fr', 'en']]);
    $blog = $kit->page('Blog');
    $asked = $this->askedNews($kit, static fn (TreePageParentEvent $event): TreePageParentEvent => $event->setParent($blog));
    $news = new News('Big News');
    $kit->doctrine->persist($news);
    $kit->save();

    self::assertSame(['Big News'], $asked->getArrayCopy(), 'Asked once for the two languages.');
    self::assertSame($blog, $news->getTreePageParent());
    self::assertSame('blog/big-news', $kit->url($news, $kit->context('fr'))?->getPath());
    self::assertSame('blog/big-news', $kit->url($news, $kit->context('en'))?->getPath());
  }

  /**
   * The event gives the object and the context: a parent by domain, kept by domain.
   */
  public function testTheParentGivenByAListenerInEachDomain(): void
  {
    $contexts = [new UrlContext('a', 'fr'), new UrlContext('b', 'fr')];
    $kit = new SeoKit([], new MultiDomainUrlContextProvider($contexts));
    $parents = ['a' => $kit->page('Events'), 'b' => $kit->page('Agenda')];
    $this->askedNews($kit, static fn (TreePageParentEvent $event): TreePageParentEvent => $event->setParent($parents[$event->getContext()->domainId ?? ''] ?? null));
    $news = new News('Summer');
    $kit->doctrine->persist($news);
    $kit->save();

    self::assertSame('events/summer', $kit->url($news, $contexts[0])?->getPath());
    self::assertSame('agenda/summer', $kit->url($news, $contexts[1])?->getPath());
    self::assertSame($parents['a'], $news->getTreePageParent('a'));
    self::assertSame($parents['b'], $news->getTreePageParent('b'));
  }

  /**
   * The parent given by a listener is checked by the provider as the others.
   */
  public function testAParentGivenByAListenerAndRefusedFailsTheFlush(): void
  {
    $contexts = [new UrlContext('a', 'fr'), new UrlContext('b', 'fr')];
    $provider = new MultiDomainUrlContextProvider($contexts);
    $provider->allowedParent = static fn (EntityInterface $object, EntityInterface $parent): bool => !$object instanceof News;
    $kit = new SeoKit([], $provider);
    $parent = $kit->page('Domain A only');
    $this->askedNews($kit, static fn (TreePageParentEvent $event): TreePageParentEvent => $event->setParent($parent));
    $news = new News('For all');
    $kit->doctrine->persist($news);

    try
    {
      $kit->doctrine->flush();
      self::fail('The parent is refused.');
    }
    catch (InvalidTreePageParentException $exception)
    {
      self::assertStringContainsString('cannot belong to the page', $exception->getMessage());
    }
    self::assertNull($news->getTreePageParent('a'), 'A parent refused is not kept.');
  }

  /**
   * Without listener (or without answer), nothing changes: the object has no parent.
   */
  public function testWithoutListenerTheObjectHasNoParent(): void
  {
    $kit = new SeoKit();
    $news = new News('Big News');
    $kit->doctrine->persist($news);
    $kit->save();

    self::assertNull($news->getTreePageParent());
    self::assertSame(['Big News' => 'big-news'], $kit->paths());
  }

  /**
   * The SEO form of an object prepares its URLs before it is saved: the values given are kept by the generation.
   */
  public function testThePreparedUrlsKeepTheValuesOfTheForm(): void
  {
    $kit = new SeoKit();
    $page = new Page('Offer');
    $rows = $kit->generator->prepare($page);

    self::assertCount(1, $rows);
    $row = $rows[$kit->context()->getKey()];
    self::assertSame('Offer', $row->getName());
    self::assertSame('', $row->getPath());
    self::assertSame([$row], $kit->generator->getPendingRows($page));
    self::assertSame($page, $kit->generator->getPendingObject($row));
    self::assertSame($rows, $kit->generator->prepare($page), 'The same rows when the form is built again.');

    $row->setPathLast('special-offer')->setSeoTitle('Our offer');
    $kit->doctrine->persist($page);
    $kit->doctrine->persist($row);
    $kit->save();

    $url = $kit->url($page);
    self::assertSame('special-offer', $url?->getPath());
    self::assertSame('Our offer', $url->getSeoTitle());
    self::assertSame([], $kit->generator->getPendingRows($page));
  }

  /**
   * An object created then saved in the request is still "new" (getIsCreate()): its saved URL is prepared again, not a
   * second one (refused by the unique index of the URLs).
   */
  public function testTheUrlsOfAnObjectJustSavedArePreparedAgain(): void
  {
    $kit = new SeoKit();
    $page = new Page('Offer');
    $kit->doctrine->persist($page);
    $row = $kit->generator->prepare($page)[$kit->context()->getKey()];
    $kit->doctrine->persist($row->setStatus(PublicationStatus::Draft));
    $kit->doctrine->flush();
    self::assertTrue($page->getIsCreate());

    $again = $kit->generator->prepare($page);
    self::assertSame([$kit->context()->getKey() => $row], $again);
    self::assertSame([], $kit->generator->getPendingRows($page));
    $kit->doctrine->persist($row->setStatus(PublicationStatus::Published));
    $kit->doctrine->flush();

    self::assertSame(PublicationStatus::Published, $kit->url($page)?->getStatus());
    self::assertSame(['Offer' => 'offer'], $kit->paths());
  }

  public function testAnObjectWithoutUrlHasNothingToPrepare(): void
  {
    $kit = new SeoKit();

    self::assertSame([], $kit->generator->prepare(new Document()));
  }

  public function testResetForgetsThePreparedUrls(): void
  {
    $kit = new SeoKit();
    $page = new Page('Offer');
    $row = $kit->generator->prepare($page)[$kit->context()->getKey()];

    $kit->generator->reset();

    self::assertSame([], $kit->generator->getPendingRows($page));
    self::assertNull($kit->generator->getPendingObject($row));
    self::assertSame([], $kit->generator->getChanges());
    self::assertSame([], $kit->generator->getRemovals());
  }

  /**
   * Nothing is kept between two flushes (clear() on postFlush); the URLs prepared for other objects are kept.
   */
  public function testTheWorkOfAFlushIsForgottenAfterIt(): void
  {
    $kit = new SeoKit();
    $other = new Page('Other');
    $kit->generator->prepare($other);
    $kit->page('About');
    $kit->save();

    self::assertSame([], $kit->generator->getChanges());
    self::assertSame([], $kit->generator->getRemovals());
    self::assertCount(1, $kit->generator->getPendingRows($other));
  }

  /**
   * The domain of an object changed (another site): its URL of the context it is not in any more is deleted, without
   * redirection (the host changes); its URL of the context it keeps is kept.
   */
  public function testTheUrlOfAContextThatTheObjectLeftIsDeleted(): void
  {
    $contexts = [new UrlContext('a', 'fr'), new UrlContext('b', 'fr')];
    $provider = new MultiDomainUrlContextProvider($contexts);
    $kit = new SeoKit([], $provider);
    $page = $kit->page('Event');
    $kit->page('Other');
    $kit->save();
    $kept = $kit->url($page, $contexts[0]);
    self::assertInstanceOf(UrlParameter::class, $kept);
    self::assertInstanceOf(UrlParameter::class, $kit->url($page, $contexts[1]));

    $this->leaveContext($kit, $provider, $page, [$contexts[0]]);

    self::assertNull($kit->url($page, $contexts[1]));
    self::assertSame(['Other' => 'other'], $kit->paths($contexts[1]));
    self::assertSame($kept->getId(), $kit->url($page, $contexts[0])?->getId(), 'The URL of the context kept is kept.');
    self::assertSame([], $kit->redirections($contexts[1], false), 'No redirection to another host.');
    self::assertSame([], $kit->redirections($contexts[0], false));
  }

  /**
   * The automatic redirections to a URL deleted are disabled (as when its object is deleted).
   */
  public function testTheAutomaticRedirectionsToAUrlDeletedAreDisabled(): void
  {
    $contexts = [new UrlContext('a', 'fr'), new UrlContext('b', 'fr')];
    $provider = new MultiDomainUrlContextProvider($contexts);
    $kit = new SeoKit([], $provider);
    $page = $kit->page('Event');
    $kit->save();
    $url = $kit->url($page, $contexts[1]);
    self::assertInstanceOf(UrlParameter::class, $url);
    $url->setPathLast('festival');
    $kit->save();
    self::assertSame(['event => festival'], $kit->redirections($contexts[1]));

    $this->leaveContext($kit, $provider, $page, [$contexts[0]]);

    self::assertNull($kit->url($page, $contexts[1]));
    self::assertSame([], $kit->redirections($contexts[1]), 'Disabled.');
    self::assertSame(['event => festival (inactive)'], $kit->redirections($contexts[1], false));
  }

  /**
   * The path of a URL deleted is free in its context.
   */
  public function testThePathOfAUrlDeletedIsFree(): void
  {
    $contexts = [new UrlContext('a', 'fr'), new UrlContext('b', 'fr')];
    $provider = new MultiDomainUrlContextProvider($contexts);
    $kit = new SeoKit([], $provider);
    $page = $kit->page('Event');
    $kit->save();

    $this->leaveContext($kit, $provider, $page, [$contexts[0]]);
    $other = $kit->page('Event');
    $kit->save();

    self::assertSame('event', $kit->url($other, $contexts[1])?->getPath());
    self::assertSame('event-2', $kit->url($other, $contexts[0])?->getPath(), 'The URL kept in A keeps its path.');
  }

  /**
   * The generation of one context (command --context, parent generated in a context) deletes nothing.
   */
  public function testTheGenerationOfOneContextDeletesNothing(): void
  {
    $contexts = [new UrlContext('a', 'fr'), new UrlContext('b', 'fr')];
    $provider = new MultiDomainUrlContextProvider($contexts);
    $kit = new SeoKit([], $provider);
    $page = $kit->page('Event');
    $kit->save();
    $provider->objectContexts = static fn (): array => [$contexts[0]];
    $page = $kit->doctrine->find(Page::class, $page->getId());
    self::assertInstanceOf(Page::class, $page);

    $kit->generator->generate($page, $contexts[0], true);

    self::assertSame([], $kit->generator->getRemovals(), 'One context, even when the domain changed.');

    $kit->generator->generate($page);
    self::assertSame([], $kit->generator->getRemovals(), 'Without change of domain (the command, a simple save): nothing.');

    $kit->generator->generate($page, null, true);
    self::assertCount(1, $kit->generator->getRemovals(), 'Every context generated, the domain changed: the URL of B is deleted.');
    self::assertSame('b', $kit->generator->getRemovals()[0]->getDomainId());
  }

  /**
   * A context kept without translation in its language keeps its URL: "no translation" is not "context left".
   */
  public function testAContextKeptWithoutTranslationKeepsItsUrl(): void
  {
    $contexts = [new UrlContext('a', 'fr'), new UrlContext('a', 'en')];
    $provider = new MultiDomainUrlContextProvider($contexts);
    $kit = new SeoKit([], $provider);
    $product = new Product();
    $product->addTranslateByLanguage(new ProductTranslate('Chaussures', 'fr'))->addTranslateByLanguage(new ProductTranslate('Shoes', 'en'));
    $kit->doctrine->persist($product);
    $kit->save();
    self::assertInstanceOf(UrlParameter::class, $kit->url($product, $contexts[1]));
    $english = $kit->doctrine->getRepository(ProductTranslate::class)->findOneBy(['language' => 'en']);
    self::assertInstanceOf(ProductTranslate::class, $english);
    $kit->doctrine->remove($english);
    $kit->save();
    $product = $kit->doctrine->find(Product::class, $product->getId());
    self::assertInstanceOf(Product::class, $product);
    self::assertNull($product->getTranslateByLanguage('en'));

    $kit->generator->generate($product);

    self::assertSame([], $kit->generator->getRemovals());

    $kit->generator->generate($product, null, true);
    self::assertSame([], $kit->generator->getRemovals(), 'The domain changed, the context is kept: its URL too.');

    // The context left, the URL is deleted (when the domain changed only)
    $kit->generator->reset();
    $provider->objectContexts = static fn (): array => [$contexts[0]];
    $kit->generator->generate($product);
    self::assertSame([], $kit->generator->getRemovals(), 'Without change of domain: nothing.');
    $kit->generator->generate($product, null, true);
    self::assertCount(1, $kit->generator->getRemovals());
    self::assertSame('en', $kit->generator->getRemovals()[0]->getLanguage());
  }

  /**
   * An object without any context (domain disabled or unknown for now) keeps all its URLs: they come back with it.
   */
  public function testAnObjectWithoutAnyContextKeepsItsUrls(): void
  {
    $contexts = [new UrlContext('a', 'fr'), new UrlContext('b', 'fr')];
    $provider = new MultiDomainUrlContextProvider($contexts);
    $kit = new SeoKit([], $provider);
    $page = $kit->page('Event');
    $kit->save();

    $this->leaveContext($kit, $provider, $page, []);

    self::assertSame('event', $kit->url($page, $contexts[0])?->getPath());
    self::assertSame('event', $kit->url($page, $contexts[1])?->getPath());
  }

  /**
   * A URL prepared by the form for a context the object left is not saved.
   */
  public function testAPreparedUrlOfAContextLeftIsNotSaved(): void
  {
    $contexts = [new UrlContext('a', 'fr'), new UrlContext('b', 'fr')];
    $provider = new MultiDomainUrlContextProvider($contexts);
    $kit = new SeoKit([], $provider);
    $page = new Page('Offer');
    // A new object with a domain: domainId is in the changeset of its insertion
    $page->setDomainId('a');
    $rows = $kit->generator->prepare($page);
    self::assertCount(2, $rows);

    $provider->objectContexts = static fn (): array => [$contexts[0]];
    $kit->doctrine->persist($page);
    foreach ($rows as $row)
    {
      $kit->doctrine->persist($row);
    }
    $kit->save();

    self::assertSame('offer', $kit->url($page, $contexts[0])?->getPath());
    self::assertNull($kit->url($page, $contexts[1]));
    self::assertSame([], $kit->paths($contexts[1]));
  }

  /**
   * A simple save (no change of domain) deletes nothing, even when the object is not in a context any more (a context
   * not read for now): the URLs are deleted only when the domain changes.
   */
  public function testASaveWithoutChangeOfDomainDeletesNothing(): void
  {
    $contexts = [new UrlContext('a', 'fr'), new UrlContext('b', 'fr')];
    $provider = new MultiDomainUrlContextProvider($contexts);
    $kit = new SeoKit([], $provider);
    $page = $kit->page('Event');
    $kit->save();
    $url = $kit->url($page, $contexts[1]);
    self::assertInstanceOf(UrlParameter::class, $url);

    $this->leaveContext($kit, $provider, $page, [$contexts[0]], false);

    $kept = $kit->url($page, $contexts[1]);
    self::assertInstanceOf(UrlParameter::class, $kept, 'Kept.');
    self::assertSame($url->getId(), $kept->getId());
    self::assertSame('event', $kept->getPath());
  }

  /**
   * The change of domain is read from the changeset of the object: the same domain set again is not a change.
   */
  public function testTheSameDomainSetAgainIsNotAChange(): void
  {
    $contexts = [new UrlContext('a', 'fr'), new UrlContext('b', 'fr')];
    $provider = new MultiDomainUrlContextProvider($contexts);
    $kit = new SeoKit([], $provider);
    $page = $kit->page('Event');
    $page->setDomainId('a');
    $kit->save();
    $id = $page->getId();
    $provider->objectContexts = static fn (EntityInterface $object): array => $id === $object->getId() ? [$contexts[0]] : $contexts;
    $page = $kit->doctrine->find(Page::class, $id);
    self::assertInstanceOf(Page::class, $page);

    $page->setDomainId('a')->setName('Event (saved)');
    $kit->save();

    self::assertInstanceOf(UrlParameter::class, $kit->url($page, $contexts[1]));
  }

  public function testTheDomainFieldsOfTheListener(): void
  {
    self::assertSame(['domainId', 'domainIds'], DoctrineListener::DOMAIN_FIELDS);
  }

  /**
   * leaveContext
   * The object is in these contexts only from now on: it is saved again, its domain changed (domainId in its
   * changeset), or only its name.
   *
   * @param list<UrlContext> $objectContexts
   */
  private function leaveContext(SeoKit $kit, MultiDomainUrlContextProvider $provider, Page $page, array $objectContexts, bool $domainChanged = true): void
  {
    $id = $page->getId();
    $contexts = $provider->getContexts();
    $provider->objectContexts = static fn (EntityInterface $object): array => $id === $object->getId() ? $objectContexts : $contexts;
    $page = $kit->doctrine->find(Page::class, $id);
    self::assertInstanceOf(Page::class, $page);
    $page->setName($page->getName().' (moved)');
    if ($domainChanged)
    {
      $page->setDomainId('moved-'.bin2hex(random_bytes(4)));
    }
    $kit->save();
  }

  /**
   * askedNews
   * Listens to the event of the parent: the names of the news asked, in order (the pages without parent are asked too
   * and are not listed); the answer of the listener given.
   *
   * @param (\Closure(TreePageParentEvent<object>): mixed)|null $answer
   *
   * @return \ArrayObject<int, string>
   */
  private function askedNews(SeoKit $kit, ?\Closure $answer = null): \ArrayObject
  {
    /** @var \ArrayObject<int, string> $asked */
    $asked = new \ArrayObject();
    $kit->dispatcher->addListener(TreePageParentEvent::NAME, static function (TreePageParentEvent $event) use ($asked, $answer): void {
      if (!$event->getObject() instanceof News)
      {
        return;
      }
      $asked[] = (string) $event->getObject();
      if (null !== $answer)
      {
        $answer($event);
      }
    });

    return $asked;
  }
}

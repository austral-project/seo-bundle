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

namespace Austral\SeoBundle\Tests\Listener;

use Austral\SeoBundle\Listener\DoctrineListener;
use Austral\SeoBundle\Tests\Fixtures\Entity\Document;
use Austral\SeoBundle\Tests\Fixtures\Entity\Page;
use Austral\SeoBundle\Tests\Fixtures\Entity\UrlParameter;
use Austral\SeoBundle\Tests\Fixtures\SeoKit;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PostFlushEventArgs;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The Doctrine listener of the bundle: the loader of the URLs given to the loaded objects (nothing is created), the
 * URLs generated on the flush, the index dropped when URLs were saved only.
 */
#[CoversClass(DoctrineListener::class)]
final class DoctrineListenerTest extends TestCase
{
  public function testTheLoadedObjectsGetTheLoaderOfTheirUrl(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('About');
    $kit->save();

    $page = $kit->doctrine->find(Page::class, $page->getId());

    self::assertInstanceOf(Page::class, $page);
    self::assertSame('about', $page->getUrlParameter()?->path);
  }

  /**
   * @return iterable<string, array{bool}>
   */
  public static function loadingOrders(): iterable
  {
    yield 'parent loaded first' => [true];
    yield 'child loaded first' => [false];
  }

  /**
   * The last segments of a page and of its sub-page changed in the same flush (page "SEO optimization"): each URL gets
   * its new segment under the new path of its parent, whatever the order of the URLs in the flush, and exactly the
   * redirections of the two paths saved.
   */
  #[DataProvider('loadingOrders')]
  public function testAPageAndItsSubPageRenamedInTheSameFlush(bool $parentFirst): void
  {
    $kit = new SeoKit();
    $services = $kit->page('Services');
    $contact = $kit->page('Contact', $services);
    $kit->save();
    $servicesId = (string) $kit->url($services)?->getId();
    $contactId = (string) $kit->url($contact)?->getId();
    $kit->doctrine->clear();
    $repository = $kit->doctrine->getRepository(UrlParameter::class);
    $ids = $parentFirst ? [$servicesId, $contactId] : [$contactId, $servicesId];
    $urls = [];
    foreach ($ids as $id)
    {
      $url = $repository->find($id);
      self::assertInstanceOf(UrlParameter::class, $url);
      $urls[$id] = $url;
    }

    $urls[$servicesId]->setPathLast('expertises');
    $urls[$contactId]->setPathLast('write-us');
    $kit->save();

    $child = $kit->url($contact);
    self::assertSame('expertises', $kit->url($services)?->getPath());
    self::assertSame('expertises/write-us', $child?->getPath());
    self::assertSame('write-us', $child->getPathLast());
    // The paths saved only: none from "services/write-us", a path the sub-page only had during the flush
    self::assertSame(['services => expertises', 'services/contact => expertises/write-us'], $kit->redirections(null, false));
  }

  /**
   * A flush without URL keeps the index.
   */
  public function testTheIndexIsKeptWhenNoUrlIsSaved(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('About');
    $kit->save();
    $kit->index->find(Page::class, $page->getId());
    $kit->queries->clear();

    $kit->doctrine->persist(new Document());
    $kit->doctrine->flush();
    $kit->index->find(Page::class, $page->getId());

    self::assertSame([], $kit->queries->selects());
  }

  /**
   * kernel.reset: a change seen by an interrupted flush is forgotten.
   */
  public function testResetForgetsTheChangesOfTheIndex(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('About');
    $kit->save();
    $kit->index->find(Page::class, $page->getId());
    $kit->page('Contact');
    // The index is dropped on onFlush already (the other listeners of the flush read the new URLs)
    $kit->doctrineListener->onFlush(new OnFlushEventArgs($kit->doctrine));
    $kit->queries->clear();
    $kit->index->find(Page::class, $page->getId());
    self::assertNotSame([], $kit->queries->selects(), 'Dropped by onFlush.');
    $kit->queries->clear();

    $kit->doctrineListener->reset();
    $kit->doctrineListener->postFlush(new PostFlushEventArgs($kit->doctrine));
    $kit->index->find(Page::class, $page->getId());

    self::assertSame([], $kit->queries->selects(), 'The index is not dropped again.');
  }
}

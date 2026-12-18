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

namespace Austral\SeoBundle\Tests\Mapping;

use Austral\SeoBundle\Listener\EntityMappingListener;
use Austral\SeoBundle\Mapping\UrlObjectRegistry;
use Austral\SeoBundle\Mapping\UrlParameterMapping;
use Austral\SeoBundle\Tests\Fixtures\Entity\Article;
use Austral\SeoBundle\Tests\Fixtures\Entity\Document;
use Austral\SeoBundle\Tests\Fixtures\Entity\News;
use Austral\SeoBundle\Tests\Fixtures\Entity\Page;
use Austral\SeoBundle\Tests\Fixtures\Entity\Product;
use Austral\SeoBundle\Tests\Fixtures\SeoKit;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The entities with #[UrlParameterObject], read from the mapping of entity-bundle.
 */
#[CoversClass(UrlObjectRegistry::class)]
#[CoversClass(EntityMappingListener::class)]
#[CoversClass(UrlParameterMapping::class)]
final class UrlObjectRegistryTest extends TestCase
{
  public function testTheMappingOfTheAttribute(): void
  {
    $registry = new SeoKit()->registry;

    $page = $registry->getMapping(Page::class);
    self::assertInstanceOf(UrlParameterMapping::class, $page);
    self::assertSame('getSlug', $page->getMethodGenerateLastPath());
    self::assertSame('getName', $page->getMethodUrlName());
    self::assertSame('Page', $page->getKeyForObjectLink(), 'The short name of the class by default.');
    self::assertNull($page->getRoute());

    $news = $registry->getMapping(new News('Big News'));
    self::assertInstanceOf(UrlParameterMapping::class, $news);
    self::assertNull($news->getMethodGenerateLastPath());
    self::assertSame('Actuality', $news->getKeyForObjectLink());
    self::assertSame('test_news', $news->getRoute());
  }

  public function testTheEntitiesWithAUrl(): void
  {
    $registry = new SeoKit()->registry;

    self::assertTrue($registry->isMapped(Page::class));
    self::assertTrue($registry->isMapped(new Page('About')));
    self::assertFalse($registry->isMapped(Document::class));
    self::assertFalse($registry->isMapped(new \stdClass()));
    $classes = $registry->getClasses();
    sort($classes);
    self::assertSame([Article::class, News::class, Page::class, Product::class], $classes);
  }

  public function testTheClassOfAKeyOfInternalLink(): void
  {
    $registry = new SeoKit()->registry;

    self::assertSame(Page::class, $registry->resolveClass('Page'));
    self::assertSame(Page::class, $registry->resolveClass(Page::class));
    self::assertSame(Page::class, $registry->resolveClass('\\'.Page::class));
    self::assertSame(News::class, $registry->resolveClass('Actuality'));
    self::assertNull($registry->resolveClass('News'));
    self::assertNull($registry->resolveClass(Document::class));
  }

  /**
   * The class saved in the URLs: the entity of a Doctrine proxy, the class itself for an object that is not an entity.
   */
  public function testTheClassOfAnObject(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('About');
    $kit->save();

    $reference = $kit->doctrine->getReference(Page::class, $page->getId());

    self::assertSame(Page::class, $kit->registry->getObjectClass($reference));
    self::assertSame(\stdClass::class, $kit->registry->getObjectClass(new \stdClass()));
  }
}

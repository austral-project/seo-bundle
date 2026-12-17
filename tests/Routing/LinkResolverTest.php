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

namespace Austral\SeoBundle\Tests\Routing;

use Austral\Contracts\Enum\PublicationStatus;
use Austral\Contracts\Link\LinkResolverInterface;
use Austral\SeoBundle\Index\IndexedUrl;
use Austral\SeoBundle\Routing\LinkResolver;
use Austral\SeoBundle\Routing\UrlGenerator;
use Austral\SeoBundle\Tests\Fixtures\Entity\Document;
use Austral\SeoBundle\Tests\Fixtures\Entity\News;
use Austral\SeoBundle\Tests\Fixtures\Entity\Page;
use Austral\SeoBundle\Tests\Fixtures\Entity\UrlParameter;
use Austral\SeoBundle\Tests\Fixtures\SeoKit;
use Austral\SeoBundle\Tests\Fixtures\TestRouter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The internal links of contracts (content-block-bundle, email-bundle...): an entity by its class or its key, or a URL
 * itself (key "UrlParameter" of 3.1), published only.
 */
#[CoversClass(LinkResolver::class)]
final class LinkResolverTest extends TestCase
{
  public function testTheLinkOfAnEntity(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('About');
    $kit->save();

    $link = $this->resolver($kit)->resolve(Page::class, $page->getId());

    self::assertNotNull($link);
    self::assertSame('/about', $link->url);
    self::assertSame('About', $link->label);
    self::assertNull($link->object);
    self::assertInstanceOf(IndexedUrl::class, $link->source);
    self::assertSame($page->getId(), $link->source->objectId);
  }

  /**
   * The key of the internal links: keyForObjectLink, the short name of the class by default.
   */
  public function testTheLinkOfAnEntityByItsKey(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('About');
    $news = new News('Big News');
    $kit->doctrine->persist($news);
    $kit->save();
    $resolver = $this->resolver($kit);

    self::assertSame('/about', $resolver->resolve('Page', $page->getId())?->url);
    self::assertSame('/about', $resolver->resolve('\\'.Page::class, $page->getId())?->url);
    self::assertSame('/news/big-news', $resolver->resolve('Actuality', $news->getId())?->url);
    self::assertSame('/news/big-news', $resolver->resolve(News::class, $news->getId())?->url);
    self::assertNull($resolver->resolve('News', $news->getId()), 'Its key is "Actuality".');
  }

  /**
   * 3.1: a link to the URL itself ("UrlParameter" and its identifier).
   */
  public function testTheLinkOfAUrl(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('About');
    $kit->save();
    $url = $kit->url($page);
    self::assertInstanceOf(UrlParameter::class, $url);
    $resolver = $this->resolver($kit);

    self::assertSame('/about', $resolver->resolve(LinkResolver::KEY_URL_PARAMETER, $url->getId())?->url);
    self::assertSame('/about', $resolver->resolve(UrlParameter::class, $url->getId())?->url);
    self::assertNull($resolver->resolve(LinkResolver::KEY_URL_PARAMETER, 'unknown'));
  }

  public function testNoLinkToAnUnpublishedUrl(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('About');
    $kit->save();
    $url = $kit->url($page);
    self::assertInstanceOf(UrlParameter::class, $url);
    $url->setStatus(PublicationStatus::Unpublished);
    $kit->save();

    self::assertNull($this->resolver($kit)->resolve(Page::class, $page->getId()));
    self::assertNull($this->resolver($kit)->resolve(LinkResolver::KEY_URL_PARAMETER, $url->getId()));
  }

  public function testNoLinkWithoutUrl(): void
  {
    $kit = new SeoKit();
    $resolver = $this->resolver($kit);

    self::assertNull($resolver->resolve(Page::class, 'unknown'));
    self::assertNull($resolver->resolve(Document::class, 'unknown'));
    self::assertNull($resolver->resolve('Unknown\\Entity', 'unknown'));
  }

  public function testItIsTheLinkResolverOfContracts(): void
  {
    self::assertInstanceOf(LinkResolverInterface::class, $this->resolver(new SeoKit()));
  }

  /**
   * @return LinkResolver<object>
   */
  private function resolver(SeoKit $kit): LinkResolver
  {
    $urlGenerator = new UrlGenerator(TestRouter::create(), $kit->requestStack, $kit->index, $kit->contextProvider, $kit->registry, $kit->configuration);

    return new LinkResolver($kit->index, $urlGenerator, $kit->registry);
  }
}

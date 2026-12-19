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

use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Entity\Interfaces\RedirectionInterface;
use Austral\SeoBundle\Generator\RedirectionGenerator;
use Austral\SeoBundle\Tests\Fixtures\Entity\Page;
use Austral\SeoBundle\Tests\Fixtures\Entity\Redirection;
use Austral\SeoBundle\Tests\Fixtures\Entity\UrlParameter;
use Austral\SeoBundle\Tests\Fixtures\SeoKit;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The automatic redirections when a path changes: old → new, X → old becomes X → new, an active redirection of the new
 * path is disabled, never A → A, always in the domain and the language of the URL; nothing is generated when an object
 * is deleted, the automatic redirections to it are disabled.
 */
#[CoversClass(RedirectionGenerator::class)]
final class RedirectionGeneratorTest extends TestCase
{
  public function testTheOldPathIsRedirectedToTheNewOne(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('Products');
    $kit->save();

    $this->rename($kit, $page, 'catalog');

    $redirections = $kit->redirections->getRepository()?->findAll() ?? [];
    self::assertCount(1, $redirections);
    $redirection = $redirections[0];
    self::assertInstanceOf(Redirection::class, $redirection);
    self::assertSame('products', $redirection->getUrlSource());
    self::assertSame('catalog', $redirection->getUrlDestination());
    self::assertSame(RedirectionInterface::STATUS_CODE_MOVED_PERMANENTLY, $redirection->getStatusCode());
    self::assertTrue($redirection->getIsActive());
    self::assertTrue($redirection->getIsAutoGenerate());
    self::assertNull($redirection->getDomainId());
    self::assertSame(SeoKit::DEFAULT_LANGUAGE, $redirection->getLanguage());
    self::assertSame($kit->url($page)?->getId(), $redirection->getUrlParameter()?->getId());
  }

  /**
   * A new URL creates no redirection.
   */
  public function testANewUrlCreatesNoRedirection(): void
  {
    $kit = new SeoKit();
    $kit->page('Products');
    $kit->save();

    self::assertSame([], $kit->redirections(null, false));
  }

  public function testTheRedirectionsToTheOldPathGoToTheNewOne(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('Products');
    $kit->save();
    $this->manual($kit, 'old-products', 'products');

    $this->rename($kit, $page, 'catalog');
    $this->rename($kit, $page, 'shop');

    self::assertSame(['catalog => shop', 'old-products => shop', 'products => shop'], $kit->redirections());
  }

  /**
   * Back to a previous path: its redirection is disabled, the path of the URL is reachable again (never A → A).
   */
  public function testBackToAnOldPathNeverRedirectsAPathToItself(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('Products');
    $kit->save();

    $this->rename($kit, $page, 'catalog');
    $this->rename($kit, $page, 'products');

    self::assertSame(['catalog => products'], $kit->redirections());
    self::assertSame(['catalog => products', 'products => catalog (inactive)'], $kit->redirections(null, false));
    foreach ($kit->redirections->getRepository()?->findAll() ?? [] as $redirection)
    {
      self::assertInstanceOf(Redirection::class, $redirection);
      self::assertNotSame($redirection->getUrlSource(), $redirection->getUrlDestination());
    }
  }

  /**
   * The redirection of the old path is reused: one redirection by source.
   */
  public function testTheRedirectionOfASourceIsReused(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('Products');
    $kit->save();

    $this->rename($kit, $page, 'catalog');
    $this->rename($kit, $page, 'products');
    $this->rename($kit, $page, 'catalog');

    self::assertSame(['products => catalog'], $kit->redirections());
    self::assertSame(['catalog => products (inactive)', 'products => catalog'], $kit->redirections(null, false));
  }

  /**
   * A reused redirection is a permanent one again, whatever its status code was.
   */
  public function testAReusedRedirectionIsPermanentAgain(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('Products');
    $kit->save();
    $this->rename($kit, $page, 'catalog');
    $redirection = $kit->redirections->getRepository()?->findOneBy(['urlSource' => 'products']);
    self::assertInstanceOf(Redirection::class, $redirection);
    $redirection->setStatusCode(RedirectionInterface::STATUS_CODE_GONE);
    $kit->save();

    $this->rename($kit, $page, 'products');
    $this->rename($kit, $page, 'catalog');

    $redirection = $kit->redirections->getRepository()?->findOneBy(['urlSource' => 'products']);
    self::assertInstanceOf(Redirection::class, $redirection);
    self::assertTrue($redirection->getIsActive());
    self::assertSame(RedirectionInterface::STATUS_CODE_MOVED_PERMANENTLY, $redirection->getStatusCode());
  }

  /**
   * A manual redirection of a path taken by a new URL is disabled: the page answers.
   */
  public function testAnActiveRedirectionOfThePathOfANewUrlIsDisabled(): void
  {
    $kit = new SeoKit();
    $this->manual($kit, 'contact', 'about');

    $kit->page('Contact');
    $kit->save();

    self::assertSame([], $kit->redirections());
    self::assertSame(['contact => about (inactive)'], $kit->redirections(null, false));
  }

  public function testAnActiveRedirectionOfTheNewPathIsDisabled(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('Products');
    $kit->save();
    $this->manual($kit, 'catalog', 'somewhere');

    $this->rename($kit, $page, 'catalog');

    self::assertSame(['products => catalog'], $kit->redirections());
  }

  /**
   * The redirections of another language (or another domain) are not touched, the new one is in the context of the
   * URL.
   */
  public function testTheRedirectionsStayInTheDomainAndTheLanguageOfTheUrl(): void
  {
    $kit = new SeoKit(['languages' => ['fr', 'en']]);
    $page = $kit->page('Products');
    $kit->save();
    $this->manual($kit, 'old', 'products', new UrlContext(null, 'en'));
    $this->manual($kit, 'catalog', 'elsewhere', new UrlContext(null, 'en'));
    $this->manual($kit, 'products', 'elsewhere', new UrlContext('other-domain', 'fr'));

    $this->rename($kit, $page, 'catalog', $kit->context('fr'));

    self::assertSame(['products => catalog'], $kit->redirections($kit->context('fr')));
    self::assertSame(['catalog => elsewhere', 'old => products'], $kit->redirections($kit->context('en')));
    self::assertSame(['products => elsewhere'], $kit->redirections(new UrlContext('other-domain', 'fr')));
  }

  /**
   * Nothing is generated when an object is deleted (its path answers 404): its automatic redirections and the automatic
   * redirections to its path are disabled, the manual ones are kept.
   */
  public function testTheAutomaticRedirectionsOfADeletedObjectAreDisabled(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('Products');
    $kit->page('Other');
    $kit->save();
    $this->rename($kit, $page, 'catalog');
    $this->manual($kit, 'promo', 'catalog');

    $page = $kit->doctrine->find(Page::class, $page->getId());
    self::assertInstanceOf(Page::class, $page);
    $kit->doctrine->remove($page);
    $kit->save();

    self::assertSame(['promo => catalog'], $kit->redirections());
    self::assertSame(['products => catalog (inactive)', 'promo => catalog'], $kit->redirections(null, false));
    foreach ($kit->redirections->getRepository()?->findAll() ?? [] as $redirection)
    {
      self::assertInstanceOf(Redirection::class, $redirection);
      self::assertNull($redirection->getUrlParameter());
    }
  }

  public function testNoRedirectionWhenTheyAreDisabled(): void
  {
    $kit = new SeoKit(['redirection' => ['auto' => false]]);
    $page = $kit->page('Products');
    $kit->save();
    $this->manual($kit, 'catalog', 'elsewhere');

    $this->rename($kit, $page, 'catalog');

    self::assertFalse($kit->redirectionGenerator->isEnabled());
    self::assertSame('catalog', $kit->url($page)?->getPath());
    self::assertSame(['catalog => elsewhere'], $kit->redirections());
  }

  public function testTheSamePathChangesNothing(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('Products');
    $kit->save();
    $url = $kit->url($page);
    self::assertInstanceOf(UrlParameter::class, $url);

    $kit->redirectionGenerator->onPathChange($url, 'products', 'products');

    self::assertSame([], $kit->redirectionGenerator->getChanges());
  }

  public function testResetForgetsTheChanges(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('Products');
    $kit->save();
    $url = $kit->url($page);
    self::assertInstanceOf(UrlParameter::class, $url);
    $kit->redirectionGenerator->onPathChange($url, 'products', 'catalog');
    self::assertCount(1, $kit->redirectionGenerator->getChanges());

    $kit->redirectionGenerator->reset();

    self::assertSame([], $kit->redirectionGenerator->getChanges());
  }

  /**
   * A path the URL only had in memory (a sub-page made again, then moved by the cascade of its parent in the same
   * flush): the redirections to it go to the new path, none is created from it.
   */
  public function testNoRedirectionFromAPathOnlyTakenInMemory(): void
  {
    $kit = new SeoKit();
    $url = $this->urlOfAPage($kit, 'Contact');

    $kit->redirectionGenerator->onPathChange($url, 'a/b', 'a/c');
    $kit->redirectionGenerator->onPathChange($url, 'a/c', 'x/c');

    self::assertSame(['a/b => x/c'], self::activeChanges($kit));
  }

  /**
   * After reset() (the end of a flush), the path of the URL is a path saved: it is redirected.
   */
  public function testAPathSavedIsRedirectedAfterReset(): void
  {
    $kit = new SeoKit();
    $url = $this->urlOfAPage($kit, 'Contact');
    $kit->redirectionGenerator->onPathChange($url, 'a/b', 'x/c');
    $kit->redirectionGenerator->reset();

    $kit->redirectionGenerator->onPathChange($url, 'x/c', 'y/c');

    self::assertSame(['x/c => y/c'], self::activeChanges($kit));
  }

  /**
   * The paths taken in memory are kept by URL: the path another URL only had in memory is redirected.
   */
  public function testThePathsInMemoryAreKeptByUrl(): void
  {
    $kit = new SeoKit();
    $first = $this->urlOfAPage($kit, 'First');
    $second = $this->urlOfAPage($kit, 'Second');

    $kit->redirectionGenerator->onPathChange($first, 'a/b', 'm/1');
    $kit->redirectionGenerator->onPathChange($second, 'm/1', 'm/2');

    self::assertSame(['a/b => m/2', 'm/1 => m/2'], self::activeChanges($kit));
  }

  /**
   * The URL of a page saved.
   */
  private function urlOfAPage(SeoKit $kit, string $name): UrlParameter
  {
    $page = $kit->page($name);
    $kit->save();
    $url = $kit->url($page);
    self::assertInstanceOf(UrlParameter::class, $url);

    return $url;
  }

  /**
   * The active redirections created or changed since the last reset, "source => destination", sorted.
   *
   * @return list<string>
   */
  private static function activeChanges(SeoKit $kit): array
  {
    $lines = [];
    foreach ($kit->redirectionGenerator->getChanges() as $redirection)
    {
      if ($redirection->getIsActive())
      {
        $lines[] = "{$redirection->getUrlSource()} => {$redirection->getUrlDestination()}";
      }
    }
    sort($lines);

    return $lines;
  }

  /**
   * Changes the last segment of the URL of a page (module of the URLs) and saves it.
   */
  private function rename(SeoKit $kit, Page $page, string $pathLast, ?UrlContext $context = null): void
  {
    $url = $kit->url($page, $context);
    self::assertInstanceOf(UrlParameter::class, $url);
    $url->setPathLast($pathLast);
    $kit->save();
    self::assertSame($pathLast, $kit->url($page, $context)?->getPath());
  }

  /**
   * A manual redirection saved.
   */
  private function manual(SeoKit $kit, string $source, string $destination, ?UrlContext $context = null): Redirection
  {
    $context ??= $kit->context();
    $redirection = new Redirection();
    $redirection->setUrlSource($source)
      ->setUrlDestination($destination)
      ->setDomainId($context->domainId)
      ->setLanguage($context->language)
      ->setIsActive(true);
    $kit->doctrine->persist($redirection);
    $kit->save();

    return $redirection;
  }
}

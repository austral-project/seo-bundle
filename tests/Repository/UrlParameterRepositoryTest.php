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

namespace Austral\SeoBundle\Tests\Repository;

use Austral\SeoBundle\Entity\Interfaces\UrlParameterInterface;
use Austral\SeoBundle\Repository\UrlParameterRepository;
use Austral\SeoBundle\Tests\Fixtures\Entity\News;
use Austral\SeoBundle\Tests\Fixtures\Entity\Page;
use Austral\SeoBundle\Tests\Fixtures\SeoKit;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The queries of the page "SEO optimization": the number of URLs by class of object of a context, a page of the URLs of
 * a class, the URLs of a class among identifiers; always in the context given, by path.
 */
#[CoversClass(UrlParameterRepository::class)]
final class UrlParameterRepositoryTest extends TestCase
{
  public function testTheUrlsAreCountedByClassInTheContext(): void
  {
    $kit = $this->kit();

    self::assertSame([News::class => 2, Page::class => 3], $this->sorted($this->repository($kit)->countByObjectClass($kit->context('en'))));
    self::assertSame([News::class => 2, Page::class => 3], $this->sorted($this->repository($kit)->countByObjectClass($kit->context('fr'))));
    self::assertSame([], $this->repository($kit)->countByObjectClass($kit->context('de')));
  }

  public function testAPageOfTheUrlsOfAClassByPath(): void
  {
    $kit = $this->kit();
    $repository = $this->repository($kit);

    self::assertSame(['alpha', 'beta', 'gamma'], $this->paths($repository->selectByObjectClass($kit->context('en'), Page::class, 0, 10)));
    self::assertSame(['beta'], $this->paths($repository->selectByObjectClass($kit->context('en'), Page::class, 1, 1)));
    self::assertSame(['gamma'], $this->paths($repository->selectByObjectClass($kit->context('en'), Page::class, 2, 10)));
    self::assertSame([], $this->paths($repository->selectByObjectClass($kit->context('en'), Page::class, 3, 10)));
    self::assertSame(['first-news', 'second-news'], $this->paths($repository->selectByObjectClass($kit->context('en'), News::class, 0, 10)));
    $urls = $repository->selectByObjectClass($kit->context('fr'), Page::class, 0, 10);
    self::assertCount(3, $urls);
    foreach ($urls as $url)
    {
      self::assertSame('fr', $url->getLanguage());
    }
  }

  /**
   * The URLs among identifiers: only those of the context and of the class given, by path.
   */
  public function testTheUrlsOfAClassAmongIdentifiers(): void
  {
    $kit = $this->kit();
    $repository = $this->repository($kit);
    $english = $this->ids($repository->selectByObjectClass($kit->context('en'), Page::class, 0, 10));
    $french = $this->ids($repository->selectByObjectClass($kit->context('fr'), Page::class, 0, 10));
    $news = $this->ids($repository->selectByObjectClass($kit->context('en'), News::class, 0, 10));

    $urls = $repository->selectByIds($kit->context('en'), Page::class, [$english[2], $english[0], $french[1], $news[0], '00000000-0000-0000-0000-000000000000']);

    self::assertSame([$english[0], $english[2]], $this->ids($urls));
    self::assertSame(['alpha', 'gamma'], $this->paths($urls));
  }

  public function testNoIdentifierGivesNothingWithoutQuery(): void
  {
    $kit = $this->kit();
    $repository = $this->repository($kit);
    $kit->queries->clear();

    self::assertSame([], $repository->selectByIds($kit->context('en'), Page::class, []));
    self::assertSame([], $kit->queries->selects());
  }

  /**
   * Pages "Gamma", "Alpha", "Beta" and two news, in English and in French.
   */
  private function kit(): SeoKit
  {
    $kit = new SeoKit(['languages' => ['fr', 'en']]);
    foreach (['Gamma', 'Alpha', 'Beta'] as $name)
    {
      $kit->page($name);
    }
    $kit->doctrine->persist(new News('Second news'));
    $kit->doctrine->persist(new News('First news'));
    $kit->save();
    $kit->doctrine->clear();

    return $kit;
  }

  /**
   * @return UrlParameterRepository<object>
   */
  private function repository(SeoKit $kit): UrlParameterRepository
  {
    $repository = $kit->urlParameters->getRepository();
    self::assertInstanceOf(UrlParameterRepository::class, $repository);

    return $repository;
  }

  /**
   * @param array<string, int> $counts
   *
   * @return array<string, int>
   */
  private function sorted(array $counts): array
  {
    ksort($counts);

    return $counts;
  }

  /**
   * @param list<UrlParameterInterface<object>> $urls
   *
   * @return list<string>
   */
  private function paths(array $urls): array
  {
    return array_map(static fn (UrlParameterInterface $url): string => $url->getPath(), $urls);
  }

  /**
   * @param list<UrlParameterInterface<object>> $urls
   *
   * @return list<string>
   */
  private function ids(array $urls): array
  {
    return array_map(static fn (UrlParameterInterface $url): string => (string) $url->getId(), $urls);
  }
}

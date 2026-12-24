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

namespace Austral\SeoBundle\Tests\Bridge\ElasticSearch;

use Austral\Contracts\Enum\PublicationStatus;
use Austral\ElasticSearchBundle\Attribute\ElasticSearchField;
use Austral\ElasticSearchBundle\Configuration\ElasticSearchConfiguration;
use Austral\ElasticSearchBundle\Event\ElasticSearchSelectObjectsEvent;
use Austral\ElasticSearchBundle\EventSubscriber\ElasticSearchSelectObjectsEventSubscriber;
use Austral\ElasticSearchBundle\Mapping\ElasticSearchMapping;
use Austral\ElasticSearchBundle\Model\ObjectToHydrate;
use Austral\ElasticSearchBundle\Model\Result;
use Austral\ElasticSearchBundle\Services\ElasticSearch;
use Austral\SeoBundle\Bridge\ElasticSearch\ElasticSearchListener;
use Austral\SeoBundle\Bridge\ElasticSearch\ElasticSearchUrlListener;
use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Enum\UrlAccess;
use Austral\SeoBundle\Routing\UrlGenerator;
use Austral\SeoBundle\Tests\Fixtures\ElasticSearch\RecordingHttpClient;
use Austral\SeoBundle\Tests\Fixtures\ElasticSearch\RecordingLogger;
use Austral\SeoBundle\Tests\Fixtures\ElasticSearch\TestElasticSearch;
use Austral\SeoBundle\Tests\Fixtures\Entity\News;
use Austral\SeoBundle\Tests\Fixtures\Entity\Page;
use Austral\SeoBundle\Tests\Fixtures\Entity\Product;
use Austral\SeoBundle\Tests\Fixtures\Entity\ProductTranslate;
use Austral\SeoBundle\Tests\Fixtures\Entity\UrlParameter;
use Austral\SeoBundle\Tests\Fixtures\SeoKit;
use Austral\SeoBundle\Tests\Fixtures\TestRouter;
use Austral\ToolsBundle\AustralTools;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Events;
use Elastic\Elasticsearch\ClientBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;

/**
 * The bridge with elastic-search-bundle: a document by URL of an object, the published and public URLs only (a
 * protected parent included); the documents follow the URLs when their status, their access or their path change.
 */
#[CoversClass(ElasticSearchListener::class)]
#[CoversClass(ElasticSearchUrlListener::class)]
final class ElasticSearchBridgeTest extends TestCase
{
  public function testOnlyThePublishedAndPublicUrlsAreIndexed(): void
  {
    $kit = new SeoKit();
    $public = $kit->page('Public');
    $draft = $kit->page('Draft');
    $private = $kit->page('Private');
    $child = $kit->page('Child', $private);
    $grandChild = $kit->page('Grand child', $child);
    $sibling = $kit->page('Private area', null, 'private-area');
    $kit->save();
    $this->change($kit, $draft, static fn (UrlParameter $url) => $url->setStatus(PublicationStatus::Draft));
    $kit->protect($private);
    $listener = $this->listener($kit);

    self::assertTrue($listener->isIndexable($this->url($kit, $public)));
    self::assertFalse($listener->isIndexable($this->url($kit, $draft)), 'Not published.');
    self::assertFalse($listener->isIndexable($this->url($kit, $private)), 'Protected.');
    self::assertFalse($listener->isIndexable($this->url($kit, $child)), 'Under a protected page.');
    self::assertFalse($listener->isIndexable($this->url($kit, $grandChild)), 'Under a protected page.');
    self::assertTrue($listener->isIndexable($this->url($kit, $sibling)));
  }

  /**
   * A document by URL indexable, with the values of the URL.
   */
  public function testTheDocumentsOfAnObject(): void
  {
    $kit = new SeoKit(['languages' => ['fr', 'en']]);
    $page = $kit->page('About');
    $kit->save();
    $this->change($kit, $page, static fn (UrlParameter $url) => $url->setSeoTitle('Who we are')->setPathLast('qui'), $kit->context('fr'));
    $kit->protect($page, [], $kit->context('en'));
    $event = new ElasticSearchSelectObjectsEvent(Page::class);
    $event->setObjectsToHydrate(['page_1' => new ObjectToHydrate('page_1', $page)]);

    $this->listener($kit)->objects($event);

    $objects = $event->getObjectsToHydrate();
    $french = $this->url($kit, $page, 'fr');
    self::assertSame(["page_1_{$french->getId()}"], array_keys($objects), 'The protected English URL is not indexed.');
    $object = $objects["page_1_{$french->getId()}"];
    self::assertSame('Who we are', $object->getValuesParametersByKey(Result::VALUE_REF_TITLE));
    self::assertSame('/qui', $object->getValuesParametersByKey(Result::VALUE_REF_URL));
    self::assertSame(PublicationStatus::Published->value, $object->getValuesParametersByKey(Result::VALUE_STATUS));
  }

  /**
   * With the real service of elastic-search-bundle: a document by URL, never split again by language, with the values of
   * the object in the language of the URL.
   */
  public function testTheDocumentsHaveTheLanguageOfTheirUrl(): void
  {
    $kit = new SeoKit(['languages' => ['fr', 'en']]);
    $product = new Product();
    $product->addTranslateByLanguage(new ProductTranslate('Chaise', 'fr'));
    $product->addTranslateByLanguage(new ProductTranslate('Chair', 'en'));
    $kit->doctrine->persist($product);
    $kit->save();
    $french = $kit->url($product, $kit->context('fr'));
    $english = $kit->url($product, $kit->context('en'));
    self::assertInstanceOf(UrlParameter::class, $french);
    self::assertInstanceOf(UrlParameter::class, $english);
    $product = $kit->doctrine->find(Product::class, $product->getId());
    self::assertInstanceOf(Product::class, $product);

    $documents = $this->index($kit, $product);

    $documentId = "{$product->getSluggerClassname()}_{$product->getId()}";
    self::assertEqualsCanonicalizing(["{$documentId}_{$french->getId()}", "{$documentId}_{$english->getId()}"], array_keys($documents));
    self::assertSame(['Chaise', 'fr'], $documents["{$documentId}_{$french->getId()}"]);
    self::assertSame(['Chair', 'en'], $documents["{$documentId}_{$english->getId()}"]);
  }

  public function testTheObjectsWithoutUrlAreNotChanged(): void
  {
    $kit = new SeoKit();
    $news = new News('Big News');
    $event = new ElasticSearchSelectObjectsEvent(\stdClass::class);
    $event->setObjectsToHydrate(['news' => new ObjectToHydrate('news', $news)]);

    $this->listener($kit)->objects($event);

    self::assertSame(['news'], array_keys($event->getObjectsToHydrate()));
  }

  /**
   * A URL protected: its document and the documents of its sub-pages are deleted, the objects are indexed again.
   */
  public function testTheDocumentsOfAUrlProtectedAreDeleted(): void
  {
    $kit = new SeoKit();
    $private = $kit->page('Private');
    $child = $kit->page('Child', $private);
    $kit->page('Public');
    $kit->save();
    [$elasticSearch] = $this->urlListener($kit);

    $kit->protect($private);

    self::assertEqualsCanonicalizing([$this->deletion($private, $this->url($kit, $private)), $this->deletion($child, $this->url($kit, $child))], $this->deletions($elasticSearch));
    self::assertEqualsCanonicalizing([$private->getId(), $child->getId()], array_map(static fn (object $object): string => $object->getId(), $elasticSearch->indexed));
  }

  public function testTheDocumentOfAnUnpublishedUrlIsDeleted(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('Page');
    $kit->save();
    [$elasticSearch] = $this->urlListener($kit);

    $this->change($kit, $page, static fn (UrlParameter $url) => $url->setStatus(PublicationStatus::Unpublished));

    self::assertSame([$this->deletion($page, $this->url($kit, $page))], $this->deletions($elasticSearch));
  }

  /**
   * A URL published again: the object is indexed again, nothing is deleted.
   */
  public function testAUrlPublishedAgainIsIndexedAgain(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('Page');
    $kit->save();
    $this->change($kit, $page, static fn (UrlParameter $url) => $url->setStatus(PublicationStatus::Unpublished));
    [$elasticSearch] = $this->urlListener($kit);

    $this->change($kit, $page, static fn (UrlParameter $url) => $url->setStatus(PublicationStatus::Published)->setAccess(UrlAccess::Public));

    self::assertSame([], $this->deletions($elasticSearch));
    self::assertSame([$page->getId()], array_map(static fn (object $object): string => $object->getId(), $elasticSearch->indexed));
  }

  public function testTheDocumentOfADeletedObjectIsDeleted(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('Page');
    $kit->save();
    $url = $this->url($kit, $page);
    [$elasticSearch] = $this->urlListener($kit);

    $page = $kit->doctrine->find(Page::class, $page->getId());
    self::assertInstanceOf(Page::class, $page);
    $kit->doctrine->remove($page);
    $kit->save();

    self::assertSame([$this->deletion($page, $url)], $this->deletions($elasticSearch));
    self::assertSame([], $elasticSearch->indexed);
  }

  public function testNothingWhenElasticSearchIsDisabled(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('Page');
    $kit->save();
    [$elasticSearch] = $this->urlListener($kit, false);

    $kit->protect($page);

    self::assertSame([], $elasticSearch->httpClient->requests);
    self::assertSame([], $elasticSearch->indexed);
  }

  /**
   * An object without mapping of elastic-search-bundle has no document: nothing is sent.
   */
  public function testNothingIsDeletedForAClassWithoutMapping(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('Page');
    $kit->save();
    [$elasticSearch] = $this->urlListener($kit, true, false);

    $kit->protect($page);

    self::assertSame([], $this->deletions($elasticSearch));
  }

  /**
   * A document already absent (404) is not an error; another error is logged, the flush goes on.
   */
  public function testTheErrorsOfTheDeletion(): void
  {
    $kit = new SeoKit();
    $first = $kit->page('First');
    $second = $kit->page('Second');
    $kit->save();
    $logger = new RecordingLogger();
    [$elasticSearch] = $this->urlListener($kit, true, true, $logger);

    $elasticSearch->httpClient->status = 404;
    $kit->protect($first);
    self::assertCount(1, $this->deletions($elasticSearch));
    self::assertCount(0, $logger->messages, 'No document: not an error.');

    $elasticSearch->httpClient->status = 500;
    $kit->protect($second);
    self::assertCount(1, $logger->messages);
    self::assertStringStartsWith('error: ', $logger->messages[0]);
    self::assertTrue($kit->url($second)?->getAccess()->isProtected(), 'The flush is done.');
  }

  public function testResetForgetsTheUrlsOfAnInterruptedFlush(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('Page');
    $kit->save();
    [$elasticSearch, $listener] = $this->urlListener($kit);
    $url = $this->url($kit, $page);
    $url->setStatus(PublicationStatus::Unpublished);
    $kit->doctrine->getUnitOfWork()->computeChangeSets();
    $listener->onFlush(new OnFlushEventArgs($kit->doctrine));

    $listener->reset();
    $listener->postFlush(new PostFlushEventArgs($kit->doctrine));

    self::assertSame([], $elasticSearch->httpClient->requests);
  }

  /**
   * Changes the URL of a page and saves it.
   *
   * @param \Closure(UrlParameter): mixed $change
   */
  private function change(SeoKit $kit, Page $page, \Closure $change, ?UrlContext $context = null): void
  {
    $url = $kit->url($page, $context);
    self::assertInstanceOf(UrlParameter::class, $url);
    $change($url);
    $kit->save();
  }

  private function url(SeoKit $kit, Page $page, string $language = SeoKit::DEFAULT_LANGUAGE): UrlParameter
  {
    $url = $kit->url($page, $kit->context($language));
    self::assertInstanceOf(UrlParameter::class, $url);

    return $url;
  }

  /**
   * The request of the deletion of the document of a URL.
   */
  private function deletion(Page $page, UrlParameter $url): string
  {
    $slugger = AustralTools::generatorKey('Page');

    return "DELETE /seo-test/_doc/{$slugger}_{$page->getId()}_{$url->getId()}";
  }

  /**
   * @return list<string>
   */
  private function deletions(TestElasticSearch $elasticSearch): array
  {
    $deletions = array_values(array_filter($elasticSearch->httpClient->requests, static fn (string $request): bool => str_starts_with($request, 'DELETE ')));
    sort($deletions);

    return $deletions;
  }

  /**
   * Indexes a product with the real service: title and language of the documents sent, by id.
   *
   * @return array<string, array{mixed, mixed}>
   */
  private function index(SeoKit $kit, Product $product): array
  {
    $mapping = new ElasticSearchMapping();
    $mapping->addFieldAttribute(new ElasticSearchField(ElasticSearchField::NAME_TITLE, 'title'));
    $kit->mapping->getEntityMapping(Product::class)?->addEntityClassMapping($mapping);
    $dispatcher = new EventDispatcher();
    $dispatcher->addSubscriber(new ElasticSearchSelectObjectsEventSubscriber());
    $dispatcher->addListener(ElasticSearchSelectObjectsEvent::EVENT_OBJECTS, $this->listener($kit)->objects(...));
    $httpClient = new RecordingHttpClient();
    $elasticSearch = new ElasticSearch($dispatcher, $kit->pages, new ElasticSearchConfiguration(['index_name' => 'seo-test']), $kit->mapping, sys_get_temp_dir(), 'test');
    new \ReflectionProperty(ElasticSearch::class, 'client')->setValue($elasticSearch, ClientBuilder::create()->setHttpClient($httpClient)->setHosts(['http://elasticsearch.test:9200'])->build());

    $elasticSearch->createOrUpdateObject($product);

    self::assertSame(['POST /seo-test/_bulk'], $httpClient->requests);
    $lines = array_map(static fn (string $line): array => json_decode($line, true, flags: \JSON_THROW_ON_ERROR), explode("\n", trim($httpClient->bodies[0])));
    $documents = [];
    foreach (array_chunk($lines, 2) as [$action, $values])
    {
      $documents[$action['index']['_id']] = [$values['title'], $values['language'] ?? null];
    }

    return $documents;
  }

  /**
   * @return ElasticSearchListener<object>
   */
  private function listener(SeoKit $kit): ElasticSearchListener
  {
    $urlGenerator = new UrlGenerator(TestRouter::create(), $kit->requestStack, $kit->index, $kit->contextProvider, $kit->registry, $kit->configuration);

    return new ElasticSearchListener($kit->urlParameters, $kit->index, $urlGenerator, $kit->registry);
  }

  /**
   * The listener of the flush, on the Doctrine events of the kit (after the listener of the bundle).
   *
   * @return array{TestElasticSearch, ElasticSearchUrlListener<object>}
   */
  private function urlListener(SeoKit $kit, bool $enabled = true, bool $withMapping = true, ?RecordingLogger $logger = null): array
  {
    $elasticSearch = new TestElasticSearch();
    $configuration = new ElasticSearchConfiguration(['enabled' => $enabled, 'index_name' => 'seo-test']);
    if ($withMapping)
    {
      // The pages are indexed (#[ElasticSearch] of elastic-search-bundle)
      $kit->mapping->getEntityMapping(Page::class)?->addEntityClassMapping(new ElasticSearchMapping());
    }
    $listener = new ElasticSearchUrlListener($elasticSearch, $configuration, $this->listener($kit), $kit->urlParameters, $kit->index, $kit->mapping, $logger);
    $kit->doctrine->getEventManager()->addEventListener([Events::onFlush, Events::postFlush], $listener);

    return [$elasticSearch, $listener];
  }
}

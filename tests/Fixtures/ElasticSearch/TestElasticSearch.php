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

namespace Austral\SeoBundle\Tests\Fixtures\ElasticSearch;

use Austral\Contracts\Entity\EntityInterface;
use Austral\ElasticSearchBundle\Services\ElasticSearch;
use Elastic\Elasticsearch\Client;
use Elastic\Elasticsearch\ClientBuilder;

/**
 * The service of elastic-search-bundle in the tests: the objects indexed again are kept, the requests of the client
 * (deletions of documents) go to a recording HTTP client.
 */
final class TestElasticSearch extends ElasticSearch
{
  /**
   * @var list<EntityInterface<object>>
   */
  public array $indexed = [];

  /**
   * @var RecordingHttpClient
   */
  public readonly RecordingHttpClient $httpClient;

  /**
   * @var Client
   */
  private readonly Client $testClient;

  /**
   * TestElasticSearch constructor: nothing of the parent (no connection).
   */
  public function __construct()
  {
    $this->httpClient = new RecordingHttpClient();
    $this->testClient = ClientBuilder::create()->setHttpClient($this->httpClient)->setHosts(['http://elasticsearch.test:9200'])->build();
  }

  /**
   * {@inheritDoc}
   */
  public function getClient(): Client
  {
    return $this->testClient;
  }

  /**
   * {@inheritDoc}
   */
  public function createOrUpdateObject(EntityInterface $object): ElasticSearch
  {
    $this->indexed[] = $object;

    return $this;
  }
}

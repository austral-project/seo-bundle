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

use Nyholm\Psr7\Response;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * HTTP client of the Elasticsearch client of the tests: the requests are kept, every answer has the status given.
 */
final class RecordingHttpClient implements ClientInterface
{
  /**
   * @var list<string> "METHOD path"
   */
  public array $requests = [];

  /**
   * @var list<string> Body of each request, in the same order
   */
  public array $bodies = [];

  /**
   * @var int Status of the answers
   */
  public int $status = 200;

  /**
   * {@inheritDoc}
   */
  public function sendRequest(RequestInterface $request): ResponseInterface
  {
    $this->requests[] = $request->getMethod().' '.$request->getUri()->getPath();
    $this->bodies[] = (string) $request->getBody();
    $success = str_ends_with($request->getUri()->getPath(), '/_bulk') ? '{"errors":false,"items":[]}' : '{"result":"deleted"}';

    return new Response($this->status, ['X-Elastic-Product' => 'Elasticsearch', 'Content-Type' => 'application/json'], 200 === $this->status ? $success : '{"error":"error"}');
  }
}

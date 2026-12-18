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

namespace Austral\SeoBundle\Tests\Fixtures;

use Austral\SeoBundle\JsonLd\JsonLdContext;
use Austral\SeoBundle\JsonLd\JsonLdProviderInterface;

/**
 * JSON-LD provider of the application: the nodes decided by the test, given by a generator, then the exception decided
 * by the test thrown; the calls counted.
 */
final class TestJsonLdProvider implements JsonLdProviderInterface
{
  /**
   * @var int number of calls of nodes()
   */
  public int $calls = 0;

  /**
   * TestJsonLdProvider constructor
   *
   * @param list<array<string, mixed>> $nodes
   * @param \Throwable|null            $exception thrown after the nodes
   */
  public function __construct(
    public array $nodes = [],
    public ?\Throwable $exception = null,
  ) {
  }

  /**
   * {@inheritDoc}
   */
  public function nodes(JsonLdContext $context): iterable
  {
    ++$this->calls;
    foreach ($this->nodes as $node)
    {
      yield $node;
    }
    if (null !== $this->exception)
    {
      throw $this->exception;
    }
  }
}

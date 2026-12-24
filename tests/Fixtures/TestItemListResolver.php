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
use Austral\SeoBundle\JsonLd\Mapping\ItemListResolverInterface;

/**
 * Resolver of the lists of the pages, as content-block-bundle gives it: the objects decided by the test (null: the
 * page is not handled), the calls kept (the URL of the page and the limit); it fails when the test asks it.
 */
final class TestItemListResolver implements ItemListResolverInterface
{
  /**
   * @var list<array{url: string|null, limit: int}> the calls, in their order
   */
  public array $calls = [];

  /**
   * @var bool true: resolve() throws an exception
   */
  public bool $fails = false;

  /**
   * TestItemListResolver constructor
   *
   * @param iterable<mixed>|null $items The objects listed by every page, null: no page handled
   */
  public function __construct(
    public ?iterable $items = null,
  ) {
  }

  /**
   * {@inheritDoc}
   */
  public function resolve(JsonLdContext $context, int $limit): ?iterable
  {
    $this->calls[] = ['url' => $context->url, 'limit' => $limit];
    if ($this->fails)
    {
      throw new \RuntimeException('The resolver fails.');
    }

    return $this->items;
  }
}

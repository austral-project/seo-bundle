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

namespace Austral\SeoBundle\Tests\Fixtures\Admin;

use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Context\UrlContextScopeInterface;

/**
 * Scope of the URL contexts of the test application: the contexts of the keys given by the test, every context with
 * null (reset by AdminWebTestCase).
 */
final class UrlContextScope implements UrlContextScopeInterface
{
  /**
   * @var list<string>|null keys of the contexts that the current user may see
   */
  public static ?array $keys = null;

  /**
   * {@inheritDoc}
   */
  public function isAllowed(UrlContext $context): bool
  {
    return null === self::$keys || \in_array($context->getKey(), self::$keys, true);
  }
}

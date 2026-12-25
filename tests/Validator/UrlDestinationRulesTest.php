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

namespace Austral\SeoBundle\Tests\Validator;

use Austral\SeoBundle\Validator\UrlDestinationRules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A redirection to its own source never ends.
 */
#[CoversClass(UrlDestinationRules::class)]
final class UrlDestinationRulesTest extends TestCase
{
  /**
   * @return iterable<string, array{string, string, bool}>
   */
  public static function destinations(): iterable
  {
    yield 'same path' => ['old/page', 'old/page', true];
    yield 'slashes' => ['/old/page/', '/old/page/', true];
    yield 'query and fragment' => ['old/page', '/old/page/?a=1#top', true];
    yield 'encoded path' => ['été', '/%C3%A9t%C3%A9', true];
    yield 'homepage' => ['/', '/?a=1', true];
    yield 'other path' => ['old/page', 'old/page-2', false];
    yield 'path under it' => ['old', 'old/page', false];
    yield 'other case' => ['Old', 'old', false];
    yield 'absolute URL' => ['old', 'https://www.partner.test/old', false];
  }

  #[DataProvider('destinations')]
  public function testADestinationThatIsItsOwnSource(string $urlSource, string $urlDestination, bool $isSamePath): void
  {
    self::assertSame($isSamePath, UrlDestinationRules::isSamePath($urlSource, $urlDestination));
  }
}

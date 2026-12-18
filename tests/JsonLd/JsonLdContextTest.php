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

namespace Austral\SeoBundle\Tests\JsonLd;

use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\JsonLd\JsonLdContext;
use Austral\SeoBundle\Tests\Fixtures\ElasticSearch\RecordingLogger;
use Austral\SeoBundle\Tests\Fixtures\Entity\UrlParameter;
use Doctrine\ORM\NonUniqueResultException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The page given to the JSON-LD providers: its key (context and URL), its object loaded on first use only (none, and
 * logged, when several objects are found).
 */
#[CoversClass(JsonLdContext::class)]
final class JsonLdContextTest extends TestCase
{
  public function testTheObjectIsLoadedOnFirstUseOnly(): void
  {
    $calls = 0;
    $object = new \stdClass();
    $context = new JsonLdContext(new UrlContext(null, 'en'), null, null, false, null, null, static function () use (&$calls, $object): object {
      ++$calls;

      return $object;
    });

    self::assertSame(0, $calls, 'Not loaded by the constructor.');
    // Both calls read before asserting: PHPStan would take the second call as already narrowed by the first assertion
    $first = $context->getObject();
    $second = $context->getObject();
    self::assertSame($object, $first);
    self::assertSame($object, $second);
    self::assertSame(1, $calls);
  }

  /**
   * An object not found is not loaded again.
   */
  public function testAnObjectNotFoundIsLoadedOnce(): void
  {
    $calls = 0;
    $context = new JsonLdContext(new UrlContext(null, 'en'), objectLoader: static function () use (&$calls): ?object {
      ++$calls;

      return null;
    });

    self::assertNull($context->getObject());
    self::assertNull($context->getObject());
    self::assertSame(1, $calls);
  }

  /**
   * Several objects for the URL (NonUniqueResultException of UrlResolver::resolveObject()): no object, logged, not
   * loaded again.
   */
  public function testSeveralObjectsGiveNoObject(): void
  {
    $calls = 0;
    $logger = new RecordingLogger();
    $context = new JsonLdContext(new UrlContext(null, 'en'), url: 'https://www.site.test/about', objectLoader: static function () use (&$calls): ?object {
      ++$calls;

      throw new NonUniqueResultException();
    }, logger: $logger);

    self::assertNull($context->getObject());
    self::assertNull($context->getObject());
    self::assertSame(1, $calls);
    self::assertCount(1, $logger->messages);
    self::assertStringStartsWith('error: ', $logger->messages[0]);
  }

  public function testNoObjectWithoutLoader(): void
  {
    self::assertNull(new JsonLdContext(new UrlContext(null, 'en'))->getObject());
  }

  /**
   * The key of the page: the key of its context and the identifier of its URL, else its URL.
   */
  public function testTheKeyOfThePage(): void
  {
    $urlParameter = new UrlParameter();
    $id = $urlParameter->getId();

    self::assertSame('default_en|https://www.site.test/', new JsonLdContext(new UrlContext(null, 'en'), url: 'https://www.site.test/')->getKey());
    self::assertSame('domain-a_fr|', new JsonLdContext(new UrlContext('a', 'fr'))->getKey());
    self::assertSame("default_en|{$id}", new JsonLdContext(new UrlContext(null, 'en'), $urlParameter, url: 'https://www.site.test/')->getKey());
  }
}

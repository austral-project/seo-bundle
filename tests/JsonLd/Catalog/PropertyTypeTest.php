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

namespace Austral\SeoBundle\Tests\JsonLd\Catalog;

use Austral\SeoBundle\JsonLd\Catalog\PropertyType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The values of the properties: written in the JSON-LD only when they are valid for their type (a finite number, an
 * absolute http(s) URL, a date in ISO 8601, a boolean); the fixed values typed in the admin are checked the same way.
 */
#[CoversClass(PropertyType::class)]
final class PropertyTypeTest extends TestCase
{
  /**
   * @return iterable<string, array{PropertyType, mixed, mixed}>
   */
  public static function normalizedValues(): iterable
  {
    yield 'integer' => [PropertyType::Number, '42', 42];
    yield 'float' => [PropertyType::Number, ' 4.90 ', 4.9];
    yield 'negative' => [PropertyType::Number, '-3', -3];
    yield 'overflow' => [PropertyType::Number, '1e999', null];
    yield 'infinite' => [PropertyType::Number, \INF, null];
    yield 'not a number' => [PropertyType::Number, \NAN, null];
    yield 'text' => [PropertyType::Number, 'ten', null];
    yield 'https' => [PropertyType::Url, 'https://www.site.test/a', 'https://www.site.test/a'];
    yield 'javascript' => [PropertyType::Url, 'javascript:alert(1)', null];
    yield 'relative' => [PropertyType::Image, '/image.jpg', null];
    yield 'data' => [PropertyType::Image, 'data:image/png;base64,AAAA', null];
    yield 'date' => [PropertyType::Date, '2026-12-23', '2026-12-23T00:00:00+00:00'];
    yield 'datetime' => [PropertyType::Date, new \DateTimeImmutable('2026-12-23 10:00:00', new \DateTimeZone('Europe/Paris')), '2026-12-23T10:00:00+01:00'];
    yield 'boolean' => [PropertyType::Boolean, 'false', false];
    yield 'not a boolean' => [PropertyType::Boolean, 'maybe', null];
    yield 'HTML' => [PropertyType::Text, "<p>A  <b>bold</b>\n text &amp; more</p>", 'A bold text & more'];
    yield 'HTML blocks' => [PropertyType::Text, '<p>First.</p><ul><li>Second</li><li>Third<br>line</li></ul>', 'First. Second Third line'];
    yield 'empty' => [PropertyType::Text, '<p> </p>', null];
    yield 'person' => [PropertyType::Person, 'Ann', ['@type' => 'Person', 'name' => 'Ann']];
    yield 'organization' => [PropertyType::Organization, 'Austral', ['@type' => 'Organization', 'name' => 'Austral']];
    yield 'URLs' => [PropertyType::UrlList, ['https://a.test', 'javascript:x', 'https://a.test', 'http://b.test'], ['https://a.test', 'http://b.test']];
  }

  #[DataProvider('normalizedValues')]
  public function testTheValueWritten(PropertyType $type, mixed $value, mixed $expected): void
  {
    self::assertSame($expected, $type->normalize($value));
  }

  /**
   * @return iterable<string, array{PropertyType, string, bool}>
   */
  public static function fixedValues(): iterable
  {
    yield 'text: anything' => [PropertyType::Text, 'tomorrow %object.name%', true];
    yield 'empty' => [PropertyType::Url, '  ', true];
    yield 'URL' => [PropertyType::Url, 'https://www.site.test/', true];
    yield 'URL without scheme' => [PropertyType::Url, 'www.site.test', false];
    yield 'javascript URL' => [PropertyType::Image, 'javascript:alert(1)', false];
    yield 'date' => [PropertyType::Date, '2026-12-23', true];
    yield 'date and time' => [PropertyType::Date, '2026-12-23T10:00:00+01:00', true];
    yield 'relative date' => [PropertyType::Date, 'tomorrow', false];
    yield 'impossible date' => [PropertyType::Date, '2026-02-31x', false];
    yield 'number' => [PropertyType::Number, '12.5', true];
    yield 'overflowing number' => [PropertyType::Number, '1e999', false];
    yield 'not a number' => [PropertyType::Number, '12 €', false];
    yield 'boolean' => [PropertyType::Boolean, 'yes', true];
    yield 'not a boolean' => [PropertyType::Boolean, 'maybe', false];
  }

  #[DataProvider('fixedValues')]
  public function testAFixedValueIsChecked(PropertyType $type, string $value, bool $valid): void
  {
    self::assertSame($valid, $type->isValidFixedValue($value));
  }
}

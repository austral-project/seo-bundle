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

namespace Austral\SeoBundle\Tests;

use Austral\SeoBundle\Index\UrlIndex;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * The translations of the bundle: the same keys in English and in French, the keys used by the front (form of the
 * password, validator) present.
 */
#[CoversNothing]
final class TranslationsTest extends TestCase
{
  private const string TRANSLATIONS = __DIR__.'/../translations';

  /**
   * @return iterable<string, array{string}>
   */
  public static function domains(): iterable
  {
    yield 'austral' => ['austral'];
    yield 'austral+intl-icu' => ['austral+intl-icu'];
    yield 'validators' => ['validators'];
  }

  #[DataProvider('domains')]
  public function testTheSameKeysInEveryLanguage(string $domain): void
  {
    self::assertSame($this->keys($domain, 'en'), $this->keys($domain, 'fr'));
  }

  /**
   * @return iterable<string, array{string, string}>
   */
  public static function usedKeys(): iterable
  {
    foreach (['not_allowed', 'invalid'] as $key)
    {
      yield "validators: {$key}" => ['validators', "austral_seo.allowed_domain.{$key}"];
    }
    foreach (['destination_required', 'same_path'] as $key)
    {
      yield "validators: redirection.{$key}" => ['validators', "austral_seo.redirection.{$key}"];
    }
    yield 'validators: parent_not_allowed' => ['validators', 'austral_seo.tree_page.parent_not_allowed'];
    foreach (['protection', 'protected-access'] as $key)
    {
      yield "austral: roles.{$key}" => ['austral', "roles.{$key}"];
    }
    foreach (['title', 'description', 'fields.password', 'actions.unlock', 'errors.password', 'errors.tooManyAttempts'] as $key)
    {
      yield "austral: protection.{$key}" => ['austral', "protection.{$key}"];
    }
    // The beginning of the keys of the cache: its name on the page of the caches (cache-bundle)
    $type = explode('.', UrlIndex::CACHE_TAG)[0];
    yield 'austral: cache.types' => ['austral', "cache.types.{$type}"];
  }

  #[DataProvider('usedKeys')]
  public function testTheKeysUsedByTheFront(string $domain, string $key): void
  {
    foreach (['en', 'fr'] as $language)
    {
      self::assertContains($key, $this->keys($domain, $language), "{$domain}.{$language}");
    }
  }

  /**
   * The keys of a file, in a tree (never flat keys).
   *
   * @return list<string>
   */
  private function keys(string $domain, string $language): array
  {
    $file = self::TRANSLATIONS."/{$domain}.{$language}.yaml";
    self::assertFileExists($file);
    $values = Yaml::parseFile($file);
    self::assertIsArray($values);
    $keys = $this->flatten($values);
    sort($keys);

    return $keys;
  }

  /**
   * @param array<mixed> $values
   *
   * @return list<string>
   */
  private function flatten(array $values, string $prefix = ''): array
  {
    $keys = [];
    foreach ($values as $key => $value)
    {
      self::assertStringNotContainsString('.', (string) $key, "A flat key: {$prefix}{$key}.");
      if (\is_array($value))
      {
        $keys = [...$keys, ...$this->flatten($value, "{$prefix}{$key}.")];
      }
      else
      {
        $keys[] = "{$prefix}{$key}";
      }
    }

    return $keys;
  }
}

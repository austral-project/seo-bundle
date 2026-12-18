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

namespace Austral\SeoBundle\Tests\Seo;

use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Context\UrlContextSettings;
use Austral\SeoBundle\Seo\SocialProfiles;
use Austral\SeoBundle\Tests\Fixtures\MultiDomainUrlContextProvider;
use Austral\SeoBundle\Tests\Fixtures\TestSocialProfileProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The social profiles of the site of a context: the http(s) URLs of the provider without duplicates, the @account of
 * the first X (Twitter) profile, the name of the organization (the provider, else the title suffix of the context).
 */
#[CoversClass(SocialProfiles::class)]
final class SocialProfilesTest extends TestCase
{
  /**
   * Without provider (seo-bundle alone): no profile; the name is the title suffix of the context, when there is one.
   */
  public function testNoProfileWithoutProvider(): void
  {
    $context = new UrlContext('a', 'fr');
    $contextProvider = new MultiDomainUrlContextProvider([$context]);
    $profiles = new SocialProfiles($contextProvider);

    self::assertSame([], $profiles->urls($context));
    self::assertNull($profiles->twitterAccount($context));
    self::assertNull($profiles->organizationName($context));

    $contextProvider->settings[$context->getKey()] = new UrlContextSettings(true, true, '| My site');
    self::assertSame('My site', $profiles->organizationName($context));
  }

  /**
   * The provider is a closure (!service_closure): called only when the profiles are read, once; a closure that
   * gives no provider (the optional service is missing) is no provider.
   */
  public function testTheProviderIsCreatedOnFirstUseOnly(): void
  {
    $context = new UrlContext(null, 'en');
    $calls = 0;
    $provider = new TestSocialProfileProvider(['https://x.com/austral'], 'Austral');
    $profiles = new SocialProfiles(new MultiDomainUrlContextProvider([$context]), static function () use (&$calls, $provider): TestSocialProfileProvider {
      ++$calls;

      return $provider;
    });

    self::assertSame(0, $calls, 'Not created with SocialProfiles.');
    self::assertSame(['https://x.com/austral'], $profiles->urls($context));
    self::assertSame('@austral', $profiles->twitterAccount($context));
    self::assertSame('Austral', $profiles->organizationName($context));
    self::assertSame(1, $calls);

    $calls = 0;
    $withoutService = new SocialProfiles(new MultiDomainUrlContextProvider([$context]), static function () use (&$calls): ?TestSocialProfileProvider {
      ++$calls;

      return null;
    });
    self::assertSame([], $withoutService->urls($context));
    self::assertNull($withoutService->twitterAccount($context));
    self::assertNull($withoutService->organizationName($context));
    self::assertSame(1, $calls, 'A missing provider is not asked for again.');
  }

  /**
   * Only the whole valid absolute http and https URLs are kept, trimmed, in their order, each one once; the provider
   * is asked with the context given.
   */
  public function testOnlyTheHttpUrlsWithoutDuplicates(): void
  {
    $context = new UrlContext('a', 'fr');
    $provider = new TestSocialProfileProvider([
      ' https://www.facebook.com/austral ',
      'https://www.facebook.com/austral',
      'http://www.linkedin.com/company/austral',
      'javascript:alert(1)',
      'ftp://files.site.test/austral',
      '//www.instagram.com/austral',
      'www.youtube.com/austral',
      'https://',
      '',
      '   ',
      'HTTPS://WWW.FLICKR.COM/austral',
      'https://www.space.test/a b',
      "https://www.nbsp.test/a\u{00A0}b",
      "https://www.emspace.test/\u{2003}",
      "\u{00A0}https://www.leading-nbsp.test",
      "https://www.control.test/a\x01b",
      "https://www.newline.test/a\nb",
      "https://www.tab.test/a\tb",
      "https://www.delete.test/a\x7Fb",
      "https://www.invalid-utf8.test/caf\xE9",
      'https:///no-host',
      'https:no-host',
      'http://',
      'https://www.unicode.test/café',
    ]);
    $profiles = new SocialProfiles(new MultiDomainUrlContextProvider([$context]), $provider->closure());

    self::assertSame([
      'https://www.facebook.com/austral',
      'http://www.linkedin.com/company/austral',
      'HTTPS://WWW.FLICKR.COM/austral',
      'https://www.unicode.test/café',
    ], $profiles->urls($context), 'No white space (Unicode too), control character, invalid UTF-8 nor URL without host.');
    self::assertSame([$context], $provider->contexts);
  }

  /**
   * @return iterable<string, array{string, string|null}>
   */
  public static function twitterUrls(): iterable
  {
    yield 'x.com' => ['https://x.com/austral', '@austral'];
    yield 'twitter.com with a slash' => ['https://twitter.com/austral_dev/', '@austral_dev'];
    yield 'www and query' => ['https://www.twitter.com/Austral?lang=fr', '@Austral'];
    yield 'mobile and status' => ['https://mobile.x.com/austral/status/1', '@austral'];
    yield 'http' => ['http://x.com/austral', '@austral'];
    yield 'intent' => ['https://x.com/intent/follow?screen_name=austral', null];
    yield 'home' => ['https://x.com/home', null];
    yield 'i' => ['https://x.com/i/flow/login', null];
    yield 'share' => ['https://twitter.com/share?url=https://www.site.test', null];
    yield 'hashtag' => ['https://x.com/hashtag/austral', null];
    yield 'reserved in capitals' => ['https://x.com/Search', null];
    yield 'no account' => ['https://x.com/', null];
    yield 'invalid character' => ['https://x.com/austral-dev', null];
    yield 'more than 15 characters' => ['https://x.com/abcdefghijklmnop', null];
    yield '15 characters' => ['https://x.com/abcdefghijklmno', '@abcdefghijklmno'];
    yield 'another host ending with x.com' => ['https://notx.com/austral', null];
    yield 'a subdomain of another host' => ['https://x.com.evil.test/austral', null];
    yield 'facebook' => ['https://www.facebook.com/austral', null];
  }

  #[DataProvider('twitterUrls')]
  public function testTheTwitterAccount(string $url, ?string $account): void
  {
    $context = new UrlContext(null, 'en');
    $profiles = new SocialProfiles(new MultiDomainUrlContextProvider([$context]), new TestSocialProfileProvider([$url])->closure());

    self::assertSame($account, $profiles->twitterAccount($context));
  }

  /**
   * The first URL of X (Twitter) with an account: the reserved paths and the other networks are skipped.
   */
  public function testTheTwitterAccountOfTheFirstXProfile(): void
  {
    $context = new UrlContext(null, 'en');
    $profiles = new SocialProfiles(new MultiDomainUrlContextProvider([$context]), new TestSocialProfileProvider([
      'https://www.facebook.com/austral',
      'https://x.com/home',
      'https://x.com/first',
      'https://twitter.com/second',
    ])->closure());

    self::assertSame('@first', $profiles->twitterAccount($context));
  }

  /**
   * The name of the provider, trimmed, wins over the title suffix.
   */
  public function testTheNameOfTheProvider(): void
  {
    $context = new UrlContext('a', 'fr');
    $contextProvider = new MultiDomainUrlContextProvider([$context]);
    $contextProvider->settings[$context->getKey()] = new UrlContextSettings(true, true, '| My site');
    $provider = new TestSocialProfileProvider([], ' Austral ');
    $profiles = new SocialProfiles($contextProvider, $provider->closure());

    self::assertSame('Austral', $profiles->organizationName($context));
    self::assertSame([$context], $provider->contexts);

    $provider->name = '   ';
    self::assertSame('My site', $profiles->organizationName($context), 'A blank name is no name.');
  }

  /**
   * @return iterable<string, array{string|null, string|null, string|null}>
   */
  public static function titleSuffixes(): iterable
  {
    yield 'pipe' => ['| My site', null, 'My site'];
    yield 'dash' => ['- My site', null, 'My site'];
    yield 'separators on both sides' => [' — My site · ', null, 'My site'];
    yield 'separators kept inside' => ['| My site - Paris', null, 'My site - Paris'];
    yield 'the suffix of the pages first' => ['| Site', '- Welcome', 'Site'];
    yield 'else the suffix of the homepage' => [null, '- Welcome –', 'Welcome'];
    yield 'a blank suffix' => ['  ', '| Home', 'Home'];
    yield 'only separators' => [' | ', null, null];
    yield 'no suffix' => [null, null, null];
  }

  #[DataProvider('titleSuffixes')]
  public function testTheNameFromTheTitleSuffix(?string $titleSuffix, ?string $titleSuffixHomepage, ?string $name): void
  {
    $context = new UrlContext('a', 'fr');
    $contextProvider = new MultiDomainUrlContextProvider([$context, new UrlContext('b', 'fr')]);
    $contextProvider->settings[$context->getKey()] = new UrlContextSettings(true, true, $titleSuffix, $titleSuffixHomepage);
    $contextProvider->settings['domain-b_fr'] = new UrlContextSettings(true, true, '| Other site');
    $profiles = new SocialProfiles($contextProvider, new TestSocialProfileProvider()->closure());

    self::assertSame($name, $profiles->organizationName($context));
  }
}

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

namespace Austral\SeoBundle\Seo;

use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\JsonLd\Variable\SiteVariables;

/**
 * Austral Social Profiles.
 *
 * The social profiles of the site of a URL context and the name of its organization, read from the variables of the
 * site (SiteVariables, given by the SiteVariableProviderInterface of website-bundle, domain-bundle or the application):
 * - urls(): the valid absolute http(s) URLs of the profiles (site.sameAs), without duplicates;
 * - twitterAccount(): the @account of the first X (Twitter) profile (twitter:site);
 * - organizationName(): the name of the site (site.name; seo-bundle gives the title suffix of the context without its
 *   separators when no other provider gives one).
 * Without provider of profiles, there is no profile. The providers are created only when the variables are read (the
 * homepage, twitter:site), not with SeoMetadata on every page.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class SocialProfiles
{
  /**
   * First segments of an x.com / twitter.com path that are not accounts.
   */
  private const array TWITTER_RESERVED_PATHS = ['home', 'i', 'intent', 'share', 'search', 'hashtag', 'explore', 'settings', 'login', 'signup'];

  /**
   * SocialProfiles constructor
   *
   * @param SiteVariables $siteVariables
   */
  public function __construct(private readonly SiteVariables $siteVariables)
  {
  }

  /**
   * urls
   * The absolute http(s) URLs of the social profiles of the site of the context, in their order, without duplicates;
   * an invalid URL (isValidUrl()) is left out.
   *
   * @param UrlContext $context
   *
   * @return list<string>
   */
  public function urls(UrlContext $context): array
  {
    $profiles = $this->siteVariables->getValue($context, SiteVariables::SAME_AS);
    $urls = [];
    foreach (is_iterable($profiles) ? $profiles : [$profiles] as $url)
    {
      if (!\is_string($url))
      {
        continue;
      }
      $url = trim($url);
      if ($this->isValidUrl($url) && !\in_array($url, $urls, true))
      {
        $urls[] = $url;
      }
    }

    return $urls;
  }

  /**
   * twitterAccount
   * The @account of the first X (Twitter) profile of the site (x.com or twitter.com), null without one.
   *
   * @param UrlContext $context
   *
   * @return string|null
   */
  public function twitterAccount(UrlContext $context): ?string
  {
    foreach ($this->urls($context) as $url)
    {
      $host = preg_replace('/^(www|mobile)\./', '', strtolower((string) parse_url($url, \PHP_URL_HOST)));
      if ('x.com' !== $host && 'twitter.com' !== $host)
      {
        continue;
      }
      $account = explode('/', trim((string) parse_url($url, \PHP_URL_PATH), '/'))[0];
      if (1 === preg_match('/^[A-Za-z0-9_]{1,15}$/', $account) && !\in_array(strtolower($account), self::TWITTER_RESERVED_PATHS, true))
      {
        return '@'.$account;
      }
    }

    return null;
  }

  /**
   * organizationName
   * The name of the organization of the site of the context (site.name), null when none is known.
   *
   * @param UrlContext $context
   *
   * @return string|null
   */
  public function organizationName(UrlContext $context): ?string
  {
    $name = $this->siteVariables->getValue($context, SiteVariables::NAME);

    return \is_string($name) ? $this->stringOrNull($name) : null;
  }

  /**
   * isValidUrl
   * Whether a whole URL is valid: valid UTF-8 without any white space or control character, parsed by parse_url(),
   * with the scheme http or https (whatever the case) and a host.
   *
   * @param string $url
   *
   * @return bool
   */
  private function isValidUrl(string $url): bool
  {
    // 0: no white space nor control character; 1: one; false: invalid UTF-8
    if ('' === $url || 0 !== preg_match('/[\s\x00-\x1F\x7F]/u', $url))
    {
      return false;
    }
    $parts = parse_url($url);
    if (false === $parts)
    {
      return false;
    }
    $scheme = $parts['scheme'] ?? null;
    $host = $parts['host'] ?? null;

    return \is_string($scheme) && \in_array(strtolower($scheme), ['http', 'https'], true) && \is_string($host) && '' !== $host;
  }

  /**
   * stringOrNull
   *
   * @param string|null $value
   *
   * @return string|null
   */
  private function stringOrNull(?string $value): ?string
  {
    return null !== $value && '' !== trim($value) ? trim($value) : null;
  }
}

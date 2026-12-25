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

namespace Austral\SeoBundle\Validator;

/**
 * Austral Url Destination Rules.
 *
 * The rules of the destination of a redirection (not a constraint: used by the entity Redirection and the validator
 * AllowedDomain), without parse_url() (it does not read a URL as a browser does):
 * - an internal path: the characters [A-Za-z0-9._~!$&'()*+,;=:@%/-], then an optional query ("?...") and an optional
 *   fragment ("#...") of the same characters and "?" (e.g. "/search?q=shoes"), never "//" at its start; no space,
 *   control character nor "\";
 * - an absolute URL: http or https only, no space, control character nor "\", no "@" in its authority, a host of
 *   letters, digits, dots and dashes;
 * - never the path of its own source (isSamePath()).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class UrlDestinationRules
{
  /**
   * An internal path: the path, then an optional query and an optional fragment (end of the value only: "D").
   */
  public const string INTERNAL_PATTERN = "{^[A-Za-z0-9._~!$&'()*+,;=:@%/-]*(?:\\?[A-Za-z0-9._~!$&'()*+,;=:@%/?-]*)?(?:\\#[A-Za-z0-9._~!$&'()*+,;=:@%/?-]*)?$}D";

  /**
   * A value starting with a scheme.
   */
  public const string SCHEME_PATTERN = '#^[A-Za-z][A-Za-z0-9+.-]*:#';

  /**
   * UrlDestinationRules constructor: static rules only.
   */
  private function __construct()
  {
  }

  /**
   * hasScheme
   * Whether the value starts with a scheme ("https:", "javascript:"...): it is not an internal path.
   *
   * @param string $value
   *
   * @return bool
   */
  public static function hasScheme(string $value): bool
  {
    return 1 === preg_match(self::SCHEME_PATTERN, $value);
  }

  /**
   * isInternalPath
   * Whether the value is a path of the site.
   *
   * @param string $value
   *
   * @return bool
   */
  public static function isInternalPath(string $value): bool
  {
    return !self::hasScheme($value) && !str_starts_with($value, '//') && 1 === preg_match(self::INTERNAL_PATTERN, $value);
  }

  /**
   * isSamePath
   * Whether the destination of a redirection is the path of its own source (an endless redirection): the slashes around
   * the paths, the encoding, the query and the fragment of the destination do not count, only its path is searched when
   * the browser follows it.
   *
   * @param string $urlSource      Decoded path
   * @param string $urlDestination
   *
   * @return bool false for an absolute URL
   */
  public static function isSamePath(string $urlSource, string $urlDestination): bool
  {
    $path = substr($urlDestination, 0, strcspn($urlDestination, '?#'));

    return self::isInternalPath($urlDestination) && trim($urlSource, '/') === rawurldecode(trim($path, '/'));
  }

  /**
   * externalHost
   * The host (in lower case) of an absolute http or https URL, null when the value is not such a URL or is not safe.
   *
   * @param string $value
   *
   * @return string|null
   */
  public static function externalHost(string $value): ?string
  {
    if (1 !== preg_match('#^https?://#i', $value) || 1 === preg_match('/[\x00-\x20\x7F\\\\]/', $value))
    {
      return null;
    }
    $rest = substr($value, (int) strpos($value, '://') + 3);
    $authority = substr($rest, 0, strcspn($rest, '/?#'));
    if ('' === $authority || str_contains($authority, '@'))
    {
      return null;
    }
    $host = (string) preg_replace('/:\d+$/D', '', $authority);
    if (1 !== preg_match('/^[A-Za-z0-9](?:[A-Za-z0-9.-]*[A-Za-z0-9])?$/D', $host))
    {
      return null;
    }

    return strtolower($host);
  }
}

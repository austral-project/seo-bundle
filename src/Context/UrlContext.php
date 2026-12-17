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

namespace Austral\SeoBundle\Context;

/**
 * Austral Url Context.
 *
 * Where a URL lives: a domain (null on a single domain) and a language. A path is unique in its context.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class UrlContext
{
  /**
   * Part of the key of a context without domain (single domain).
   */
  public const string KEY_DEFAULT_DOMAIN = 'default';

  /**
   * Prefix of the identifier of a domain in the key of a context: a domain whose identifier is "default" never gets
   * the key of the single domain.
   */
  public const string KEY_DOMAIN_PREFIX = 'domain-';

  /**
   * UrlContext constructor
   *
   * @param string|null $domainId Identifier of the domain, null on a single domain
   * @param string      $language
   */
  public function __construct(
    public ?string $domainId,
    public string $language,
  ) {
  }

  /**
   * getKey
   * Key of the context: "domain-<domainId>_<language>", "default_<language>" without domain. Used in the cache keys
   * and in the URLs of the sitemaps.
   *
   * @return string
   */
  public function getKey(): string
  {
    return (null !== $this->domainId ? self::KEY_DOMAIN_PREFIX.$this->domainId : self::KEY_DEFAULT_DOMAIN).'_'.$this->language;
  }

  /**
   * equals
   *
   * @param UrlContext $context
   *
   * @return bool
   */
  public function equals(UrlContext $context): bool
  {
    return $this->domainId === $context->domainId && $this->language === $context->language;
  }
}

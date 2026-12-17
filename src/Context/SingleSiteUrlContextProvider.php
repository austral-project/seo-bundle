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

use Austral\Contracts\Entity\EntityInterface;
use Austral\HttpBundle\Services\HttpRequest;
use Austral\SeoBundle\Configuration\SeoConfiguration;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Austral Single Site Url Context Provider.
 *
 * Default provider of the URL contexts: a single domain (domainId null), one context by language of
 * austral_seo.languages (the locale of the application by default), the host and the scheme of the request, the
 * settings of austral_seo.defaults. Every object has a URL in every context, and every page can be a parent.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class SingleSiteUrlContextProvider implements UrlContextProviderInterface
{
  /**
   * Scheme of the absolute URLs outside of a request.
   */
  public const string DEFAULT_SCHEME = 'https';

  /**
   * @var array<string, UrlContext>|null contexts by language, built at the first call
   */
  private ?array $contexts = null;

  /**
   * @var UrlContextSettings|null
   */
  private ?UrlContextSettings $settings = null;

  /**
   * SingleSiteUrlContextProvider constructor
   *
   * @param RequestStack        $requestStack
   * @param HttpRequest<object> $httpRequest      Language of the current request
   * @param SeoConfiguration    $seoConfiguration
   */
  public function __construct(
    private readonly RequestStack $requestStack,
    private readonly HttpRequest $httpRequest,
    private readonly SeoConfiguration $seoConfiguration,
  ) {
  }

  /**
   * {@inheritDoc}
   */
  public function getCurrentContext(): UrlContext
  {
    $contexts = $this->contextsByLanguage();
    $language = $this->requestStack->getMainRequest() ? $this->httpRequest->getLanguage() : null;

    return (null !== $language ? ($contexts[$language] ?? null) : null) ?? $contexts[array_key_first($contexts)];
  }

  /**
   * {@inheritDoc}
   */
  public function getContexts(): array
  {
    return array_values($this->contextsByLanguage());
  }

  /**
   * {@inheritDoc}
   */
  public function getObjectContexts(EntityInterface $object): array
  {
    return $this->getContexts();
  }

  /**
   * {@inheritDoc}
   */
  public function isAllowedParent(EntityInterface $object, EntityInterface $parent): bool
  {
    return true;
  }

  /**
   * {@inheritDoc}
   */
  public function getHost(UrlContext $context): ?string
  {
    return $this->requestStack->getMainRequest()?->getHost();
  }

  /**
   * {@inheritDoc}
   */
  public function getScheme(UrlContext $context): string
  {
    return $this->requestStack->getMainRequest()?->getScheme() ?? self::DEFAULT_SCHEME;
  }

  /**
   * {@inheritDoc}
   */
  public function getSettings(UrlContext $context): UrlContextSettings
  {
    return $this->settings ??= new UrlContextSettings(
      (bool) $this->seoConfiguration->get('defaults.index', true),
      (bool) $this->seoConfiguration->get('defaults.follow', true),
      $this->stringOrNull($this->seoConfiguration->get('defaults.title_suffix')),
      $this->stringOrNull($this->seoConfiguration->get('defaults.title_suffix_homepage')),
    );
  }

  /**
   * {@inheritDoc}
   */
  public function getLabel(UrlContext $context): string
  {
    return strtoupper($context->language);
  }

  /**
   * contextsByLanguage
   *
   * @return non-empty-array<string, UrlContext>
   */
  private function contextsByLanguage(): array
  {
    if (null === $this->contexts)
    {
      $this->contexts = [];
      $languages = $this->seoConfiguration->get('languages', []);
      foreach (\is_array($languages) ? $languages : [] as $language)
      {
        if (\is_string($language) && '' !== $language)
        {
          $this->contexts[$language] = new UrlContext(null, $language);
        }
      }
      if ([] === $this->contexts)
      {
        $language = $this->httpRequest->getLanguage();
        $this->contexts[$language] = new UrlContext(null, $language);
      }
    }

    return $this->contexts;
  }

  /**
   * stringOrNull
   *
   * @param mixed $value
   *
   * @return string|null
   */
  private function stringOrNull(mixed $value): ?string
  {
    return \is_string($value) && '' !== $value ? $value : null;
  }
}

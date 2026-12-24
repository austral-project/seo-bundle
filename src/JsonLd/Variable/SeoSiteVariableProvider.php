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

namespace Austral\SeoBundle\JsonLd\Variable;

use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Context\UrlContextProviderInterface;
use Austral\SeoBundle\Routing\UrlGenerator;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Austral Seo Site Variable Provider.
 *
 * The variables of the site that seo-bundle knows from its configuration, with the lowest priority (-100): the other
 * providers (website-bundle, domain-bundle, the application) replace them.
 * - site.name: the title suffix of the context without its separators ("| My site" gives "My site"), the one of the
 *   homepage otherwise;
 * - site.url: the absolute URL of the homepage of the context.
 *
 * @template T of object
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class SeoSiteVariableProvider implements SiteVariableProviderInterface
{
  /**
   * SeoSiteVariableProvider constructor
   *
   * @param UrlContextProviderInterface $urlContextProvider
   * @param UrlGenerator<T>             $urlGenerator
   */
  public function __construct(
    private readonly UrlContextProviderInterface $urlContextProvider,
    private readonly UrlGenerator $urlGenerator,
  ) {
  }

  /**
   * {@inheritDoc}
   */
  public function getSiteVariables(): array
  {
    return [];
  }

  /**
   * {@inheritDoc}
   */
  public function getSiteValues(UrlContext $context): array
  {
    $settings = $this->urlContextProvider->getSettings($context);
    $suffix = $this->stringOrNull($settings->titleSuffix) ?? $this->stringOrNull($settings->titleSuffixHomepage);

    return [
      SiteVariables::NAME => null !== $suffix ? $this->stringOrNull((string) preg_replace('/^[\s\-|–—·:•]+|[\s\-|–—·:•]+$/u', '', $suffix)) : null,
      SiteVariables::URL => $this->urlGenerator->generateByPath('', $context, null, [], UrlGeneratorInterface::ABSOLUTE_URL),
    ];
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

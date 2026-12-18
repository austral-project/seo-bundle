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

namespace Austral\SeoBundle\JsonLd\Provider;

use Austral\SeoBundle\JsonLd\JsonLdContext;
use Austral\SeoBundle\JsonLd\JsonLdProviderInterface;
use Austral\SeoBundle\Seo\SocialProfiles;

/**
 * Austral Organization Json Ld Provider.
 *
 * On the homepage only, the Organization and the WebSite of the site of the context (schema.org):
 * - Organization ("<homepage>#organization"): its name (SocialProfiles::organizationName()), the URL of the homepage
 *   and its social profiles (sameAs); not given when neither the name nor a profile is known;
 * - WebSite ("<homepage>#website"): the URL of the homepage, the name, the language, the Organization as publisher.
 * Priority -100: a provider of the application giving a node with the same "@id" replaces it.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class OrganizationJsonLdProvider implements JsonLdProviderInterface
{
  /**
   * Suffixes of the "@id" of the nodes, after the URL of the homepage.
   */
  public const string ID_ORGANIZATION = '#organization';
  public const string ID_WEBSITE = '#website';

  /**
   * OrganizationJsonLdProvider constructor
   *
   * @param SocialProfiles $socialProfiles
   */
  public function __construct(private readonly SocialProfiles $socialProfiles)
  {
  }

  /**
   * {@inheritDoc}
   */
  public function nodes(JsonLdContext $context): iterable
  {
    $homepageUrl = $context->homepageUrl;
    if (!$context->isHomepage || null === $homepageUrl)
    {
      return [];
    }
    $name = $this->socialProfiles->organizationName($context->urlContext);
    $sameAs = $this->socialProfiles->urls($context->urlContext);
    $nodes = [];
    $organizationId = null;
    if (null !== $name || [] !== $sameAs)
    {
      $organizationId = $homepageUrl.self::ID_ORGANIZATION;
      $nodes[] = $this->withoutNull([
        '@type' => 'Organization',
        '@id' => $organizationId,
        'name' => $name,
        'url' => $homepageUrl,
        'sameAs' => [] !== $sameAs ? $sameAs : null,
      ]);
    }
    $nodes[] = $this->withoutNull([
      '@type' => 'WebSite',
      '@id' => $homepageUrl.self::ID_WEBSITE,
      'url' => $homepageUrl,
      'name' => $name,
      'inLanguage' => str_replace('_', '-', $context->urlContext->language),
      'publisher' => null !== $organizationId ? ['@id' => $organizationId] : null,
    ]);

    return $nodes;
  }

  /**
   * withoutNull
   *
   * @param array<string, mixed> $node
   *
   * @return array<string, mixed>
   */
  private function withoutNull(array $node): array
  {
    return array_filter($node, static fn (mixed $value): bool => null !== $value);
  }
}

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

namespace Austral\SeoBundle\Tests\Fixtures;

use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Seo\SocialProfileProviderInterface;

/**
 * Provider of the social profiles of a site, as website-bundle gives it: the URLs and the name decided by the test, the
 * contexts asked kept.
 */
final class TestSocialProfileProvider implements SocialProfileProviderInterface
{
  /**
   * @var list<UrlContext> the contexts asked, in their order
   */
  public array $contexts = [];

  /**
   * TestSocialProfileProvider constructor
   *
   * @param list<string> $urls
   * @param string|null  $name
   */
  public function __construct(
    public array $urls = [],
    public ?string $name = null,
  ) {
  }

  /**
   * closure
   * The provider as SocialProfiles gets it (!service_closure): a closure that returns it.
   *
   * @return \Closure(): self
   */
  public function closure(): \Closure
  {
    return fn (): self => $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getSocialProfileUrls(UrlContext $context): array
  {
    $this->contexts[] = $context;

    return $this->urls;
  }

  /**
   * {@inheritDoc}
   */
  public function getOrganizationName(UrlContext $context): ?string
  {
    $this->contexts[] = $context;

    return $this->name;
  }
}

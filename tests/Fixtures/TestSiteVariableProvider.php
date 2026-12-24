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
use Austral\SeoBundle\JsonLd\Variable\SiteVariableProviderInterface;
use Austral\SeoBundle\JsonLd\Variable\SiteVariables;
use Austral\SeoBundle\JsonLd\Variable\Variable;

/**
 * Provider of the variables of the site, as website-bundle, domain-bundle or the application gives it: the values
 * decided by the test (by default the profiles and the name, site.sameAs and site.name), the contexts asked kept; it
 * fails when the test asks it.
 */
final class TestSiteVariableProvider implements SiteVariableProviderInterface
{
  /**
   * @var list<UrlContext> the contexts asked, in their order
   */
  public array $contexts = [];

  /**
   * @var bool true: getSiteValues() throws an exception
   */
  public bool $fails = false;

  /**
   * TestSiteVariableProvider constructor
   *
   * @param list<string>         $urls      the profiles (site.sameAs)
   * @param string|null          $name      the name of the site (site.name)
   * @param array<string, mixed> $values    other values, by name of variable
   * @param list<Variable>       $variables the variables of the site added by the provider
   */
  public function __construct(
    public array $urls = [],
    public ?string $name = null,
    public array $values = [],
    public array $variables = [],
  ) {
  }

  /**
   * {@inheritDoc}
   */
  public function getSiteVariables(): array
  {
    return $this->variables;
  }

  /**
   * {@inheritDoc}
   */
  public function getSiteValues(UrlContext $context): array
  {
    $this->contexts[] = $context;
    if ($this->fails)
    {
      throw new \RuntimeException('The provider fails.');
    }

    return $this->values + [SiteVariables::SAME_AS => $this->urls, SiteVariables::NAME => $this->name];
  }
}

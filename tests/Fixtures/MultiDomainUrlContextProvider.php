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

use Austral\Contracts\Entity\EntityInterface;
use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Context\UrlContextProviderInterface;
use Austral\SeoBundle\Context\UrlContextSettings;

/**
 * Provider of the URL contexts of several domains, as a multi-domain bundle gives it: a host by domain, the domains of
 * an object and the parents allowed decided by the test.
 */
final class MultiDomainUrlContextProvider implements UrlContextProviderInterface
{
  /**
   * @var UrlContext
   */
  public UrlContext $current;

  /**
   * @var (\Closure(EntityInterface<object>): list<UrlContext>)|null
   */
  public ?\Closure $objectContexts = null;

  /**
   * @var (\Closure(EntityInterface<object>, EntityInterface<object>): bool)|null
   */
  public ?\Closure $allowedParent = null;

  /**
   * @var array<string, UrlContextSettings>
   */
  public array $settings = [];

  /**
   * MultiDomainUrlContextProvider constructor
   *
   * @param list<UrlContext>      $contexts
   * @param array<string, string> $hosts    host by domain identifier
   */
  public function __construct(
    private readonly array $contexts,
    private readonly array $hosts = [],
  ) {
    $this->current = $contexts[0];
  }

  /**
   * {@inheritDoc}
   */
  public function getCurrentContext(): UrlContext
  {
    return $this->current;
  }

  /**
   * {@inheritDoc}
   */
  public function getContexts(): array
  {
    return $this->contexts;
  }

  /**
   * {@inheritDoc}
   */
  public function getObjectContexts(EntityInterface $object): array
  {
    return null !== $this->objectContexts ? ($this->objectContexts)($object) : $this->contexts;
  }

  /**
   * {@inheritDoc}
   */
  public function isAllowedParent(EntityInterface $object, EntityInterface $parent): bool
  {
    return null === $this->allowedParent || ($this->allowedParent)($object, $parent);
  }

  /**
   * {@inheritDoc}
   */
  public function getHost(UrlContext $context): ?string
  {
    return $this->hosts[(string) $context->domainId] ?? null;
  }

  /**
   * {@inheritDoc}
   */
  public function getScheme(UrlContext $context): string
  {
    return 'https';
  }

  /**
   * {@inheritDoc}
   */
  public function getSettings(UrlContext $context): UrlContextSettings
  {
    return $this->settings[$context->getKey()] ?? new UrlContextSettings();
  }

  /**
   * {@inheritDoc}
   */
  public function getLabel(UrlContext $context): string
  {
    return $context->getKey();
  }
}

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

namespace Austral\SeoBundle\Tests\Fixtures\Admin;

use Austral\Contracts\Entity\EntityInterface;
use Austral\SeoBundle\Context\SingleSiteUrlContextProvider;
use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Context\UrlContextProviderInterface;
use Austral\SeoBundle\Context\UrlContextSettings;
use Austral\SeoBundle\Tests\Fixtures\Entity\Page;

/**
 * Provider of the URL contexts of the test application, as a multi-domain bundle replaces it: the contexts of the
 * single domain, a page named "Locked parent" refused as parent (a page of one domain under which an object of every
 * domain cannot go).
 */
final class AdminUrlContextProvider implements UrlContextProviderInterface
{
  /**
   * Name of the page refused as parent.
   */
  public const string LOCKED_PARENT = 'Locked parent';

  /**
   * AdminUrlContextProvider constructor
   *
   * @param SingleSiteUrlContextProvider $singleSiteUrlContextProvider
   */
  public function __construct(private readonly SingleSiteUrlContextProvider $singleSiteUrlContextProvider)
  {
  }

  /**
   * {@inheritDoc}
   */
  public function getCurrentContext(): UrlContext
  {
    return $this->singleSiteUrlContextProvider->getCurrentContext();
  }

  /**
   * {@inheritDoc}
   */
  public function getContexts(): array
  {
    return $this->singleSiteUrlContextProvider->getContexts();
  }

  /**
   * {@inheritDoc}
   */
  public function getObjectContexts(EntityInterface $object): array
  {
    return $this->singleSiteUrlContextProvider->getObjectContexts($object);
  }

  /**
   * {@inheritDoc}
   */
  public function isAllowedParent(EntityInterface $object, EntityInterface $parent): bool
  {
    return !$parent instanceof Page || self::LOCKED_PARENT !== $parent->getName();
  }

  /**
   * {@inheritDoc}
   */
  public function getHost(UrlContext $context): ?string
  {
    return $this->singleSiteUrlContextProvider->getHost($context);
  }

  /**
   * {@inheritDoc}
   */
  public function getScheme(UrlContext $context): string
  {
    return $this->singleSiteUrlContextProvider->getScheme($context);
  }

  /**
   * {@inheritDoc}
   */
  public function getSettings(UrlContext $context): UrlContextSettings
  {
    return $this->singleSiteUrlContextProvider->getSettings($context);
  }

  /**
   * {@inheritDoc}
   */
  public function getLabel(UrlContext $context): string
  {
    return $this->singleSiteUrlContextProvider->getLabel($context);
  }
}

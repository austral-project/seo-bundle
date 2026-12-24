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
 * domain cannot go). With domains (the choices of a domain in the forms of the admin), the contexts of the site are
 * the ones of each domain ("<domain>.site.test"); the objects keep the contexts of the single domain.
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
   * @param list<string>                 $domains                      Identifiers of the domains of the site (none: a single domain)
   */
  public function __construct(private readonly SingleSiteUrlContextProvider $singleSiteUrlContextProvider, private readonly array $domains = [])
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
    $contexts = $this->singleSiteUrlContextProvider->getContexts();
    if ([] === $this->domains)
    {
      return $contexts;
    }
    $domainContexts = [];
    foreach ($this->domains as $domainId)
    {
      foreach ($contexts as $context)
      {
        $domainContexts[] = new UrlContext($domainId, $context->language);
      }
    }

    return $domainContexts;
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
    return null !== $context->domainId && \in_array($context->domainId, $this->domains, true) ? "{$context->domainId}.site.test" : $this->singleSiteUrlContextProvider->getHost($context);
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

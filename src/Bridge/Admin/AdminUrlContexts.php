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

namespace Austral\SeoBundle\Bridge\Admin;

use Austral\AdminBundle\Module\ContentLanguages;
use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Context\UrlContextProviderInterface;
use Austral\SeoBundle\Context\UrlContextScopeInterface;
use Doctrine\ORM\QueryBuilder;

/**
 * Austral Admin Url Contexts.
 *
 * The URL contexts of the site that the current user may see in the admin: those of the languages of his content
 * (ContentLanguages of admin-bundle, when the content has languages) that every scope allows (UrlContextScopeInterface).
 * Without scope and without restricted language, every context of the site.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class AdminUrlContexts
{
  /**
   * AdminUrlContexts constructor
   *
   * @param UrlContextProviderInterface        $urlContextProvider
   * @param ContentLanguages                   $contentLanguages
   * @param iterable<UrlContextScopeInterface> $scopes             Services tagged "austral_seo.url_context_scope"
   */
  public function __construct(
    private readonly UrlContextProviderInterface $urlContextProvider,
    private readonly ContentLanguages $contentLanguages,
    private readonly iterable $scopes = [],
  ) {
  }

  /**
   * all
   *
   * @return list<UrlContext> The contexts that the current user may see, in the order of the site
   */
  public function all(): array
  {
    return array_values(array_filter($this->urlContextProvider->getContexts(), $this->isAllowed(...)));
  }

  /**
   * isAllowed
   *
   * @param UrlContext $context
   *
   * @return bool
   */
  public function isAllowed(UrlContext $context): bool
  {
    if ([] !== $this->contentLanguages->configured() && !$this->contentLanguages->isAllowed($context->language))
    {
      return false;
    }
    foreach ($this->scopes as $scope)
    {
      if (!$scope->isAllowed($context))
      {
        return false;
      }
    }

    return true;
  }

  /**
   * isRestricted
   *
   * @return bool True when the current user does not see every context of the site
   */
  public function isRestricted(): bool
  {
    return \count($this->all()) !== \count($this->urlContextProvider->getContexts());
  }

  /**
   * restrict
   * Keeps the rows of the contexts that the current user may see (properties domainId and language of the alias).
   *
   * @param QueryBuilder $queryBuilder
   * @param string       $alias
   *
   * @return void
   */
  public function restrict(QueryBuilder $queryBuilder, string $alias): void
  {
    if (!$this->isRestricted())
    {
      return;
    }
    $conditions = [];
    foreach ($this->all() as $index => $context)
    {
      $parameter = "austral_seo_context_{$index}";
      $queryBuilder->setParameter("{$parameter}_language", $context->language);
      if (null === $context->domainId)
      {
        $conditions[] = "({$alias}.domainId IS NULL AND {$alias}.language = :{$parameter}_language)";
        continue;
      }
      $queryBuilder->setParameter("{$parameter}_domain", $context->domainId);
      $conditions[] = "({$alias}.domainId = :{$parameter}_domain AND {$alias}.language = :{$parameter}_language)";
    }
    $queryBuilder->andWhere([] !== $conditions ? implode(' OR ', $conditions) : '1 = 0');
  }
}

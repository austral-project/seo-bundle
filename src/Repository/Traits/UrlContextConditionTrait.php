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

namespace Austral\SeoBundle\Repository\Traits;

use Austral\SeoBundle\Context\UrlContext;
use Doctrine\ORM\QueryBuilder;

/**
 * Austral Url Context Condition Trait.
 *
 * Restriction of the queries of a repository to a URL context (domain + language).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
trait UrlContextConditionTrait
{
  /**
   * contextCondition
   * Restricts a query to a context: its language, and its domain (IS NULL on a single domain).
   *
   * @param QueryBuilder $queryBuilder
   * @param string       $alias
   * @param UrlContext   $context
   *
   * @return void
   */
  private function contextCondition(QueryBuilder $queryBuilder, string $alias, UrlContext $context): void
  {
    $queryBuilder->andWhere("{$alias}.language = :contextLanguage")->setParameter('contextLanguage', $context->language);
    if (null === $context->domainId)
    {
      $queryBuilder->andWhere("{$alias}.domainId IS NULL");
    }
    else
    {
      $queryBuilder->andWhere("{$alias}.domainId = :contextDomainId")->setParameter('contextDomainId', $context->domainId);
    }
  }
}

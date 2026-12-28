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

namespace Austral\SeoBundle\Tests\Bridge\Admin;

use Austral\AdminBundle\Module\ContentLanguages;
use Austral\AdminBundle\Module\ContentLanguageScopeInterface;
use Austral\SeoBundle\Bridge\Admin\AdminUrlContexts;
use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Context\UrlContextProviderInterface;
use Austral\SeoBundle\Context\UrlContextScopeInterface;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The URL contexts that the user may see: the languages of his content, the scopes.
 */
#[CoversClass(AdminUrlContexts::class)]
final class AdminUrlContextsTest extends TestCase
{
  public function testEveryContextWithoutRestriction(): void
  {
    $contexts = $this->contexts();
    $queryBuilder = $this->queryBuilder();
    $contexts->restrict($queryBuilder, 'u');

    self::assertCount(4, $contexts->all());
    self::assertFalse($contexts->isRestricted());
    self::assertNull($queryBuilder->getDQLPart('where'), 'As before the scopes.');
  }

  public function testTheLanguagesOfHisContent(): void
  {
    $contexts = $this->contexts(['en', 'fr'], ['fr']);

    self::assertSame(['domain-a_fr', 'domain-b_fr'], array_map(static fn (UrlContext $context): string => $context->getKey(), $contexts->all()));
    self::assertTrue($contexts->isRestricted());
  }

  public function testTheScopesAndTheQuery(): void
  {
    $contexts = $this->contexts([], null, ['a']);
    $queryBuilder = $this->queryBuilder();
    $contexts->restrict($queryBuilder, 'u');

    self::assertSame(['domain-a_en', 'domain-a_fr'], array_map(static fn (UrlContext $context): string => $context->getKey(), $contexts->all()), 'A site in one language of the content: the languages are not restricted by the admin.');
    self::assertStringEndsWith('WHERE (u.domainId = :austral_seo_context_0_domain AND u.language = :austral_seo_context_0_language) OR (u.domainId = :austral_seo_context_1_domain AND u.language = :austral_seo_context_1_language)', $queryBuilder->getDQL());
    self::assertSame('a', $queryBuilder->getParameter('austral_seo_context_1_domain')?->getValue());
    self::assertSame('fr', $queryBuilder->getParameter('austral_seo_context_1_language')?->getValue());

    $contexts = $this->contexts([], null, []);
    $queryBuilder = $this->queryBuilder();
    $contexts->restrict($queryBuilder, 'u');
    self::assertSame([], $contexts->all());
    self::assertStringEndsWith('WHERE 1 = 0', $queryBuilder->getDQL(), 'No context: nothing.');
  }

  private function queryBuilder(): QueryBuilder
  {
    return new QueryBuilder($this->createStub(EntityManagerInterface::class))->select('u')->from(\stdClass::class, 'u');
  }

  /**
   * @param list<string>      $languages Languages of the content
   * @param list<string>|null $allowed   Languages of the user
   * @param list<string>|null $domains   Domains of the scope
   */
  private function contexts(array $languages = [], ?array $allowed = null, ?array $domains = null): AdminUrlContexts
  {
    $provider = $this->createStub(UrlContextProviderInterface::class);
    $provider->method('getContexts')->willReturn([new UrlContext('a', 'en'), new UrlContext('a', 'fr'), new UrlContext('b', 'en'), new UrlContext('b', 'fr')]);
    $languageScope = $this->createStub(ContentLanguageScopeInterface::class);
    $languageScope->method('languages')->willReturn($allowed);
    $scope = $this->createStub(UrlContextScopeInterface::class);
    $scope->method('isAllowed')->willReturnCallback(static fn (UrlContext $context): bool => null === $domains || \in_array($context->domainId, $domains, true));

    return new AdminUrlContexts($provider, new ContentLanguages($languages, [$languageScope]), [$scope]);
  }
}

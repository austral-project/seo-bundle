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

namespace Austral\SeoBundle\Tests\JsonLd\Variable;

use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Context\UrlContextSettings;
use Austral\SeoBundle\JsonLd\Variable\SeoSiteVariableProvider;
use Austral\SeoBundle\JsonLd\Variable\SiteVariableProviderInterface;
use Austral\SeoBundle\JsonLd\Variable\SiteVariables;
use Austral\SeoBundle\JsonLd\Variable\Variable;
use Austral\SeoBundle\JsonLd\Variable\VariableGroup;
use Austral\SeoBundle\JsonLd\Variable\VariableType;
use Austral\SeoBundle\Routing\UrlGenerator;
use Austral\SeoBundle\Tests\Fixtures\ElasticSearch\RecordingLogger;
use Austral\SeoBundle\Tests\Fixtures\MultiDomainUrlContextProvider;
use Austral\SeoBundle\Tests\Fixtures\SeoKit;
use Austral\SeoBundle\Tests\Fixtures\TestRouter;
use Austral\SeoBundle\Tests\Fixtures\TestSiteVariableProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\RequestContext;

/**
 * The variables of the site ("%site.…%") of a context: the providers of the tag austral_seo.site_variable_provider by
 * priority (domain-bundle, website-bundle, the application, then seo-bundle), the first value given wins, an empty
 * value lets the next provider give it, a provider that fails is ignored (logged); kept by context until kernel.reset.
 */
#[CoversClass(SiteVariables::class)]
#[CoversClass(SeoSiteVariableProvider::class)]
final class SiteVariablesTest extends TestCase
{
  public function testTheFirstProviderWins(): void
  {
    $context = new UrlContext('a', 'fr');
    $domain = new TestSiteVariableProvider(['https://x.com/domain'], 'Domain name', ['site.logo' => 'https://www.site.test/logo.png']);
    $website = new TestSiteVariableProvider(['https://x.com/website', 'https://www.facebook.com/website'], 'Website name', ['site.url' => 'https://www.website.test/']);
    $variables = new SiteVariables([$domain, $website]);

    self::assertSame([
      'site.logo' => 'https://www.site.test/logo.png',
      'site.sameAs' => ['https://x.com/domain'],
      'site.name' => 'Domain name',
      'site.url' => 'https://www.website.test/',
    ], $variables->getValues($context));
    self::assertSame('Domain name', $variables->getValue($context, SiteVariables::NAME));
    self::assertNull($variables->getValue($context, 'site.unknown'));
  }

  /**
   * An empty value (null, '', a text of spaces only or []) is no value: the next provider gives it.
   */
  public function testAnEmptyValueLetsTheNextProviderGiveIt(): void
  {
    $context = new UrlContext(null, 'en');
    $variables = new SiteVariables([
      new TestSiteVariableProvider([], " \t\n ", ['site.logo' => '   ']),
      new TestSiteVariableProvider([], null, ['site.logo' => '']),
      new TestSiteVariableProvider(['https://x.com/austral'], 'Austral', ['site.logo' => 'https://www.site.test/logo.png']),
    ]);

    self::assertSame(['https://x.com/austral'], $variables->getValue($context, SiteVariables::SAME_AS));
    self::assertSame('Austral', $variables->getValue($context, SiteVariables::NAME));
    self::assertSame('https://www.site.test/logo.png', $variables->getValue($context, SiteVariables::LOGO));
  }

  /**
   * The values are asked once by context, again after kernel.reset; every provider is asked with the context.
   */
  public function testTheValuesAreKeptByContextUntilTheReset(): void
  {
    $first = new UrlContext('a', 'fr');
    $second = new UrlContext('b', 'fr');
    $provider = new TestSiteVariableProvider([], 'Austral');
    $variables = new SiteVariables([$provider]);

    $variables->getValues($first);
    $variables->getValue($first, SiteVariables::NAME);
    $variables->getValue($second, SiteVariables::NAME);
    self::assertCount(2, $provider->contexts);
    self::assertSame($first, $provider->contexts[0]);
    self::assertSame($second, $provider->contexts[1]);

    $provider->name = 'New name';
    self::assertSame('Austral', $variables->getValue($first, SiteVariables::NAME));
    $variables->reset();
    self::assertSame('New name', $variables->getValue($first, SiteVariables::NAME));
  }

  /**
   * A provider that fails gives nothing (logged in the channel of the bundle), the others still give their values.
   */
  public function testAProviderThatFailsIsIgnored(): void
  {
    $context = new UrlContext(null, 'en');
    $failing = new TestSiteVariableProvider(['https://x.com/failing'], 'Failing');
    $failing->fails = true;
    $logger = new RecordingLogger();
    $variables = new SiteVariables([$failing, new TestSiteVariableProvider([], 'Austral')], $logger);

    self::assertSame('Austral', $variables->getValue($context, SiteVariables::NAME));
    self::assertCount(1, $logger->messages);
    self::assertSame('error: The site variable provider {provider} failed for the context {context}: {message}', $logger->messages[0]);

    self::assertSame([], new SiteVariables([$failing])->getValues($context), 'Without logger.');
  }

  /**
   * A provider whose list of variables fails: ignored (logged), the variables of the site and of the other providers
   * are given.
   */
  public function testAProviderWhoseVariablesFailIsIgnored(): void
  {
    $failing = new class implements SiteVariableProviderInterface {
      public function getSiteVariables(): array
      {
        throw new \RuntimeException('No variables.');
      }

      public function getSiteValues(UrlContext $context): array
      {
        return [];
      }
    };
    $logger = new RecordingLogger();
    $variables = new SiteVariables([$failing, new TestSiteVariableProvider([], null, [], [new Variable('site.telephone', VariableType::Text, VariableGroup::Site, 'x')])], $logger);

    self::assertSame(['site.name', 'site.url', 'site.logo', 'site.sameAs', 'site.telephone'], array_keys($variables->getVariables()));
    self::assertCount(1, $logger->messages);
    self::assertStringStartsWith('error:', $logger->messages[0]);
  }

  /**
   * The variables of the site: name, URL, logo and profiles, then those of the providers (of the group "site" only,
   * the first definition of a name wins).
   */
  public function testTheVariablesOfTheSite(): void
  {
    $variables = new SiteVariables([
      new TestSiteVariableProvider([], null, [], [
        new Variable('site.telephone', VariableType::Text, VariableGroup::Site, 'json_ld.variables.site.telephone'),
        new Variable('site.name', VariableType::Url, VariableGroup::Site, 'other'),
        new Variable('object.name', VariableType::Text, VariableGroup::Site, 'other'),
        new Variable('site.page', VariableType::Text, VariableGroup::Page, 'other'),
      ]),
      new TestSiteVariableProvider([], null, [], [new Variable('site.telephone', VariableType::Url, VariableGroup::Site, 'second')]),
    ]);

    $all = $variables->getVariables();
    self::assertSame(['site.name', 'site.url', 'site.logo', 'site.sameAs', 'site.telephone'], array_keys($all));
    self::assertSame(VariableType::Text, $all['site.name']->type);
    self::assertSame(VariableType::Image, $all['site.logo']->type);
    self::assertSame(VariableType::UrlList, $all['site.sameAs']->type);
    self::assertSame('json_ld.variables.site.telephone', $all['site.telephone']->label);
  }

  /**
   * The providers are created when the variables are read, not with SiteVariables.
   */
  public function testTheProvidersAreCreatedOnFirstUse(): void
  {
    $created = 0;
    $providers = (static function () use (&$created): \Generator {
      ++$created;
      yield new TestSiteVariableProvider([], 'Austral');
    })();
    $variables = new SiteVariables($providers);

    self::assertSame(0, $created);
    self::assertSame('Austral', $variables->getValue(new UrlContext(null, 'en'), SiteVariables::NAME));
    self::assertSame(1, $created);
  }

  /**
   * seo-bundle gives what its configuration knows: the name from the title suffix of the context without its
   * separators, the absolute URL of the homepage of the context.
   */
  public function testTheVariablesGivenBySeoBundle(): void
  {
    $context = new UrlContext('a', 'fr');
    $contextProvider = new MultiDomainUrlContextProvider([$context]);
    $kit = new SeoKit(['languages' => ['fr']], $contextProvider);
    $request = Request::create('https://www.site.test/page');
    $kit->requestStack->push($request);
    $urlGenerator = new UrlGenerator(TestRouter::create(new RequestContext()->fromRequest($request)), $kit->requestStack, $kit->index, $contextProvider, $kit->registry, $kit->configuration);
    $provider = new SeoSiteVariableProvider($contextProvider, $urlGenerator);

    self::assertSame([], $provider->getSiteVariables());
    $values = $provider->getSiteValues($context);
    self::assertNull($values[SiteVariables::NAME]);
    self::assertIsString($values[SiteVariables::URL]);
    self::assertStringStartsWith('https://', $values[SiteVariables::URL]);

    foreach ([['| My site', null, 'My site'], [' — My site · ', null, 'My site'], ['| My site - Paris', null, 'My site - Paris'], [null, '- Welcome –', 'Welcome'], [' | ', null, null]] as [$suffix, $homepageSuffix, $name])
    {
      $contextProvider->settings[$context->getKey()] = new UrlContextSettings(true, true, $suffix, $homepageSuffix);
      self::assertSame($name, $provider->getSiteValues($context)[SiteVariables::NAME], (string) $suffix);
    }
  }
}

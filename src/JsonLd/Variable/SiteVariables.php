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

namespace Austral\SeoBundle\JsonLd\Variable;

use Austral\SeoBundle\Context\UrlContext;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Austral Site Variables.
 *
 * The variables of the site of a URL context ("%site.…%"), from the providers (SiteVariableProviderInterface, tag
 * austral_seo.site_variable_provider, by priority): the standard variables (name, URL of the homepage, logo, social
 * profiles) and the ones the providers declare. For a variable, the value of the provider with the highest priority
 * wins, an empty value leaving it to the next one. The values of a context are read once by request (kernel.reset);
 * a provider that throws (declaring its variables or giving its values) is ignored (logged), so the page and the
 * admin are still rendered. Read by the JSON-LD (VariableResolver) and by SocialProfiles (twitter:site).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class SiteVariables implements ResetInterface
{
  /**
   * Standard variables.
   */
  public const string NAME = 'site.name';
  public const string URL = 'site.url';
  public const string LOGO = 'site.logo';
  public const string SAME_AS = 'site.sameAs';

  /**
   * @var array<string, Variable>|null declared variables by name, built at the first call
   */
  private ?array $variables = null;

  /**
   * @var array<string, array<string, mixed>> values by key of context
   */
  private array $values = [];

  /**
   * SiteVariables constructor
   *
   * @param iterable<SiteVariableProviderInterface> $providers By priority
   * @param LoggerInterface|null                    $logger
   */
  public function __construct(
    private readonly iterable $providers,
    private readonly ?LoggerInterface $logger = null,
  ) {
  }

  /**
   * getVariables
   * The variables of the site, by name: the standard ones, then the ones of the providers.
   *
   * @return array<string, Variable>
   */
  public function getVariables(): array
  {
    if (null === $this->variables)
    {
      $this->variables = [
        self::NAME => new Variable(self::NAME, VariableType::Text, VariableGroup::Site, 'json_ld.variables.site.name'),
        self::URL => new Variable(self::URL, VariableType::Url, VariableGroup::Site, 'json_ld.variables.site.url'),
        self::LOGO => new Variable(self::LOGO, VariableType::Image, VariableGroup::Site, 'json_ld.variables.site.logo'),
        self::SAME_AS => new Variable(self::SAME_AS, VariableType::UrlList, VariableGroup::Site, 'json_ld.variables.site.sameAs'),
      ];
      foreach ($this->providers as $provider)
      {
        foreach ($this->providerVariables($provider) as $variable)
        {
          if (VariableGroup::Site === $variable->group && str_starts_with($variable->name, 'site.'))
          {
            $this->variables[$variable->name] ??= $variable;
          }
        }
      }
    }

    return $this->variables;
  }

  /**
   * getValues
   * The values of the variables of the site of a context, by name, the empty ones left out (null, [], a text empty or
   * made of white spaces): the first provider with a value gives it.
   *
   * @param UrlContext $context
   *
   * @return array<string, mixed>
   */
  public function getValues(UrlContext $context): array
  {
    $key = $context->getKey();
    if (!isset($this->values[$key]))
    {
      $values = [];
      foreach ($this->providers as $provider)
      {
        foreach ($this->providerValues($provider, $context) as $name => $value)
        {
          // A text made of white spaces is empty: the next provider gives the value
          if (!isset($values[$name]) && null !== $value && [] !== $value && !(\is_string($value) && '' === trim($value)))
          {
            $values[$name] = $value;
          }
        }
      }
      $this->values[$key] = $values;
    }

    return $this->values[$key];
  }

  /**
   * getValue
   * The value of a variable of the site of a context, null when it is empty.
   *
   * @param UrlContext $context
   * @param string     $name    "site.name"
   *
   * @return mixed
   */
  public function getValue(UrlContext $context, string $name): mixed
  {
    return $this->getValues($context)[$name] ?? null;
  }

  /**
   * {@inheritDoc}
   */
  public function reset(): void
  {
    $this->values = [];
  }

  /**
   * providerVariables
   * The variables declared by a provider, none when it throws (logged).
   *
   * @param SiteVariableProviderInterface $provider
   *
   * @return list<Variable>
   */
  private function providerVariables(SiteVariableProviderInterface $provider): array
  {
    try
    {
      return $provider->getSiteVariables();
    }
    catch (\Throwable $exception)
    {
      $this->logger?->error('The site variable provider {provider} failed to declare its variables: {message}', [
        'provider' => $provider::class,
        'message' => $exception->getMessage(),
        'exception' => $exception,
      ]);

      return [];
    }
  }

  /**
   * providerValues
   * The values of a provider, none when it throws (logged).
   *
   * @param SiteVariableProviderInterface $provider
   * @param UrlContext                    $context
   *
   * @return array<string, mixed>
   */
  private function providerValues(SiteVariableProviderInterface $provider, UrlContext $context): array
  {
    try
    {
      return $provider->getSiteValues($context);
    }
    catch (\Throwable $exception)
    {
      $this->logger?->error('The site variable provider {provider} failed for the context {context}: {message}', [
        'provider' => $provider::class,
        'context' => $context->getKey(),
        'message' => $exception->getMessage(),
        'exception' => $exception,
      ]);

      return [];
    }
  }
}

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

namespace Austral\SeoBundle\Robots;

use Austral\HttpBundle\Services\HttpRequest;
use Austral\SeoBundle\Configuration\SeoConfiguration;
use Austral\SeoBundle\Controller\SitemapController;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Austral Robots Txt Builder.
 *
 * The content of /robots.txt:
 * - outside of the environment "prod" of the site (austral_http.env.current): "Disallow: /" for every robot;
 * - otherwise the groups of austral_seo.robots.rules ("User-agent: *" allowed without rule), the group of the robots of
 *   the AI of the profile austral_seo.robots.ai_profile (open: none, cited: the robots of training refused, closed:
 *   every robot of the AI refused), and the line "Sitemap".
 *
 * @template T of object
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class RobotsTxtBuilder
{
  public const string AI_PROFILE_OPEN = 'open';
  public const string AI_PROFILE_CITED = 'cited';
  public const string AI_PROFILE_CLOSED = 'closed';

  /**
   * Profiles of the robots of the AI.
   */
  public const array AI_PROFILES = [self::AI_PROFILE_OPEN, self::AI_PROFILE_CITED, self::AI_PROFILE_CLOSED];

  /**
   * Environment of the site whose robots.txt opens the site.
   */
  public const string ENV_PROD = 'prod';

  /**
   * Robots of the AI collecting pages to train the models.
   */
  public const array AI_TRAINING_ROBOTS = [
    'GPTBot',
    'ClaudeBot',
    'anthropic-ai',
    'Google-Extended',
    'Applebot-Extended',
    'CCBot',
    'Bytespider',
    'meta-externalagent',
    'cohere-training-data-crawler',
  ];

  /**
   * Robots of the AI reading pages to answer or to cite them (search, user request).
   */
  public const array AI_SEARCH_ROBOTS = [
    'OAI-SearchBot',
    'ChatGPT-User',
    'Claude-SearchBot',
    'Claude-User',
    'PerplexityBot',
    'Perplexity-User',
    'DuckAssistBot',
    'MistralAI-User',
  ];

  /**
   * RobotsTxtBuilder constructor
   *
   * @param HttpRequest<T>        $httpRequest      Environment of the site
   * @param SeoConfiguration      $seoConfiguration
   * @param UrlGeneratorInterface $router
   */
  public function __construct(
    private readonly HttpRequest $httpRequest,
    private readonly SeoConfiguration $seoConfiguration,
    private readonly UrlGeneratorInterface $router,
  ) {
  }

  /**
   * build
   * The content of robots.txt.
   *
   * @return string
   */
  public function build(): string
  {
    if (self::ENV_PROD !== $this->httpRequest->getDomainEnv())
    {
      return "User-agent: *\nDisallow: /\n";
    }
    $groups = [];
    $rules = $this->seoConfiguration->get('robots.rules', []);
    foreach (\is_array($rules) ? $rules : [] as $rule)
    {
      if (\is_array($rule))
      {
        $groups[] = $this->group((array) ($rule['user_agent'] ?? []), (array) ($rule['allow'] ?? []), (array) ($rule['disallow'] ?? []));
      }
    }
    if ([] === $groups)
    {
      $groups[] = $this->group(['*'], ['/'], []);
    }
    $aiRobots = match ($this->seoConfiguration->get('robots.ai_profile', self::AI_PROFILE_OPEN))
    {
      self::AI_PROFILE_CITED => self::AI_TRAINING_ROBOTS,
      self::AI_PROFILE_CLOSED => [...self::AI_TRAINING_ROBOTS, ...self::AI_SEARCH_ROBOTS],
      default => [],
    };
    if ([] !== $aiRobots)
    {
      $groups[] = $this->group($aiRobots, [], ['/']);
    }
    $groups[] = 'Sitemap: '.$this->router->generate(SitemapController::ROUTE_SITEMAP, [], UrlGeneratorInterface::ABSOLUTE_URL);

    return implode("\n\n", array_filter($groups, static fn (string $group): bool => '' !== $group))."\n";
  }

  /**
   * group
   * A group of rules: its User-agent lines, then its Allow and Disallow lines.
   *
   * @param array<array-key, mixed> $userAgents
   * @param array<array-key, mixed> $allow
   * @param array<array-key, mixed> $disallow
   *
   * @return string
   */
  private function group(array $userAgents, array $allow, array $disallow): string
  {
    $lines = [];
    foreach ($userAgents as $userAgent)
    {
      $lines[] = 'User-agent: '.$this->clean($userAgent);
    }
    if ([] === $lines)
    {
      return '';
    }
    foreach ($allow as $path)
    {
      $lines[] = 'Allow: '.$this->clean($path);
    }
    foreach ($disallow as $path)
    {
      $lines[] = 'Disallow: '.$this->clean($path);
    }

    return implode("\n", $lines);
  }

  /**
   * clean
   * A value of a line, without line break.
   *
   * @param mixed $value
   *
   * @return string
   */
  private function clean(mixed $value): string
  {
    return \is_scalar($value) ? trim((string) preg_replace('/[\r\n]+/', ' ', (string) $value)) : '';
  }
}

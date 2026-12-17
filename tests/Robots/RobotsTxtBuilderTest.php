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

namespace Austral\SeoBundle\Tests\Robots;

use Austral\HttpBundle\Configuration\HttpConfiguration;
use Austral\HttpBundle\Services\HttpRequest;
use Austral\SeoBundle\Configuration\SeoConfiguration;
use Austral\SeoBundle\Controller\RobotsController;
use Austral\SeoBundle\DependencyInjection\Configuration;
use Austral\SeoBundle\Robots\RobotsTxtBuilder;
use Austral\SeoBundle\Tests\Fixtures\TestRouter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\Routing\RequestContext;

/**
 * robots.txt: everything closed out of the production, else the rules of the configuration, the robots of the AI of
 * the profile, and the sitemap.
 */
#[CoversClass(RobotsTxtBuilder::class)]
#[CoversClass(RobotsController::class)]
final class RobotsTxtBuilderTest extends TestCase
{
  /**
   * @return iterable<string, array{string|null}>
   */
  public static function otherEnvironments(): iterable
  {
    yield 'preprod' => ['preprod'];
    yield 'dev' => ['dev'];
    yield 'none' => [null];
  }

  #[DataProvider('otherEnvironments')]
  public function testEverythingIsClosedOutOfTheProduction(?string $env): void
  {
    self::assertSame("User-agent: *\nDisallow: /\n", $this->builder([], $env)->build());
  }

  public function testEverythingIsOpenByDefault(): void
  {
    self::assertSame("User-agent: *\nAllow: /\n\nSitemap: https://www.site.test/sitemap.xml\n", $this->builder()->build());
  }

  public function testTheRulesOfTheConfiguration(): void
  {
    $builder = $this->builder(['robots' => ['rules' => [
      ['user_agent' => '*', 'allow' => ['/'], 'disallow' => ['/admin', '/search']],
      ['user_agent' => ['Googlebot', 'Bingbot'], 'disallow' => ['/private']],
    ]]]);

    self::assertSame(
      "User-agent: *\nAllow: /\nDisallow: /admin\nDisallow: /search\n\n"
      ."User-agent: Googlebot\nUser-agent: Bingbot\nDisallow: /private\n\n"
      ."Sitemap: https://www.site.test/sitemap.xml\n",
      $builder->build()
    );
  }

  /**
   * cited: the robots of the search and of the citations are allowed, the training is refused.
   */
  public function testTheProfileCited(): void
  {
    $robots = $this->builder(['robots' => ['ai_profile' => RobotsTxtBuilder::AI_PROFILE_CITED]])->build();

    foreach (RobotsTxtBuilder::AI_TRAINING_ROBOTS as $robot)
    {
      self::assertStringContainsString("User-agent: {$robot}\n", $robots);
    }
    foreach (RobotsTxtBuilder::AI_SEARCH_ROBOTS as $robot)
    {
      self::assertStringNotContainsString("User-agent: {$robot}\n", $robots);
    }
    self::assertStringContainsString("User-agent: cohere-training-data-crawler\nDisallow: /\n", $robots);
  }

  public function testTheProfileClosed(): void
  {
    $robots = $this->builder(['robots' => ['ai_profile' => RobotsTxtBuilder::AI_PROFILE_CLOSED]])->build();

    foreach ([...RobotsTxtBuilder::AI_TRAINING_ROBOTS, ...RobotsTxtBuilder::AI_SEARCH_ROBOTS] as $robot)
    {
      self::assertStringContainsString("User-agent: {$robot}\n", $robots);
    }
    self::assertStringStartsWith("User-agent: *\nAllow: /\n\n", $robots);
  }

  public function testTheProfileOpenAddsNothing(): void
  {
    $robots = $this->builder(['robots' => ['ai_profile' => RobotsTxtBuilder::AI_PROFILE_OPEN]])->build();

    self::assertStringNotContainsString('GPTBot', $robots);
  }

  public function testAnUnknownProfileIsRefused(): void
  {
    $this->expectException(InvalidConfigurationException::class);

    $this->builder(['robots' => ['ai_profile' => 'unknown']]);
  }

  /**
   * A value of the configuration cannot add a line.
   */
  public function testTheLineBreaksAreRemoved(): void
  {
    $robots = $this->builder(['robots' => ['rules' => [['user_agent' => "Bot\nDisallow: /", 'disallow' => ["/a\r\nAllow: /b"]]]]])->build();

    self::assertStringContainsString("User-agent: Bot Disallow: /\nDisallow: /a Allow: /b\n", $robots);
  }

  public function testTheResponseIsText(): void
  {
    $response = new RobotsController($this->builder())->robots();

    self::assertSame(200, $response->getStatusCode());
    self::assertSame('text/plain; charset=UTF-8', $response->headers->get('Content-Type'));
    self::assertStringEndsWith("Sitemap: https://www.site.test/sitemap.xml\n", (string) $response->getContent());
  }

  /**
   * @param array<string, mixed> $config
   *
   * @return RobotsTxtBuilder<object>
   */
  private function builder(array $config = [], ?string $env = RobotsTxtBuilder::ENV_PROD): RobotsTxtBuilder
  {
    $config = new Processor()->processConfiguration(new Configuration(), [$config]);
    $context = new RequestContext('', 'GET', 'www.site.test', 'https');

    return new RobotsTxtBuilder(new HttpRequest(new HttpConfiguration(['env' => ['current' => $env]])), new SeoConfiguration($config), TestRouter::create($context));
  }
}

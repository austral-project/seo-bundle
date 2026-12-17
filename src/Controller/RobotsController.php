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

namespace Austral\SeoBundle\Controller;

use Austral\SeoBundle\Robots\RobotsTxtBuilder;
use Symfony\Component\HttpFoundation\Response;

/**
 * Austral Robots Controller.
 *
 * Route austral_seo_robots (/robots.txt): the content built by RobotsTxtBuilder.
 *
 * @template T of object
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class RobotsController
{
  public const string ROUTE_ROBOTS = 'austral_seo_robots';

  /**
   * RobotsController constructor
   *
   * @param RobotsTxtBuilder<T> $robotsTxtBuilder
   */
  public function __construct(private readonly RobotsTxtBuilder $robotsTxtBuilder)
  {
  }

  /**
   * robots
   *
   * @return Response
   */
  public function robots(): Response
  {
    return new Response($this->robotsTxtBuilder->build(), Response::HTTP_OK, ['Content-Type' => 'text/plain; charset=UTF-8']);
  }
}

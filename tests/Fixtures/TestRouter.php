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

namespace Austral\SeoBundle\Tests\Fixtures;

use Symfony\Component\Routing\Loader\ClosureLoader;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Routing\Router;

/**
 * The router of the application of the tests: the routes of the pages of website-bundle, a route of the news, a route
 * with the language, and the routes of the bundle.
 */
final class TestRouter
{
  /**
   * create
   *
   * @param RequestContext|null $context
   *
   * @return Router
   */
  public static function create(?RequestContext $context = null): Router
  {
    $routes = new RouteCollection();
    $routes->add('austral_website_homepage', new Route('/'));
    $routes->add('austral_website_page', new Route('/{slug}', [], ['slug' => '.+']));
    $routes->add('test_news', new Route('/news/{slug}', [], ['slug' => '.+']));
    $routes->add('test_localized_page', new Route('/{_locale}/{slug}', [], ['slug' => '.+']));
    $routes->add('test_localized_homepage', new Route('/{_locale}/'));
    $routes->add('austral_seo_sitemap', new Route('/sitemap.xml'));
    $routes->add('austral_seo_sitemap_context', new Route('/sitemap-{context}-{page}.xml', [], ['context' => '[A-Za-z0-9_-]+', 'page' => '\d+']));
    $routes->add('austral_seo_robots', new Route('/robots.txt'));
    $routes->add('austral_seo_protection_unlock', new Route('/austral-seo/unlock', [], [], [], '', [], ['POST']));

    return new Router(new ClosureLoader(), static fn (): RouteCollection => $routes, [], $context ?? new RequestContext());
  }
}

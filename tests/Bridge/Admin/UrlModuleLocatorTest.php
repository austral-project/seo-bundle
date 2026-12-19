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

use Austral\AdminBundle\Module\ModuleFactory;
use Austral\AdminBundle\Module\ModuleRegistry;
use Austral\AdminBundle\Security\ModuleAccess;
use Austral\SeoBundle\Bridge\Admin\UrlModuleLocator;
use Austral\SeoBundle\Bridge\Admin\UrlParameterAdmin;
use Austral\SeoBundle\Tests\Fixtures\Admin\PageAdmin;
use Austral\SeoBundle\Tests\Fixtures\Entity\Page;
use Austral\SeoBundle\Tests\Fixtures\Entity\UrlParameter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * The admin module of the URLs, whatever its path: the first module of the entity of the URLs whose Admin is
 * UrlParameterAdmin (a subclass too), null without one.
 */
#[CoversClass(UrlModuleLocator::class)]
final class UrlModuleLocatorTest extends TestCase
{
  public function testTheModuleOfTheUrlsIsFoundByItsAdmin(): void
  {
    $locator = $this->locator([
      'pages' => ['key' => 'pages', 'path' => 'pages', 'entity' => Page::class, 'admin' => PageAdmin::class],
      // Another module of the entity of the URLs, with another Admin: not the module of the URLs
      'reports' => ['key' => 'reports', 'path' => 'reports', 'entity' => UrlParameter::class, 'admin' => PageAdmin::class],
      'site' => ['key' => 'site', 'path' => 'site', 'children' => ['site/links']],
      'site/links' => ['key' => 'links', 'path' => 'site/links', 'parent' => 'site', 'entity' => UrlParameter::class, 'admin' => UrlParameterAdmin::class],
    ]);

    self::assertSame('site/links', $locator->find()?->getPath());
  }

  public function testASubclassOfTheAdminOfTheUrlsIsFound(): void
  {
    $admin = $this->createStub(UrlParameterAdmin::class);
    $locator = $this->locator([
      'urls' => ['key' => 'urls', 'path' => 'urls', 'entity' => UrlParameter::class, 'admin' => $admin::class],
    ], [$admin::class => $admin]);

    self::assertSame('urls', $locator->find()?->getPath());
  }

  public function testNoModuleOfTheUrls(): void
  {
    $locator = $this->locator([
      'pages' => ['key' => 'pages', 'path' => 'pages', 'entity' => Page::class, 'admin' => PageAdmin::class],
      'reports' => ['key' => 'reports', 'path' => 'reports', 'entity' => UrlParameter::class, 'admin' => PageAdmin::class],
    ]);

    self::assertNull($locator->find());
    self::assertNull($this->locator([])->find());
  }

  /**
   * @param array<string, array<string, mixed>> $definitions
   * @param array<string, object>               $admins      Admins by id, the stubs of UrlParameterAdmin and PageAdmin by default
   */
  private function locator(array $definitions, array $admins = []): UrlModuleLocator
  {
    $admins += [UrlParameterAdmin::class => $this->createStub(UrlParameterAdmin::class), PageAdmin::class => new PageAdmin()];
    $registry = new ModuleRegistry($definitions);
    $factory = new ModuleFactory(
      $registry,
      new ModuleAccess($this->createStub(AuthorizationCheckerInterface::class), $registry),
      new ServiceLocator(array_map(static fn (object $admin): \Closure => static fn (): object => $admin, $admins)),
      new ServiceLocator([]),
      new ServiceLocator([]),
    );

    return new UrlModuleLocator($factory, $registry, UrlParameter::class);
  }
}

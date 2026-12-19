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

namespace Austral\SeoBundle\Tests\Bridge\Admin\Listener;

use Austral\AdminBundle\Event\ListAdminEvent;
use Austral\AdminBundle\Module\ModuleFactory;
use Austral\AdminBundle\Module\ModuleRegistry;
use Austral\AdminBundle\Routing\AdminUrlGenerator;
use Austral\AdminBundle\Security\ModuleAccess;
use Austral\ListBundle\Mapper\ListMapper;
use Austral\SeoBundle\Bridge\Admin\Listener\ListListener;
use Austral\SeoBundle\Bridge\Admin\UrlModuleLocator;
use Austral\SeoBundle\Bridge\Admin\UrlParameterAdmin;
use Austral\SeoBundle\Bridge\Admin\UrlParameterFields;
use Austral\SeoBundle\Tests\Fixtures\Admin\PageAdmin;
use Austral\SeoBundle\Tests\Fixtures\Entity\Page;
use Austral\SeoBundle\Tests\Fixtures\Entity\PasswordList;
use Austral\SeoBundle\Tests\Fixtures\Entity\UrlParameter;
use Austral\SeoBundle\Tests\Fixtures\SeoKit;
use Austral\SeoBundle\Tests\Fixtures\TestRouter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * The columns of the URLs in the list of the objects with a URL: the module of the URLs comes from UrlModuleLocator
 * (constructor: $urlModuleLocator), the status is changed only with the right to toggle in it.
 */
#[CoversClass(ListListener::class)]
final class ListListenerTest extends TestCase
{
  public function testTheStatusIsChangedWithTheRightOfTheModuleOfTheUrls(): void
  {
    $mapper = $this->configure(true, ['ROLE_PAGES', 'ROLE_SEO_URL', 'ROLE_SEO_URL_CHANGE']);

    self::assertTrue($mapper->has('urlStatus_default_en'));
    self::assertTrue($mapper->has('urlAccess'));
    self::assertIsCallable($mapper->get('urlStatus_default_en')->getOption('url'));
  }

  public function testTheStatusIsReadOnlyWithoutTheRightToToggle(): void
  {
    $mapper = $this->configure(true, ['ROLE_PAGES', 'ROLE_SEO_URL']);

    self::assertTrue($mapper->has('urlStatus_default_en'));
    self::assertNull($mapper->get('urlStatus_default_en')->getOption('url'));
  }

  /**
   * Without module of the URLs (UrlModuleLocator::find() null), the status is shown, read only.
   */
  public function testTheStatusIsReadOnlyWithoutTheModuleOfTheUrls(): void
  {
    $mapper = $this->configure(false, ['ROLE_PAGES', 'ROLE_SEO_URL', 'ROLE_SEO_URL_CHANGE']);

    self::assertTrue($mapper->has('urlStatus_default_en'));
    self::assertNull($mapper->get('urlStatus_default_en')->getOption('url'));
    $granted = $mapper->get('urlStatus_default_en')->getOption('granted');
    self::assertIsCallable($granted);
    self::assertFalse($granted(new Page('About')));
  }

  /**
   * The columns added by the listener to the list of the module "pages".
   *
   * @param bool         $withUrlModule false: no module of the URLs
   * @param list<string> $roles         Roles of the user
   */
  private function configure(bool $withUrlModule, array $roles): ListMapper
  {
    $kit = new SeoKit();
    $definitions = [
      'pages' => ['key' => 'pages', 'path' => 'pages', 'entity' => Page::class, 'admin' => PageAdmin::class],
    ];
    if ($withUrlModule)
    {
      $definitions['seo'] = ['key' => 'seo', 'path' => 'seo', 'children' => ['seo/url']];
      $definitions['seo/url'] = ['key' => 'url', 'path' => 'seo/url', 'parent' => 'seo', 'entity' => UrlParameter::class, 'admin' => UrlParameterAdmin::class, 'entity_manager' => 'test.entity_manager.url_parameter'];
    }
    $authorizationChecker = $this->createStub(AuthorizationCheckerInterface::class);
    $authorizationChecker->method('isGranted')->willReturnCallback(static fn (mixed $role): bool => \in_array($role, $roles, true));
    $registry = new ModuleRegistry($definitions);
    $factory = new ModuleFactory(
      $registry,
      new ModuleAccess($authorizationChecker, $registry),
      new ServiceLocator([UrlParameterAdmin::class => fn (): UrlParameterAdmin => $this->createStub(UrlParameterAdmin::class), PageAdmin::class => static fn (): PageAdmin => new PageAdmin()]),
      new ServiceLocator(['test.entity_manager.url_parameter' => static fn (): object => $kit->urlParameters]),
      new ServiceLocator([]),
    );
    $adminUrls = new AdminUrlGenerator(TestRouter::create());
    $listener = new ListListener(
      $kit->registry,
      $kit->index,
      $kit->contextProvider,
      $kit->urlParameters,
      new UrlParameterFields($kit->configuration, $kit->contextProvider, $authorizationChecker, PasswordList::class),
      new UrlModuleLocator($factory, $registry, UrlParameter::class),
      $adminUrls,
    );
    $mapper = new ListMapper('pages');

    $listener->listConfigure(new ListAdminEvent($factory->create('pages'), new Request(), $mapper, $adminUrls, 20));

    return $mapper;
  }
}

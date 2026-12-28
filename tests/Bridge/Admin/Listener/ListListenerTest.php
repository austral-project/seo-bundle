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
use Austral\AdminBundle\Module\ContentLanguages;
use Austral\AdminBundle\Module\ModuleFactory;
use Austral\AdminBundle\Module\ModuleRegistry;
use Austral\AdminBundle\Page\LanguagesColumn;
use Austral\AdminBundle\Routing\AdminUrlGenerator;
use Austral\AdminBundle\Security\ModuleAccess;
use Austral\Contracts\Enum\PublicationStatus;
use Austral\ListBundle\Column\ChoicesColumn;
use Austral\ListBundle\Mapper\ListMapper;
use Austral\SeoBundle\Bridge\Admin\AdminUrlContexts;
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
 * (constructor: $urlModuleLocator), the status is changed only with the right to toggle in it. With the column of the
 * languages of admin-bundle, the status of each language is given to it, in place of the columns by context.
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

  public function testTheColumnOfTheLanguagesTakesThePlaceOfTheColumnsOfTheStatus(): void
  {
    $kit = new SeoKit(['languages' => ['en', 'fr']]);
    $languages = new LanguagesColumn('austral_languages', ['languages' => ['en', 'fr'], 'current_language' => 'en']);

    $mapper = $this->configure(true, ['ROLE_PAGES', 'ROLE_SEO_URL', 'ROLE_SEO_URL_CHANGE'], $kit, $languages);

    self::assertSame(['austral_languages', 'urlAccess'], array_keys($mapper->getColumns()), 'No column by context, the protection kept.');
    foreach (['en', 'fr'] as $language)
    {
      self::assertInstanceOf(ChoicesColumn::class, $languages->getStatus($language), "The status in {$language}.");
      self::assertIsCallable($languages->getStatus($language)->getOption('url'), 'Changed with the right of the module of the URLs.');
    }
  }

  public function testTheStatusOfEachLanguageIsTheStatusOfItsUrl(): void
  {
    $kit = new SeoKit(['languages' => ['en', 'fr']]);
    $page = $kit->page('About');
    $kit->save();
    $french = $kit->url($page, $kit->context('fr'));
    self::assertInstanceOf(UrlParameter::class, $french);
    $french->setStatus(PublicationStatus::Draft);
    $kit->save();
    $languages = new LanguagesColumn('austral_languages', ['languages' => ['en', 'fr'], 'current_language' => 'en']);
    $this->configure(true, ['ROLE_PAGES', 'ROLE_SEO_URL'], $kit, $languages);
    $page = $kit->doctrine->find(Page::class, $page->getId());
    self::assertInstanceOf(Page::class, $page);

    $vars = $languages->buildVars($page, null, 'cell');

    [$english, $frenchVars] = $vars['languages'];
    self::assertSame(PublicationStatus::Draft->value, $frenchVars['status']['current'], 'The status of the French URL.');
    self::assertNotSame(PublicationStatus::Draft->value, $english['status']['current']);
    self::assertFalse($frenchVars['status']['granted'], 'Read only without the right to toggle.');
  }

  public function testWithoutTheColumnOfTheLanguagesAColumnByContext(): void
  {
    $mapper = $this->configure(true, ['ROLE_PAGES', 'ROLE_SEO_URL'], new SeoKit(['languages' => ['en', 'fr']]));

    self::assertSame(['urlStatus_default_en', 'urlStatus_default_fr', 'urlAccess'], array_keys($mapper->getColumns()), 'Without the column of the languages (an entity not translated, one language of the content).');
  }

  /**
   * The columns added by the listener to the list of the module "pages".
   *
   * @param bool                 $withUrlModule false: no module of the URLs
   * @param list<string>         $roles         Roles of the user
   * @param SeoKit|null          $kit           A kit with one language by default
   * @param LanguagesColumn|null $languages     The column of the languages given by the admin to the event
   */
  private function configure(bool $withUrlModule, array $roles, ?SeoKit $kit = null, ?LanguagesColumn $languages = null): ListMapper
  {
    $kit ??= new SeoKit();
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
      new AdminUrlContexts($kit->contextProvider, new ContentLanguages()),
    );
    $mapper = new ListMapper('pages');

    $listener->listConfigure(new ListAdminEvent($factory->create('pages'), new Request(), $mapper, $adminUrls, 20, $languages));

    return $mapper;
  }
}

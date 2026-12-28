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

namespace Austral\SeoBundle\Tests\Fixtures\Admin;

use Austral\AdminBundle\AustralAdminBundle;
use Austral\CacheBundle\AustralCacheBundle;
use Austral\DesignBundle\AustralDesignBundle;
use Austral\EntityBundle\AustralEntityBundle;
use Austral\EntityBundle\EntityManager\EntityManager;
use Austral\EntityFileBundle\AustralEntityFileBundle;
use Austral\EntityTranslateBundle\AustralEntityTranslateBundle;
use Austral\FilterBundle\AustralFilterBundle;
use Austral\FormBundle\AustralFormBundle;
use Austral\HttpBundle\AustralHttpBundle;
use Austral\ListBundle\AustralListBundle;
use Austral\SecurityBundle\AustralSecurityBundle;
use Austral\SecurityBundle\Entity\Interfaces\GroupInterface;
use Austral\SecurityBundle\Entity\Interfaces\RoleInterface;
use Austral\SecurityBundle\Entity\Interfaces\UserInterface;
use Austral\SeoBundle\AustralSeoBundle;
use Austral\SeoBundle\Context\SingleSiteUrlContextProvider;
use Austral\SeoBundle\Context\UrlContextProviderInterface;
use Austral\SeoBundle\Context\UrlContextScopeInterface;
use Austral\SeoBundle\Tests\Fixtures\Admin\Entity\Group;
use Austral\SeoBundle\Tests\Fixtures\Admin\Entity\Role;
use Austral\SeoBundle\Tests\Fixtures\Admin\Entity\User;
use Austral\SeoBundle\Tests\Fixtures\Entity\JsonLdMapping;
use Austral\SeoBundle\Tests\Fixtures\Entity\JsonLdMappingObject;
use Austral\SeoBundle\Tests\Fixtures\Entity\JsonLdMappingTranslate;
use Austral\SeoBundle\Tests\Fixtures\Entity\News;
use Austral\SeoBundle\Tests\Fixtures\Entity\Page;
use Austral\SeoBundle\Tests\Fixtures\Entity\Password;
use Austral\SeoBundle\Tests\Fixtures\Entity\PasswordList;
use Austral\SeoBundle\Tests\Fixtures\Entity\Redirection;
use Austral\SeoBundle\Tests\Fixtures\Entity\UrlParameter;
use Austral\ToolsBundle\AustralToolsBundle;
use Composer\InstalledVersions;
use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Psr\Log\LogLevel;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\HttpKernel\Log\Logger;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\UX\TwigComponent\TwigComponentBundle;

/**
 * Application of the functional tests of the bridge with admin-bundle: the admin on SQLite, with the modules of
 * seo-bundle and the test modules "pages" and "news" (objects with a URL, "news" after seo in the navigation); the
 * routes of the pages of the site, of the news and of seo-bundle. entity-translate-bundle, a dependency of seo-bundle,
 * translates the fixed texts of the structured data (JsonLdMapping / JsonLdMappingTranslate, the pages chosen:
 * JsonLdMappingObject).
 */
final class AdminKernel extends Kernel
{
  use MicroKernelTrait;

  /**
   * AdminKernel constructor
   *
   * @param string       $environment
   * @param bool         $debug
   * @param bool         $withUrlModule false: the module of the URLs is disabled by the application
   * @param list<string> $languages     Languages of the URLs (a context by language)
   * @param list<string> $domains       Identifiers of the domains of the site (AdminUrlContextProvider), none by default
   */
  public function __construct(string $environment, bool $debug, private readonly bool $withUrlModule = true, private readonly array $languages = ['en'], private readonly array $domains = [])
  {
    parent::__construct($environment, $debug);
  }

  /**
   * {@inheritDoc}
   */
  public function registerBundles(): iterable
  {
    yield new FrameworkBundle();
    yield new SecurityBundle();
    yield new TwigBundle();
    yield new TwigComponentBundle();
    yield new DoctrineBundle();
    yield new AustralToolsBundle();
    yield new AustralEntityBundle();
    yield new AustralEntityFileBundle();
    yield new AustralEntityTranslateBundle();
    yield new AustralHttpBundle();
    yield new AustralCacheBundle();
    yield new AustralSeoBundle();
    yield new AustralFormBundle();
    yield new AustralListBundle();
    yield new AustralFilterBundle();
    yield new AustralSecurityBundle();
    // The templates of the admin are drawn with the components and the themes of design-bundle
    yield new AustralDesignBundle();
    yield new AustralAdminBundle();
  }

  /**
   * {@inheritDoc}
   */
  public function getProjectDir(): string
  {
    return \dirname(__DIR__, 3);
  }

  /**
   * {@inheritDoc}
   */
  public function getCacheDir(): string
  {
    return sys_get_temp_dir().'/austral-seo-admin-tests/cache'.($this->withUrlModule ? '' : '-without-url-module').(['en'] === $this->languages ? '' : '-'.implode('-', $this->languages)).([] === $this->domains ? '' : '-domains-'.implode('-', $this->domains));
  }

  /**
   * {@inheritDoc}
   */
  public function getLogDir(): string
  {
    return sys_get_temp_dir().'/austral-seo-admin-tests/logs';
  }

  /**
   * getDatabasePath
   *
   * @return string
   */
  public function getDatabasePath(): string
  {
    return \dirname($this->getCacheDir()).'/test.sqlite';
  }

  /**
   * {@inheritDoc}
   */
  protected function configureContainer(ContainerBuilder $container, LoaderInterface $loader): void
  {
    $loader->load(function (ContainerBuilder $container): void {
      $container->setParameter('austral.entity.url_parameter.class', UrlParameter::class);
      $container->setParameter('austral.entity.redirection.class', Redirection::class);
      $container->setParameter('austral.entity.password_list.class', PasswordList::class);
      $container->setParameter('austral.entity.password.class', Password::class);
      $container->setParameter('austral.entity.json_ld_mapping.class', JsonLdMapping::class);
      $container->setParameter('austral.entity.json_ld_mapping_translate.class', JsonLdMappingTranslate::class);
      $container->setParameter('austral.entity.json_ld_mapping_object.class', JsonLdMappingObject::class);
      $container->loadFromExtension('framework', [
        'secret' => 'test',
        'test' => true,
        'http_method_override' => false,
        'handle_all_throwables' => true,
        'php_errors' => ['log' => true],
        'session' => ['storage_factory_id' => 'session.storage.factory.mock_file'],
        'csrf_protection' => true,
        'form' => true,
        'validation' => ['email_validation_mode' => 'html5'],
        // The translations of the bundle, and those of the test application (the names of its modules)
        'translator' => ['default_path' => '%kernel.project_dir%/translations', 'paths' => [__DIR__.'/translations'], 'fallbacks' => ['en']],
        'default_locale' => 'en',
        'property_access' => true,
        'router' => ['utf8' => true],
        // asset() of the layout of the admin and of the tiles: symfony/asset comes with admin-bundle
        'assets' => true,
      ]);
      $container->loadFromExtension('twig', ['strict_variables' => true]);
      $container->loadFromExtension('twig_component', ['anonymous_template_directory' => 'components/']);
      $container->loadFromExtension('doctrine', [
        'dbal' => ['driver' => 'pdo_sqlite', 'path' => $this->getDatabasePath()],
        'orm' => self::nativeLazyObjects() + [
          'mappings' => [
            'Admin' => ['type' => 'attribute', 'dir' => __DIR__.'/Entity', 'prefix' => 'Austral\SeoBundle\Tests\Fixtures\Admin\Entity', 'is_bundle' => false],
            'Seo' => ['type' => 'attribute', 'dir' => \dirname(__DIR__).'/Entity', 'prefix' => 'Austral\SeoBundle\Tests\Fixtures\Entity', 'is_bundle' => false],
          ],
          'resolve_target_entities' => [UserInterface::class => User::class, RoleInterface::class => Role::class, GroupInterface::class => Group::class],
        ],
      ]);
      $container->loadFromExtension('austral_http', ['env' => ['list' => ['prod', 'preprod']]]);
      $container->loadFromExtension('austral_cache', ['enabled' => false]);
      $container->loadFromExtension('austral_seo', ['languages' => $this->languages, 'redirection' => ['allowed_domains' => ['www.partner.test']]]);
      $container->loadFromExtension('austral_security', [
        'entities' => ['user' => User::class, 'role' => Role::class, 'group' => Group::class],
      ]);
      $container->loadFromExtension('security', [
        'role_hierarchy' => ['ROLE_ROOT' => ['ROLE_ADMIN_ACCESS', 'ROLE_USER_ACCESS']],
        'password_hashers' => [UserInterface::class => 'plaintext'],
        'providers' => ['austral_security_user' => ['id' => 'austral.security.user_provider']],
        'firewalls' => [
          'austral_admin' => [
            'pattern' => '^%austral_admin.path%',
            'lazy' => true,
            'provider' => 'austral_security_user',
            'user_checker' => 'austral.security.user_checker',
            'form_login' => [
              'login_path' => 'austral_admin_security_login',
              'check_path' => 'austral_admin_security_login',
              'default_target_path' => 'austral_admin_index',
              'enable_csrf' => true,
            ],
            'logout' => ['path' => 'austral_admin_security_logout', 'target' => 'austral_admin_security_login'],
          ],
        ],
        'access_control' => [
          ['path' => '^%austral_admin.path%/(login|logout|password)', 'roles' => 'PUBLIC_ACCESS'],
          ['path' => '^%austral_admin.path%', 'roles' => 'ROLE_ADMIN_ACCESS'],
        ],
      ]);
      $container->loadFromExtension('austral_admin', [
        // Build of the project (austral_admin_styles() / austral_admin_scripts()): a fixture
        'build' => __DIR__.'/build/entrypoints.json',
        'modules' => [
          'seo' => ['children' => ['url' => ['enabled' => $this->withUrlModule]]],
          'pages' => [
            'name' => 'Pages',
            'class' => PageAdmin::class,
            'entity_manager' => 'test.entity_manager.page',
          ],
          // After seo in the navigation (position 520): the order of the classes of the page "SEO optimization"
          'news' => [
            'name' => 'News module',
            'class' => NewsAdmin::class,
            'entity_manager' => 'test.entity_manager.news',
            'navigation' => ['position' => 600],
          ],
        ],
      ]);

      // The critical errors only (a 500, not the expected 403 / 404) on the output of the tests
      $container->register('logger', Logger::class)->setArguments([LogLevel::CRITICAL, 'php://stderr']);
      $container->register('test.entity_manager.page', EntityManager::class)
        ->setArguments([new Reference('doctrine.orm.entity_manager'), new Reference('event_dispatcher'), Page::class])
        ->setPublic(true);
      $container->register(PageAdmin::class, PageAdmin::class)->addTag('austral.admin');
      $container->register('test.entity_manager.news', EntityManager::class)
        ->setArguments([new Reference('doctrine.orm.entity_manager'), new Reference('event_dispatcher'), News::class])
        ->setPublic(true);
      $container->register(NewsAdmin::class, NewsAdmin::class)->addTag('austral.admin');
      // The provider of the contexts replaced, as a multi-domain bundle does
      $container->register(AdminUrlContextProvider::class, AdminUrlContextProvider::class)
        ->setArgument('$singleSiteUrlContextProvider', new Reference(SingleSiteUrlContextProvider::class))
        ->setArgument('$domains', $this->domains);
      $container->setAlias(UrlContextProviderInterface::class, AdminUrlContextProvider::class);
      // The contexts seen by the user in the admin, chosen by the test
      $container->register(UrlContextScope::class, UrlContextScope::class)->addTag(UrlContextScopeInterface::TAG);
    });
  }

  /**
   * Native lazy objects: an option of DoctrineBundle 2.x, always on (option deprecated) from 3.1.
   *
   * @return array<string, bool>
   */
  private static function nativeLazyObjects(): array
  {
    $version = InstalledVersions::getVersion('doctrine/doctrine-bundle') ?? '0';

    return version_compare($version, '3.1', '>=') ? [] : ['enable_native_lazy_objects' => true];
  }

  /**
   * The admin, the routes of seo-bundle, the news (route of their mapping) and the pages of the site (website-bundle in
   * an application).
   *
   * @param RoutingConfigurator $routes
   *
   * @return void
   */
  protected function configureRoutes(RoutingConfigurator $routes): void
  {
    $routes->import('.', 'austral_admin');
    $routes->import(\dirname(__DIR__, 3).'/config/routes.yaml');
    $routes->add('test_news', '/news/{slug}')->requirements(['slug' => '.+'])->controller([self::class, 'page']);
    $routes->add('austral_website_homepage', '/')->controller([self::class, 'page']);
    $routes->add('austral_website_page', '/{slug}')->requirements(['slug' => '.+'])->controller([self::class, 'page']);
  }

  /**
   * The page of the site (a controller of website-bundle in an application).
   *
   * @return Response
   */
  public static function page(): Response
  {
    return new Response('page');
  }
}

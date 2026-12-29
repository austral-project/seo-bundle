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

namespace Austral\SeoBundle\Tests\DependencyInjection;

use Austral\AdminBundle\DependencyInjection\AustralAdminExtension;
use Austral\AdminBundle\Module\ContentLanguages;
use Austral\AdminBundle\Module\ModuleFactory;
use Austral\AdminBundle\Module\ModuleRegistry;
use Austral\AdminBundle\Routing\AdminUrlGenerator;
use Austral\AdminBundle\Security\CsrfGuard;
use Austral\AdminBundle\Security\RoleTree;
use Austral\CacheBundle\AustralCacheBundle;
use Austral\CacheBundle\DependencyInjection\AustralCacheExtension;
use Austral\Contracts\Link\LinkResolverInterface;
use Austral\ElasticSearchBundle\Configuration\ElasticSearchConfiguration;
use Austral\ElasticSearchBundle\Services\ElasticSearch;
use Austral\EntityBundle\Event\EntityManagerEvent;
use Austral\EntityBundle\Event\EntityMappingEvent;
use Austral\EntityBundle\Mapping\Mapping;
use Austral\EntityFileBundle\File\Link\Generator;
use Austral\FormBundle\Handler\FormHandler;
use Austral\FormBundle\Mapper\FormMapperFactory;
use Austral\HttpBundle\Configuration\HttpConfiguration;
use Austral\HttpBundle\Services\HttpRequest;
use Austral\SeoBundle\AustralSeoBundle;
use Austral\SeoBundle\Bridge\Admin\AdminUrlContexts;
use Austral\SeoBundle\Bridge\Admin\JsonLdCustomizeAdmin;
use Austral\SeoBundle\Bridge\Admin\JsonLdDefaults;
use Austral\SeoBundle\Bridge\Admin\JsonLdMappingAdmin;
use Austral\SeoBundle\Bridge\Admin\JsonLdMappingFields;
use Austral\SeoBundle\Bridge\Admin\JsonLdMappingInspector;
use Austral\SeoBundle\Bridge\Admin\JsonLdModuleLocator;
use Austral\SeoBundle\Bridge\Admin\JsonLdObjectLink;
use Austral\SeoBundle\Bridge\Admin\Listener\DashboardListener;
use Austral\SeoBundle\Bridge\Admin\Listener\FormListener;
use Austral\SeoBundle\Bridge\Admin\Listener\JsonLdListListener;
use Austral\SeoBundle\Bridge\Admin\Listener\ListListener;
use Austral\SeoBundle\Bridge\Admin\PasswordListAdmin;
use Austral\SeoBundle\Bridge\Admin\QuickEdit\UrlQuickEditObjectProvider;
use Austral\SeoBundle\Bridge\Admin\RedirectionAdmin;
use Austral\SeoBundle\Bridge\Admin\SeoOptimizationAdmin;
use Austral\SeoBundle\Bridge\Admin\SeoOptimizationForm;
use Austral\SeoBundle\Bridge\Admin\Twig\GooglePreviewExtension;
use Austral\SeoBundle\Bridge\Admin\UrlModuleLocator;
use Austral\SeoBundle\Bridge\Admin\UrlParameterAdmin;
use Austral\SeoBundle\Bridge\Admin\UrlParameterFields;
use Austral\SeoBundle\Bridge\Admin\UrlTree;
use Austral\SeoBundle\Bridge\ElasticSearch\ElasticSearchListener;
use Austral\SeoBundle\Bridge\ElasticSearch\ElasticSearchUrlListener;
use Austral\SeoBundle\Bridge\EntityFile\FileAccessVoter;
use Austral\SeoBundle\Command\GenerateCommand;
use Austral\SeoBundle\Configuration\SeoConfiguration;
use Austral\SeoBundle\Context\SingleSiteUrlContextProvider;
use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Context\UrlContextProviderInterface;
use Austral\SeoBundle\Controller\ProtectionController;
use Austral\SeoBundle\Controller\RobotsController;
use Austral\SeoBundle\Controller\SitemapController;
use Austral\SeoBundle\DependencyInjection\AustralSeoExtension;
use Austral\SeoBundle\Entity\Interfaces\JsonLdMappingInterface;
use Austral\SeoBundle\Entity\Interfaces\JsonLdMappingObjectInterface;
use Austral\SeoBundle\Entity\Interfaces\JsonLdMappingTranslateInterface;
use Austral\SeoBundle\Entity\Interfaces\PasswordInterface;
use Austral\SeoBundle\Entity\Interfaces\PasswordListInterface;
use Austral\SeoBundle\Entity\Interfaces\RedirectionInterface;
use Austral\SeoBundle\Entity\Interfaces\UrlParameterInterface;
use Austral\SeoBundle\EntityManager\JsonLdMappingEntityManager;
use Austral\SeoBundle\EntityManager\PasswordListEntityManager;
use Austral\SeoBundle\EntityManager\RedirectionEntityManager;
use Austral\SeoBundle\EntityManager\UrlParameterEntityManager;
use Austral\SeoBundle\Generator\PathAllocator;
use Austral\SeoBundle\Generator\RedirectionGenerator;
use Austral\SeoBundle\Generator\UrlParameterGenerator;
use Austral\SeoBundle\Index\UrlIndex;
use Austral\SeoBundle\JsonLd\Catalog\JsonLdTypeInterface;
use Austral\SeoBundle\JsonLd\Catalog\JsonLdTypeRegistry;
use Austral\SeoBundle\JsonLd\JsonLdCollector;
use Austral\SeoBundle\JsonLd\JsonLdProviderInterface;
use Austral\SeoBundle\JsonLd\Mapping\ItemListLoader;
use Austral\SeoBundle\JsonLd\Mapping\ItemListResolverInterface;
use Austral\SeoBundle\JsonLd\Mapping\JsonLdItemList;
use Austral\SeoBundle\JsonLd\Mapping\JsonLdNodeBuilder;
use Austral\SeoBundle\JsonLd\Mapping\MappingResolver;
use Austral\SeoBundle\JsonLd\Provider\MappedJsonLdProvider;
use Austral\SeoBundle\JsonLd\Type;
use Austral\SeoBundle\JsonLd\Variable\ObjectVariableDiscoverer;
use Austral\SeoBundle\JsonLd\Variable\SeoSiteVariableProvider;
use Austral\SeoBundle\JsonLd\Variable\SiteVariableProviderInterface;
use Austral\SeoBundle\JsonLd\Variable\SiteVariables;
use Austral\SeoBundle\JsonLd\Variable\TemplateParser;
use Austral\SeoBundle\JsonLd\Variable\VariableCatalog;
use Austral\SeoBundle\JsonLd\Variable\VariableResolver;
use Austral\SeoBundle\Listener\DoctrineListener;
use Austral\SeoBundle\Listener\EntityManagerListener;
use Austral\SeoBundle\Listener\EntityMappingListener;
use Austral\SeoBundle\Listener\ProtectionListener;
use Austral\SeoBundle\Mapping\UrlObjectRegistry;
use Austral\SeoBundle\Protection\ProtectionChecker;
use Austral\SeoBundle\Robots\RobotsTxtBuilder;
use Austral\SeoBundle\Routing\LinkResolver;
use Austral\SeoBundle\Routing\UrlGenerator;
use Austral\SeoBundle\Routing\UrlResolver;
use Austral\SeoBundle\Seo\SeoMetadata;
use Austral\SeoBundle\Seo\SocialProfiles;
use Austral\SeoBundle\Sitemap\SitemapBuilder;
use Austral\SeoBundle\Tests\Fixtures\Entity\JsonLdMapping;
use Austral\SeoBundle\Tests\Fixtures\Entity\JsonLdMappingObject;
use Austral\SeoBundle\Tests\Fixtures\Entity\JsonLdMappingTranslate;
use Austral\SeoBundle\Tests\Fixtures\Entity\Password;
use Austral\SeoBundle\Tests\Fixtures\Entity\PasswordList;
use Austral\SeoBundle\Tests\Fixtures\Entity\Redirection;
use Austral\SeoBundle\Tests\Fixtures\Entity\UrlParameter;
use Austral\SeoBundle\Tests\Fixtures\JsonLdKit;
use Austral\SeoBundle\Tests\Fixtures\TestItemListResolver;
use Austral\SeoBundle\Tests\Fixtures\TestJsonLdProvider;
use Austral\SeoBundle\Tests\Fixtures\TestSiteVariableProvider;
use Austral\SeoBundle\Twig\Components\SeoHead\SeoHead;
use Austral\SeoBundle\Twig\SeoExtension;
use Austral\SeoBundle\Validator\AllowedDomainValidator;
use Austral\SeoBundle\Validator\KnownVariablesValidator;
use Austral\ToolsBundle\Services\Debug;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Events;
use Doctrine\ORM\Tools\ResolveTargetEntityListener;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\DependencyInjection\FrameworkExtension;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Form\FormFactory;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Translation\Translator;
use Symfony\Contracts\Cache\TagAwareCacheInterface;
use Twig\Environment;

/**
 * The services are defined explicitly: a missing or misnamed argument only shows up when the container is compiled or
 * the service is created. This test loads the extension (with cache-bundle, a dependency of the bundle), compiles the
 * container and creates every service of the bundle (the 35 types of the catalog of the JSON-LD among them), without
 * bridge and with the bridges of admin-bundle, elastic-search-bundle and entity-file-bundle.
 */
#[CoversClass(AustralSeoExtension::class)]
#[CoversClass(AustralSeoBundle::class)]
final class ContainerTest extends TestCase
{
  private const string ADMIN_BUNDLE = 'Austral\\AdminBundle\\AustralAdminBundle';

  private const string ELASTIC_SEARCH_BUNDLE = 'Austral\\ElasticSearchBundle\\AustralElasticSearchBundle';

  private const string ENTITY_FILE_BUNDLE = 'Austral\\EntityFileBundle\\AustralEntityFileBundle';

  private const string RESOLVE_TARGET_ENTITY = 'doctrine.orm.listeners.resolve_target_entity';

  /**
   * Services of the application and of the other bundles, set after the compilation.
   */
  private const array SYNTHETIC_SERVICES = [
    'austral.entity.mapping' => Mapping::class,
    'doctrine.orm.entity_manager' => EntityManagerInterface::class,
    'router' => RouterInterface::class,
    'twig' => Environment::class,
  ];

  /**
   * Services of admin-bundle used by the bridge (the column of the statuses of the URLs, the CSRF token of the structured
   * data by default), set after the compilation.
   */
  private const array ADMIN_SERVICES = [
    'austral.admin.module_factory' => ModuleFactory::class,
    'austral.admin.module_registry' => ModuleRegistry::class,
    'austral.admin.url_generator' => AdminUrlGenerator::class,
    RoleTree::class => RoleTree::class,
    ContentLanguages::class => ContentLanguages::class,
    CsrfGuard::class => CsrfGuard::class,
    FormMapperFactory::class => FormMapperFactory::class,
    FormHandler::class => FormHandler::class,
    'form.factory' => FormFactory::class,
    'translator' => Translator::class,
  ];

  /**
   * Public aliases: the supported way to get a service from the container.
   */
  private const array PUBLIC_ALIASES = [
    'austral.entity_manager.json_ld_mapping' => JsonLdMappingEntityManager::class,
    'austral.entity_manager.password_list' => PasswordListEntityManager::class,
    'austral.entity_manager.redirection' => RedirectionEntityManager::class,
    'austral.entity_manager.url_parameter' => UrlParameterEntityManager::class,
    'austral.seo.config' => SeoConfiguration::class,
    'austral.seo.json_ld_item_list' => JsonLdItemList::class,
    'austral.seo.metadata' => SeoMetadata::class,
    'austral.seo.url_generator' => UrlGenerator::class,
    'austral.seo.url_resolver' => UrlResolver::class,
  ];

  /**
   * Private aliases of the interfaces: a multi-domain bundle replaces the provider of the contexts.
   */
  private const array PRIVATE_ALIASES = [
    LinkResolverInterface::class => LinkResolver::class,
    UrlContextProviderInterface::class => SingleSiteUrlContextProvider::class,
  ];

  /**
   * The controllers, read by the controller resolver from the container.
   */
  private const array PUBLIC_SERVICES = [
    ProtectionController::class,
    RobotsController::class,
    SitemapController::class,
  ];

  /**
   * @return iterable<string, array{class-string, list<class-string>}>
   */
  public static function serviceIds(): iterable
  {
    foreach (self::bridges() as $name => $bundles)
    {
      foreach (self::bundleServices($bundles) as $class)
      {
        yield "{$name}: {$class}" => [$class, $bundles];
      }
    }
  }

  /**
   * @param class-string       $class
   * @param list<class-string> $bundles
   */
  #[DataProvider('serviceIds')]
  public function testEveryServiceCanBeCreated(string $class, array $bundles): void
  {
    self::assertInstanceOf($class, $this->compiledContainer(bundles: $bundles)->get($class));
  }

  public function testTheBundleDefinesNoOtherService(): void
  {
    foreach (self::bridges() as $name => $bundles)
    {
      $ids = [];
      foreach (self::loadExtension(bundles: $bundles)->getDefinitions() as $id => $definition)
      {
        if (str_starts_with($id, 'Austral\\SeoBundle\\'))
        {
          $ids[] = $id;
        }
      }
      sort($ids);

      $expected = self::bundleServices($bundles);
      sort($expected);

      self::assertSame($expected, $ids, $name);
    }
  }

  public function testTheBridgesAreLoadedOnlyWithTheirBundle(): void
  {
    $container = self::loadExtension();

    self::assertFalse($container->hasDefinition(UrlParameterAdmin::class));
    self::assertFalse($container->hasDefinition(ElasticSearchListener::class));
    self::assertFalse($container->hasDefinition(FileAccessVoter::class));

    $container = self::loadExtension(bundles: [self::ADMIN_BUNDLE, self::ELASTIC_SEARCH_BUNDLE, self::ENTITY_FILE_BUNDLE]);
    foreach ([UrlParameterAdmin::class, RedirectionAdmin::class, PasswordListAdmin::class, JsonLdMappingAdmin::class, JsonLdCustomizeAdmin::class] as $admin)
    {
      self::assertTrue($container->getDefinition($admin)->hasTag('austral.admin'), $admin);
    }
    self::assertSame([
      ['event' => 'austral.admin.form.configure', 'method' => 'formConfigure'],
      ['event' => 'austral.admin.form.quick_configure', 'method' => 'formQuickConfigure'],
      ['event' => 'austral.admin.form.save_before', 'method' => 'formSaveBefore'],
    ], $container->getDefinition(FormListener::class)->getTag('kernel.event_listener'));
    self::assertSame([[]], $container->getDefinition(UrlQuickEditObjectProvider::class)->getTag('austral.admin.quick_edit_object'));
    self::assertSame([
      ['event' => 'austral.admin.list.configure', 'method' => 'listConfigure'],
      ['event' => 'austral.admin.filter.configure', 'method' => 'filterConfigure'],
    ], $container->getDefinition(ListListener::class)->getTag('kernel.event_listener'));
    self::assertSame(
      [['event' => 'austral.admin.dashboard', 'method' => 'dashboard']],
      $container->getDefinition(DashboardListener::class)->getTag('kernel.event_listener')
    );
    self::assertSame(UrlModuleLocator::class, (string) $container->getDefinition(DashboardListener::class)->getArgument('$urlModuleLocator'), 'The tiles link to the module of the URLs.');
    self::assertSame(UrlContextProviderInterface::class, (string) $container->getDefinition(DashboardListener::class)->getArgument('$urlContextProvider'), 'The statuses of the current context.');
    self::assertSame([['method' => 'reset']], $container->getDefinition(UrlTree::class)->getTag('kernel.reset'));
    self::assertSame([['method' => 'reset']], $container->getDefinition(JsonLdMappingInspector::class)->getTag('kernel.reset'));
    // The form of an object: no structured data set there, only the link to the module filtered on the object
    $formListener = $container->getDefinition(FormListener::class);
    self::assertEquals(new Reference(JsonLdObjectLink::class), $formListener->getArgument('$jsonLdObjectLink'));
    foreach (['$jsonLdFields', '$jsonLdPageMappings', '$formInputCounter'] as $removed)
    {
      self::assertArrayNotHasKey($removed, $formListener->getArguments(), $removed);
    }
    $objectLink = $container->getDefinition(JsonLdObjectLink::class);
    self::assertEquals([
      '$jsonLdModuleLocator' => new Reference(JsonLdModuleLocator::class),
      '$mappingResolver' => new Reference(MappingResolver::class),
      '$typeRegistry' => new Reference(JsonLdTypeRegistry::class),
    ], $objectLink->getArguments());
    self::assertFalse($objectLink->isPublic());
    self::assertSame([], $objectLink->getTags(), 'No tag, no reset: no state.');
    foreach (['JsonLdPageMappings', 'JsonLdUrlParameterFields', 'FormInputCounter'] as $removed)
    {
      self::assertFalse($container->hasDefinition('Austral\\SeoBundle\\Bridge\\Admin\\'.$removed), $removed);
    }
    self::assertEquals(new Reference(JsonLdMappingEntityManager::class), $container->getDefinition(JsonLdMappingAdmin::class)->getArgument('$jsonLdMappingEntityManager'));
    // A single list: the defaults (#[JsonLd]) in the list of the module, "customize" by POST + CSRF token
    self::assertEquals(new Reference(CsrfGuard::class), $container->getDefinition(JsonLdCustomizeAdmin::class)->getArgument('$csrf'));
    self::assertEquals(new Reference(JsonLdDefaults::class), $container->getDefinition(JsonLdCustomizeAdmin::class)->getArgument('$jsonLdDefaults'));
    self::assertEquals(new Reference(JsonLdModuleLocator::class), $container->getDefinition(JsonLdCustomizeAdmin::class)->getArgument('$jsonLdModuleLocator'));
    self::assertEquals(new Reference(JsonLdDefaults::class), $container->getDefinition(JsonLdMappingAdmin::class)->getArgument('$jsonLdDefaults'));
    self::assertEquals(new Reference(JsonLdModuleLocator::class), $container->getDefinition(JsonLdMappingAdmin::class)->getArgument('$jsonLdModuleLocator'));
    foreach (['$listMapperFactory' => 'Austral\\ListBundle\\Mapper\\ListMapperFactory', '$listViewBuilder' => 'Austral\\ListBundle\\View\\ListViewBuilder'] as $argument => $id)
    {
      $reference = $container->getDefinition(JsonLdMappingAdmin::class)->getArgument($argument);
      self::assertInstanceOf(Reference::class, $reference);
      self::assertSame($id, (string) $reference);
      self::assertSame(ContainerInterface::IGNORE_ON_INVALID_REFERENCE, $reference->getInvalidBehavior(), 'list-bundle is optional.');
    }
    self::assertSame(
      [['event' => 'austral.admin.page.render', 'method' => 'pageRender']],
      $container->getDefinition(JsonLdListListener::class)->getTag('kernel.event_listener')
    );
    self::assertSame([], $container->getDefinition(JsonLdListListener::class)->getArguments());
    // The fields of the structured data: the relations of the filter of the list and the objects of the select
    self::assertEquals(new Reference(ItemListLoader::class), $container->getDefinition(JsonLdMappingFields::class)->getArgument('$itemListLoader'));
    self::assertEquals(new Reference('doctrine.orm.entity_manager'), $container->getDefinition(JsonLdMappingFields::class)->getArgument('$entityManager'));
    self::assertSame('%austral.entity.url_parameter.class%', $container->getDefinition(JsonLdMappingFields::class)->getArgument('$urlParameterClass'));
    self::assertSame('%austral.entity.json_ld_mapping.class%', $container->getDefinition(JsonLdModuleLocator::class)->getArgument('$jsonLdMappingClass'));
    self::assertTrue($container->getDefinition(GooglePreviewExtension::class)->hasTag('twig.extension'));
    self::assertSame(
      [['event' => 'austral.elastic_search.select.objects', 'method' => 'objects']],
      $container->getDefinition(ElasticSearchListener::class)->getTag('kernel.event_listener')
    );
    self::assertSame(
      [['event' => Events::onFlush, 'priority' => -10], ['event' => Events::postFlush, 'priority' => -10]],
      $container->getDefinition(ElasticSearchUrlListener::class)->getTag('doctrine.event_listener')
    );
    self::assertSame([['method' => 'reset']], $container->getDefinition(ElasticSearchUrlListener::class)->getTag('kernel.reset'));
    // After the listener of the bundle (priority 0), which generates the URLs of the flush
    self::assertSame([['event' => Events::postLoad], ['event' => Events::onFlush], ['event' => Events::postFlush]], $container->getDefinition(DoctrineListener::class)->getTag('doctrine.event_listener'));
    self::assertSame([[]], $container->getDefinition(FileAccessVoter::class)->getTag('security.voter'));
  }

  public function testTheModulesAreAddedToTheAdmin(): void
  {
    $container = new ContainerBuilder();
    new AustralSeoExtension()->prepend($container);
    self::assertSame([], $container->getExtensionConfig('austral_admin'), 'Without admin-bundle: nothing.');

    $container->registerExtension(new AustralAdminExtension());
    new AustralSeoExtension()->prepend($container);
    $module = $container->getExtensionConfig('austral_admin')[0]['modules']['seo'] ?? null;

    self::assertIsArray($module);
    self::assertSame('seo', $module['route']);
    self::assertSame(UrlParameterAdmin::class, $module['children']['url']['class']);
    self::assertSame('austral.entity_manager.url_parameter', $module['children']['url']['entity_manager']);
    self::assertSame(RedirectionAdmin::class, $module['children']['redirection']['class']);
    self::assertSame('austral.entity_manager.redirection', $module['children']['redirection']['entity_manager']);
    self::assertSame(PasswordListAdmin::class, $module['children']['passwordList']['class']);
    self::assertSame('austral.entity_manager.password_list', $module['children']['passwordList']['entity_manager']);
    // Structured data: the module of the mappings (a single list, with the defaults #[JsonLd]) and its action
    // "customize", a child without navigation nor tile, with the roles of the module
    self::assertSame(JsonLdMappingAdmin::class, $module['children']['jsonLd']['class']);
    self::assertSame('json-ld', $module['children']['jsonLd']['route']);
    self::assertSame('austral.entity_manager.json_ld_mapping', $module['children']['jsonLd']['entity_manager']);
    self::assertArrayNotHasKey('jsonLdDefault', $module['children'], 'The module seo/json-ld-default is removed.');
    $customize = $module['children']['jsonLd']['children']['customize'];
    self::assertSame(JsonLdCustomizeAdmin::class, $customize['class']);
    self::assertSame('customize', $customize['route']);
    self::assertSame('seo/json-ld', $customize['security_key']);
    self::assertFalse($customize['navigation']['enabled']);
    self::assertFalse($customize['tile']['enabled']);
    self::assertArrayNotHasKey('entity_manager', $customize);
  }

  /**
   * The rate limiter of the form of the password, prepended to FrameworkBundle (the application changes it).
   */
  public function testTheRateLimiterOfTheFormIsAddedToTheFramework(): void
  {
    $container = new ContainerBuilder();
    new AustralSeoExtension()->prepend($container);
    self::assertSame([], $container->getExtensionConfig('framework'), 'Without FrameworkBundle: nothing.');

    $container->registerExtension(new FrameworkExtension());
    new AustralSeoExtension()->prepend($container);

    self::assertSame(
      [['rate_limiter' => [
        ProtectionController::RATE_LIMITER => ['policy' => 'sliding_window', 'limit' => 5, 'interval' => '1 minute'],
        ProtectionController::RATE_LIMITER_URL => ['policy' => 'sliding_window', 'limit' => 20, 'interval' => '1 minute'],
      ]]],
      $container->getExtensionConfig('framework')
    );
  }

  public function testOnlyTheDocumentedServicesAndAliasesArePublic(): void
  {
    $container = self::loadExtension(bundles: [self::ADMIN_BUNDLE, self::ELASTIC_SEARCH_BUNDLE, self::ENTITY_FILE_BUNDLE]);

    $public = [];
    foreach ($container->getDefinitions() as $id => $definition)
    {
      if (str_starts_with($id, 'Austral\\SeoBundle\\') && $definition->isPublic())
      {
        $public[] = $id;
      }
    }
    sort($public);
    self::assertSame(self::PUBLIC_SERVICES, $public);

    $publicAliases = [];
    $privateAliases = [];
    foreach ($container->getAliases() as $id => $alias)
    {
      if (str_starts_with((string) $alias, 'Austral\\SeoBundle\\'))
      {
        if ($alias->isPublic())
        {
          $publicAliases[$id] = (string) $alias;
        }
        else
        {
          $privateAliases[$id] = (string) $alias;
        }
      }
    }
    ksort($publicAliases);
    ksort($privateAliases);

    self::assertSame(self::PUBLIC_ALIASES, $publicAliases);
    self::assertSame(self::PRIVATE_ALIASES, $privateAliases);
  }

  public function testThePublicAliasesCanBeFetched(): void
  {
    $container = $this->compiledContainer(publicServices: false);

    foreach (self::PUBLIC_ALIASES as $alias => $class)
    {
      self::assertInstanceOf($class, $container->get($alias));
    }
  }

  /**
   * The provider of the contexts is the one of the alias: a multi-domain bundle replaces it.
   */
  public function testTheProviderOfTheContextsCanBeReplaced(): void
  {
    $container = self::loadExtension();
    $container->setDefinition('test.provider', new Definition(SingleSiteUrlContextProvider::class)->setSynthetic(true));
    $container->setAlias(UrlContextProviderInterface::class, 'test.provider');
    $container->getDefinition(UrlIndex::class)->setPublic(true);
    $this->compile($container);
    $provider = $this->createStub(UrlContextProviderInterface::class);
    $container->set('test.provider', $provider);

    self::assertSame($provider, self::property($container->get(UrlIndex::class), 'urlContextProvider'));
  }

  public function testTheConfigurationHasItsDefaults(): void
  {
    self::assertSame([
      'languages' => ['%kernel.default_locale%'],
      'defaults' => ['index' => true, 'follow' => true, 'title_suffix' => null, 'title_suffix_homepage' => null],
      'routes' => ['page' => 'austral_website_page', 'homepage' => 'austral_website_homepage'],
      'redirection' => ['auto' => true, 'allowed_domains' => []],
      'protection' => ['role' => 'ROLE_SEO_PROTECTED_ACCESS', 'session_ttl' => 0],
      'robots' => ['rules' => [], 'ai_profile' => RobotsTxtBuilder::AI_PROFILE_OPEN],
      'json_ld' => ['types' => []],
      'nb_characters' => ['ref_title' => 70, 'ref_description' => 150],
    ], self::loadExtension()->getParameter('austral_seo'));

    $config = $this->compiledContainer()->get(SeoConfiguration::class);
    self::assertInstanceOf(SeoConfiguration::class, $config);
    self::assertSame(['en'], $config->get('languages'), 'The locale of the application.');
  }

  /**
   * austral_seo.json_ld.types: a type disabled by its key (booleans only); the catalog of the container reads it.
   */
  public function testATypeOfTheJsonLdIsDisabledInTheConfiguration(): void
  {
    self::assertSame(['types' => ['faq_page' => false, 'how_to' => true]], self::loadExtension([['json_ld' => ['types' => ['faq_page' => false, 'how_to' => true]]]])->getParameter('austral_seo')['json_ld'] ?? null);

    $registry = $this->compiledContainer([['json_ld' => ['types' => ['faq_page' => false]]]])->get(JsonLdTypeRegistry::class);
    self::assertInstanceOf(JsonLdTypeRegistry::class, $registry);
    self::assertCount(34, $registry->all());
    self::assertFalse($registry->has('faq_page'));
  }

  public function testATypeOfTheJsonLdCannotBeDisabledByAnotherValue(): void
  {
    $this->expectException(InvalidConfigurationException::class);

    self::loadExtension([['json_ld' => ['types' => ['faq_page' => 'no']]]]);
  }

  /**
   * The 35 types of the catalog are tagged austral_seo.json_ld_type, in the order of the select, and given to the
   * registry; the registry of the container has them all.
   */
  public function testTheTypesOfTheJsonLdAreTagged(): void
  {
    $container = self::loadExtension();

    self::assertSame('austral_seo.json_ld_type', JsonLdTypeInterface::TAG);
    self::assertSame(JsonLdKit::TYPES, array_keys($container->findTaggedServiceIds(JsonLdTypeInterface::TAG)));
    $types = $container->getDefinition(JsonLdTypeRegistry::class)->getArgument('$types');
    self::assertInstanceOf(TaggedIteratorArgument::class, $types);
    self::assertSame(JsonLdTypeInterface::TAG, $types->getTag());

    $registry = $this->compiledContainer()->get(JsonLdTypeRegistry::class);
    self::assertInstanceOf(JsonLdTypeRegistry::class, $registry);
    self::assertSame(array_keys(new JsonLdKit()->registry->all()), array_keys($registry->all()));
  }

  /**
   * The role of the protection cannot be empty: a protected page is never opened to every logged user.
   */
  public function testTheRoleOfTheProtectionCannotBeEmpty(): void
  {
    $this->expectException(InvalidConfigurationException::class);

    self::loadExtension([['protection' => ['role' => '']]]);
  }

  /**
   * The rate limiters of the form of the password are given by FrameworkBundle.
   */
  public function testTheRateLimitersOfTheForm(): void
  {
    $controller = $this->compiledContainer()->get(ProtectionController::class);

    self::assertInstanceOf(RateLimiterFactory::class, self::property($controller, 'rateLimiter'));
    self::assertInstanceOf(RateLimiterFactory::class, self::property($controller, 'urlRateLimiter'));
    self::assertSame('%kernel.secret%', self::loadExtension()->getDefinition(ProtectionChecker::class)->getArgument('$secret'));
  }

  public function testTheLanguagesOfTheConfiguration(): void
  {
    self::assertSame(['fr', 'en'], self::loadExtension([['languages' => ['fr', 'en']]])->getParameter('austral_seo')['languages'] ?? null);
  }

  /**
   * The index is kept in the tag-aware pool of cache-bundle when the cache is enabled, in memory only without it.
   */
  public function testTheIndexIsKeptInTheRenderPoolOfCacheBundle(): void
  {
    $withoutCache = $this->compiledContainer();
    self::assertNull(self::property($withoutCache->get(UrlIndex::class), 'cache'));
    self::assertNull(self::property($withoutCache->get(SitemapController::class), 'cache'));

    $withCache = $this->compiledContainer(cacheConfigs: [['adapter' => 'pool', 'pool' => 'test.cache_pool']]);
    self::assertInstanceOf(TagAwareCacheInterface::class, self::property($withCache->get(UrlIndex::class), 'cache'));
    self::assertInstanceOf(TagAwareCacheInterface::class, self::property($withCache->get(SitemapController::class), 'cache'));
  }

  /**
   * The services of security and of the rate limiter are given when the application has them.
   */
  public function testTheOptionalServicesOfTheApplication(): void
  {
    $without = $this->compiledContainer();
    self::assertNull(self::property($without->get(ProtectionChecker::class), 'authorizationChecker'));
    self::assertNull(self::property($without->get(ProtectionController::class), 'csrfTokenManager'));
    self::assertNull(self::property($without->get(SeoMetadata::class), 'fileLinkGenerator'));
    self::assertNull(self::property($without->get(ProtectionListener::class), 'csrfTokenManager'));

    $with = $this->compiledContainer(optionalServices: true);
    self::assertInstanceOf(AuthorizationCheckerInterface::class, self::property($with->get(ProtectionChecker::class), 'authorizationChecker'));
    self::assertInstanceOf(CsrfTokenManagerInterface::class, self::property($with->get(ProtectionController::class), 'csrfTokenManager'));
    self::assertInstanceOf(Generator::class, self::property($with->get(SeoMetadata::class), 'fileLinkGenerator'));
    self::assertInstanceOf(CsrfTokenManagerInterface::class, self::property($with->get(ProtectionListener::class), 'csrfTokenManager'));
  }

  public function testTheListenersListenToTheirEvents(): void
  {
    $container = self::loadExtension();

    self::assertSame(
      [['event' => EntityMappingEvent::EVENT_AUSTRAL_ENTITY_INITIALISE_MAPPING, 'method' => 'mapping']],
      $container->getDefinition(EntityMappingListener::class)->getTag('kernel.event_listener')
    );
    self::assertSame(
      [['event' => EntityManagerEvent::EVENT_DUPLICATE, 'method' => 'duplicate']],
      $container->getDefinition(EntityManagerListener::class)->getTag('kernel.event_listener')
    );
    self::assertSame([
      ['event' => 'kernel.controller', 'method' => 'onController'],
      ['event' => 'kernel.response', 'method' => 'onResponse'],
    ], $container->getDefinition(ProtectionListener::class)->getTag('kernel.event_listener'));
  }

  /**
   * Doctrine event listeners (not a subscriber), on every connection.
   */
  public function testTheDoctrineListenerListensToTheFlush(): void
  {
    $container = self::loadExtension();

    self::assertSame(
      [['event' => Events::postLoad], ['event' => Events::onFlush], ['event' => Events::postFlush]],
      $container->getDefinition(DoctrineListener::class)->getTag('doctrine.event_listener')
    );
    self::assertSame([], $container->findTaggedServiceIds('doctrine.event_subscriber'));
  }

  /**
   * The generator asks the parent of a page by the event dispatcher; the resolver loads the objects of the URLs by
   * Doctrine.
   */
  public function testTheGeneratorAndTheResolverGetTheirServices(): void
  {
    $container = self::loadExtension();

    self::assertEquals(new Reference('event_dispatcher'), $container->getDefinition(UrlParameterGenerator::class)->getArgument('$eventDispatcher'));
    self::assertEquals(new Reference('doctrine.orm.entity_manager'), $container->getDefinition(UrlResolver::class)->getArgument('$entityManager'));
    self::assertEquals(new Reference(UrlObjectRegistry::class), $container->getDefinition(UrlResolver::class)->getArgument('$urlObjectRegistry'));
  }

  public function testTheStateIsResetBetweenTwoRequests(): void
  {
    $container = self::loadExtension();

    foreach ([UrlIndex::class, RedirectionGenerator::class, PathAllocator::class, UrlParameterGenerator::class, DoctrineListener::class, SeoMetadata::class, ProtectionChecker::class, JsonLdCollector::class, SiteVariables::class, MappingResolver::class, JsonLdItemList::class] as $id)
    {
      self::assertSame([['method' => 'reset']], $container->getDefinition($id)->getTag('kernel.reset'), $id);
    }
  }

  /**
   * The JSON-LD providers are tagged (MappedJsonLdProvider, the structured data of the admin, at -100) and given by
   * priority to the collector; SeoMetadata gets the social profiles and the collector.
   */
  public function testTheJsonLdProvidersAreGivenToTheCollector(): void
  {
    $container = self::loadExtension();

    self::assertSame([['priority' => -100]], $container->getDefinition(MappedJsonLdProvider::class)->getTag(JsonLdProviderInterface::TAG));
    self::assertSame('austral_seo.json_ld_provider', JsonLdProviderInterface::TAG);
    $providers = $container->getDefinition(JsonLdCollector::class)->getArgument('$providers');
    self::assertInstanceOf(TaggedIteratorArgument::class, $providers);
    self::assertSame(JsonLdProviderInterface::TAG, $providers->getTag());
    self::assertEquals(new Reference(MappingResolver::class), $container->getDefinition(MappedJsonLdProvider::class)->getArgument('$mappingResolver'));
    self::assertEquals(new Reference(JsonLdNodeBuilder::class), $container->getDefinition(MappedJsonLdProvider::class)->getArgument('$nodeBuilder'));
    self::assertEquals(new Reference(SocialProfiles::class), $container->getDefinition(SeoMetadata::class)->getArgument('$socialProfiles'));
    self::assertEquals(new Reference(JsonLdCollector::class), $container->getDefinition(SeoMetadata::class)->getArgument('$jsonLdCollector'));
    self::assertEquals(new Reference(SiteVariables::class), $container->getDefinition(SocialProfiles::class)->getArgument('$siteVariables'));
  }

  /**
   * A service of the application implementing JsonLdProviderInterface is tagged by autoconfiguration; with the
   * priority 0, it comes before the structured data of the admin (-100).
   */
  public function testTheJsonLdProvidersOfTheApplicationAreAutoconfigured(): void
  {
    $container = self::loadExtension();
    $instanceof = $container->getAutoconfiguredInstanceof();
    self::assertArrayHasKey(JsonLdProviderInterface::class, $instanceof);
    self::assertSame([JsonLdProviderInterface::TAG => [[]]], $instanceof[JsonLdProviderInterface::class]->getTags());

    $container->setDefinition('test.json_ld_provider', new Definition(TestJsonLdProvider::class)->setAutoconfigured(true));
    $container->getDefinition(JsonLdCollector::class)->setPublic(true);
    $this->compile($container);

    $classes = [];
    $providers = self::property($container->get(JsonLdCollector::class), 'providers');
    self::assertIsIterable($providers);
    foreach ($providers as $provider)
    {
      self::assertIsObject($provider);
      $classes[] = $provider::class;
    }
    self::assertSame([TestJsonLdProvider::class, MappedJsonLdProvider::class], $classes);
  }

  /**
   * The variables of the site: the providers of the tag austral_seo.site_variable_provider (explicit, no alias of an
   * interface) by priority, seo-bundle last (-100); a provider of another bundle (domain 10, website 0) comes first.
   * SocialProfileProviderInterface no longer exists (BREAKING).
   */
  public function testTheProvidersOfTheVariablesOfTheSite(): void
  {
    $container = self::loadExtension();

    self::assertSame('austral_seo.site_variable_provider', SiteVariableProviderInterface::TAG);
    self::assertSame([['priority' => -100]], $container->getDefinition(SeoSiteVariableProvider::class)->getTag(SiteVariableProviderInterface::TAG));
    $providers = $container->getDefinition(SiteVariables::class)->getArgument('$providers');
    self::assertInstanceOf(TaggedIteratorArgument::class, $providers);
    self::assertSame(SiteVariableProviderInterface::TAG, $providers->getTag());
    self::assertFalse(interface_exists('Austral\\SeoBundle\\Seo\\SocialProfileProviderInterface'));
    self::assertFalse($container->hasAlias('Austral\\SeoBundle\\Seo\\SocialProfileProviderInterface'));

    $without = $this->compiledContainer()->get(SocialProfiles::class);
    self::assertInstanceOf(SocialProfiles::class, $without);
    self::assertSame([], $without->urls(new UrlContext(null, 'en')), 'Without provider: no profile.');

    $container = self::loadExtension();
    $container->setDefinition('test.website_provider', new Definition(TestSiteVariableProvider::class, [['https://x.com/website'], 'Website']))
      ->addTag(SiteVariableProviderInterface::TAG, ['priority' => 0]);
    $container->setDefinition('test.domain_provider', new Definition(TestSiteVariableProvider::class, [[], 'Domain']))
      ->addTag(SiteVariableProviderInterface::TAG, ['priority' => 10]);
    $container->getDefinition(SiteVariables::class)->setPublic(true);
    $container->getDefinition(SocialProfiles::class)->setPublic(true);
    $this->compile($container);

    $classes = [];
    $providers = self::property($container->get(SiteVariables::class), 'providers');
    self::assertIsIterable($providers);
    foreach ($providers as $provider)
    {
      self::assertIsObject($provider);
      $classes[] = $provider instanceof TestSiteVariableProvider ? (string) $provider->name : $provider::class;
    }
    self::assertSame(['Domain', 'Website', SeoSiteVariableProvider::class], $classes);
    $with = $container->get(SocialProfiles::class);
    self::assertInstanceOf(SocialProfiles::class, $with);
    self::assertSame('@website', $with->twitterAccount(new UrlContext(null, 'en')));
    self::assertSame('Domain', $with->organizationName(new UrlContext(null, 'en')));
  }

  /**
   * The services of the JSON-LD get their services: the closed list of variables (Doctrine, the mapping of
   * entity-bundle), the optional link generator of entity-file and property accessor of the application.
   */
  public function testTheServicesOfTheVariables(): void
  {
    $container = self::loadExtension();

    self::assertEquals(new Reference('doctrine.orm.entity_manager'), $container->getDefinition(ObjectVariableDiscoverer::class)->getArgument('$entityManager'));
    self::assertEquals(new Reference('austral.entity.mapping'), $container->getDefinition(ObjectVariableDiscoverer::class)->getArgument('$mapping'));
    self::assertEquals(new Reference('event_dispatcher'), $container->getDefinition(ObjectVariableDiscoverer::class)->getArgument('$eventDispatcher'));
    foreach (['$fileLinkGenerator' => 'austral.entity_file.link.generator', '$propertyAccessor' => 'property_accessor'] as $argument => $id)
    {
      $reference = $container->getDefinition(VariableResolver::class)->getArgument($argument);
      self::assertInstanceOf(Reference::class, $reference);
      self::assertSame($id, (string) $reference);
      self::assertSame(ContainerInterface::IGNORE_ON_INVALID_REFERENCE, $reference->getInvalidBehavior());
    }
    self::assertSame('%austral.entity.json_ld_mapping.class%', $container->getDefinition(JsonLdMappingEntityManager::class)->getArgument('$class'));
    // The pages chosen of a mapping: the entity of the application
    self::assertSame('%austral.entity.json_ld_mapping_object.class%', $container->getDefinition(JsonLdMappingEntityManager::class)->getArgument('$mappingObjectClass'));
    // Collections and related objects read only when published, file URLs on the host of the context
    self::assertEquals(new Reference(UrlIndex::class), $container->getDefinition(VariableResolver::class)->getArgument('$urlIndex'));
    self::assertEquals(new Reference(UrlObjectRegistry::class), $container->getDefinition(VariableResolver::class)->getArgument('$urlObjectRegistry'));
    self::assertEquals(new Reference(UrlContextProviderInterface::class), $container->getDefinition(VariableResolver::class)->getArgument('$urlContextProvider'));
    // The list given by the page checked with the index of the URLs
    self::assertEquals(new Reference(UrlIndex::class), $container->getDefinition(Type\ItemListType::class)->getArgument('$urlIndex'));
    // The lists of the pages: the list given by the controller, the resolvers (tagged, by priority), the source of the
    // admin; the filter by a relation reads the metadata of Doctrine
    $resolvers = $container->getDefinition(ItemListLoader::class)->getArgument('$itemListResolvers');
    self::assertInstanceOf(TaggedIteratorArgument::class, $resolvers);
    self::assertSame('austral_seo.json_ld_item_list_resolver', $resolvers->getTag());
    self::assertSame(ItemListResolverInterface::TAG, $resolvers->getTag());
    self::assertEquals(new Reference('doctrine.orm.entity_manager'), $container->getDefinition(ItemListLoader::class)->getArgument('$entityManager'));
    self::assertSame([['channel' => 'austral_seo']], $container->getDefinition(ItemListLoader::class)->getTag('monolog.logger'));
    // An unknown #[JsonLd] is logged in the channel of the bundle
    self::assertEquals(new Reference(VariableCatalog::class), $container->getDefinition(MappingResolver::class)->getArgument('$variableCatalog'));
    self::assertSame([['channel' => 'austral_seo']], $container->getDefinition(MappingResolver::class)->getTag('monolog.logger'));
    self::assertNull(self::property($this->compiledContainer()->get(VariableResolver::class), 'fileLinkGenerator'), 'Without entity-file.');
    self::assertInstanceOf(Generator::class, self::property($this->compiledContainer(optionalServices: true)->get(VariableResolver::class), 'fileLinkGenerator'));
  }

  /**
   * The resolvers of the lists of the pages (tag austral_seo.json_ld_item_list_resolver) are given to ItemListLoader by
   * priority of their tag, the highest first; none by default.
   */
  public function testTheResolversOfTheListsAreGivenByPriority(): void
  {
    $container = self::loadExtension();
    $container->getDefinition(ItemListLoader::class)->setPublic(true);
    $this->compile($container);
    $resolvers = self::property($container->get(ItemListLoader::class), 'itemListResolvers');
    self::assertIsIterable($resolvers);
    self::assertSame([], [...$resolvers], 'No resolver by default.');

    $container = self::loadExtension();
    $container->setDefinition('test.low_resolver', new Definition(TestItemListResolver::class, [['low']]))
      ->addTag(ItemListResolverInterface::TAG, ['priority' => 0]);
    $container->setDefinition('test.high_resolver', new Definition(TestItemListResolver::class, [['high']]))
      ->addTag(ItemListResolverInterface::TAG, ['priority' => 10]);
    $container->getDefinition(ItemListLoader::class)->setPublic(true);
    $this->compile($container);

    $order = [];
    $resolvers = self::property($container->get(ItemListLoader::class), 'itemListResolvers');
    self::assertIsIterable($resolvers);
    foreach ($resolvers as $resolver)
    {
      self::assertInstanceOf(TestItemListResolver::class, $resolver);
      self::assertIsArray($resolver->items);
      $order[] = $resolver->items[0];
    }
    self::assertSame(['high', 'low'], $order);
  }

  /**
   * The errors of the JSON-LD are logged in the channel austral_seo, when the application has a logger.
   */
  public function testTheJsonLdLogsInTheChannelOfTheBundle(): void
  {
    $container = self::loadExtension();

    foreach ([JsonLdCollector::class, SeoMetadata::class, MappedJsonLdProvider::class, SiteVariables::class, ItemListLoader::class] as $id)
    {
      self::assertSame([['channel' => 'austral_seo']], $container->getDefinition($id)->getTag('monolog.logger'), $id);
      $logger = $container->getDefinition($id)->getArgument('$logger');
      self::assertInstanceOf(Reference::class, $logger);
      self::assertSame('logger', (string) $logger);
      self::assertSame(ContainerInterface::IGNORE_ON_INVALID_REFERENCE, $logger->getInvalidBehavior());
    }
    self::assertNull(self::property($this->compiledContainer()->get(JsonLdCollector::class), 'logger'), 'Without logger.');
  }

  public function testTheTwigComponentAndTheTwigExtension(): void
  {
    $container = self::loadExtension();

    self::assertSame(
      [['key' => 'Austral:SeoHead', 'template' => '@AustralSeo/components/seo-head/seo-head.html.twig', 'expose_public_props' => true]],
      $container->getDefinition(SeoHead::class)->getTag('twig.component')
    );
    self::assertTrue($container->getDefinition(SeoExtension::class)->hasTag('twig.extension'));
    self::assertTrue($container->getDefinition(AllowedDomainValidator::class)->hasTag('validator.constraint_validator'));
    self::assertTrue($container->getDefinition(KnownVariablesValidator::class)->hasTag('validator.constraint_validator'));
    foreach (self::PUBLIC_SERVICES as $controller)
    {
      self::assertTrue($container->getDefinition($controller)->hasTag('controller.service_arguments'), $controller);
    }
  }

  public function testTheCommandIsRegisteredWithItsNameAndTheEventDispatcher(): void
  {
    $container = $this->compiledContainer();

    $tags = $container->findTaggedServiceIds('console.command');
    self::assertSame('austral:seo:generate', $tags[GenerateCommand::class][0]['command'] ?? null);
    self::assertInstanceOf(GenerateCommand::class, $container->get(GenerateCommand::class));
    self::assertEquals([['setEventDispatcher', [new Reference('event_dispatcher')]]], self::loadExtension()->getDefinition(GenerateCommand::class)->getMethodCalls());
  }

  public function testTheInterfacesAreResolvedToTheEntitiesOfTheApplication(): void
  {
    $definition = $this->compiledContainer()->getDefinition(self::RESOLVE_TARGET_ENTITY);

    self::assertSame([
      ['addResolveTargetEntity', [UrlParameterInterface::class, UrlParameter::class, []]],
      ['addResolveTargetEntity', [RedirectionInterface::class, Redirection::class, []]],
      ['addResolveTargetEntity', [PasswordListInterface::class, PasswordList::class, []]],
      ['addResolveTargetEntity', [PasswordInterface::class, Password::class, []]],
      ['addResolveTargetEntity', [JsonLdMappingInterface::class, JsonLdMapping::class, []]],
      ['addResolveTargetEntity', [JsonLdMappingTranslateInterface::class, JsonLdMappingTranslate::class, []]],
      ['addResolveTargetEntity', [JsonLdMappingObjectInterface::class, JsonLdMappingObject::class, []]],
    ], $definition->getMethodCalls());
    self::assertSame(
      [Events::loadClassMetadata, Events::onClassMetadataNotFound],
      array_column($definition->getTag('doctrine.event_listener'), 'event')
    );
  }

  /**
   * DoctrineBundle registers the listener itself when "doctrine.orm.resolve_target_entities" is configured.
   */
  public function testTheDoctrineEventsOfTheResolveTargetEntityListenerAreNotDuplicated(): void
  {
    $container = self::loadExtension();
    $container->getDefinition(self::RESOLVE_TARGET_ENTITY)->addTag('doctrine.event_listener', ['event' => Events::loadClassMetadata]);
    $this->compile($container);

    self::assertSame(
      [Events::loadClassMetadata, Events::onClassMetadataNotFound],
      array_column($container->getDefinition(self::RESOLVE_TARGET_ENTITY)->getTag('doctrine.event_listener'), 'event')
    );
  }

  /**
   * The rule of the uploads of the social images, merged by entity-file-bundle.
   */
  public function testTheRuleOfTheUploadsOfTheSocialImages(): void
  {
    $uploads = self::loadExtension()->getParameter('austral_entity_file.uploads.seo_bundle');

    self::assertIsArray($uploads);
    self::assertSame('10M', $uploads['social_image']['size']['max'] ?? null);
  }

  public function testTheXmlNamespace(): void
  {
    self::assertSame('https://austral.dev/schema/dic/austral_seo', new AustralSeoExtension()->getNamespace());
  }

  /**
   * The combinations of the bridges tested.
   *
   * @return array<string, list<class-string>>
   */
  private static function bridges(): array
  {
    return [
      'without bridge' => [],
      'admin' => [self::ADMIN_BUNDLE],
      'elastic-search' => [self::ELASTIC_SEARCH_BUNDLE],
      'entity-file' => [self::ENTITY_FILE_BUNDLE],
      'all the bridges' => [self::ADMIN_BUNDLE, self::ELASTIC_SEARCH_BUNDLE, self::ENTITY_FILE_BUNDLE],
    ];
  }

  /**
   * @param list<class-string> $bundles
   *
   * @return list<class-string>
   */
  private static function bundleServices(array $bundles): array
  {
    $services = [
      SeoConfiguration::class,
      SingleSiteUrlContextProvider::class,
      UrlObjectRegistry::class,
      EntityMappingListener::class,
      UrlParameterEntityManager::class,
      RedirectionEntityManager::class,
      PasswordListEntityManager::class,
      UrlIndex::class,
      RedirectionGenerator::class,
      PathAllocator::class,
      UrlParameterGenerator::class,
      DoctrineListener::class,
      EntityManagerListener::class,
      UrlResolver::class,
      UrlGenerator::class,
      LinkResolver::class,
      JsonLdMappingEntityManager::class,
      SiteVariables::class,
      SeoSiteVariableProvider::class,
      SocialProfiles::class,
      JsonLdCollector::class,
      JsonLdTypeRegistry::class,
      ...JsonLdKit::TYPES,
      ObjectVariableDiscoverer::class,
      VariableCatalog::class,
      TemplateParser::class,
      VariableResolver::class,
      MappingResolver::class,
      JsonLdItemList::class,
      ItemListLoader::class,
      JsonLdNodeBuilder::class,
      MappedJsonLdProvider::class,
      SeoMetadata::class,
      SeoHead::class,
      SeoExtension::class,
      SitemapBuilder::class,
      SitemapController::class,
      RobotsTxtBuilder::class,
      RobotsController::class,
      ProtectionChecker::class,
      ProtectionListener::class,
      ProtectionController::class,
      AllowedDomainValidator::class,
      KnownVariablesValidator::class,
      GenerateCommand::class,
    ];
    if (\in_array(self::ADMIN_BUNDLE, $bundles, true))
    {
      array_push($services, UrlParameterFields::class, UrlQuickEditObjectProvider::class, JsonLdMappingFields::class, JsonLdMappingInspector::class, JsonLdModuleLocator::class, JsonLdObjectLink::class, UrlModuleLocator::class, AdminUrlContexts::class, SeoOptimizationForm::class, GooglePreviewExtension::class, UrlTree::class, UrlParameterAdmin::class, SeoOptimizationAdmin::class, RedirectionAdmin::class, PasswordListAdmin::class, JsonLdMappingAdmin::class, JsonLdDefaults::class, JsonLdCustomizeAdmin::class, FormListener::class, JsonLdListListener::class, ListListener::class, DashboardListener::class);
    }
    if (\in_array(self::ELASTIC_SEARCH_BUNDLE, $bundles, true))
    {
      $services[] = ElasticSearchListener::class;
      $services[] = ElasticSearchUrlListener::class;
    }
    if (\in_array(self::ENTITY_FILE_BUNDLE, $bundles, true))
    {
      $services[] = FileAccessVoter::class;
    }

    return $services;
  }

  private static function property(?object $object, string $name): mixed
  {
    self::assertNotNull($object);

    return new \ReflectionProperty($object, $name)->getValue($object);
  }

  /**
   * The services that the bundle needs from the application are added as minimal definitions: the entity mapping, the
   * entity manager of Doctrine, the router and Twig are set after the compilation. cache-bundle is loaded for real.
   *
   * @param list<array<string, mixed>> $configs
   * @param list<class-string>         $bundles
   * @param list<array<string, mixed>> $cacheConfigs
   */
  private static function loadExtension(array $configs = [], array $bundles = [], array $cacheConfigs = [], bool $optionalServices = false): ContainerBuilder
  {
    $container = new ContainerBuilder();
    $kernelBundles = [];
    foreach ($bundles as $bundle)
    {
      $kernelBundles[substr($bundle, (int) strrpos($bundle, '\\') + 1)] = $bundle;
    }
    $container->setParameter('kernel.bundles', $kernelBundles);
    $container->setParameter('kernel.default_locale', 'en');
    $container->setParameter('kernel.secret', 'test-secret');
    $container->setDefinition('event_dispatcher', new Definition(EventDispatcher::class));
    $container->setDefinition('request_stack', new Definition(RequestStack::class));
    $container->setDefinition('austral.tools.debug', new Definition(Debug::class));
    $container->setDefinition('austral.http.request', new Definition(HttpRequest::class, [new Definition(HttpConfiguration::class)]));
    $container->setDefinition('test.cache_pool', new Definition(ArrayAdapter::class));
    $syntheticServices = self::SYNTHETIC_SERVICES;
    if (\in_array(self::ADMIN_BUNDLE, $bundles, true) || $optionalServices)
    {
      $syntheticServices['security.authorization_checker'] = AuthorizationCheckerInterface::class;
    }
    if (\in_array(self::ADMIN_BUNDLE, $bundles, true))
    {
      $syntheticServices += self::ADMIN_SERVICES;
      // The languages of the content of the admin (link "edit" of the page "SEO optimization")
      $container->setParameter('austral_admin.languages.content', []);
    }
    if ($optionalServices)
    {
      $syntheticServices['security.csrf.token_manager'] = CsrfTokenManagerInterface::class;
      $syntheticServices['austral.entity_file.link.generator'] = Generator::class;
    }
    if (\in_array(self::ELASTIC_SEARCH_BUNDLE, $bundles, true))
    {
      $syntheticServices['austral.elastic_search'] = ElasticSearch::class;
      $syntheticServices['austral.elastic_search.config'] = ElasticSearchConfiguration::class;
    }
    // The rate limiters of FrameworkBundle (framework.rate_limiter, prepended by the extension)
    foreach (['limiter.austral_seo_unlock' => ProtectionController::RATE_LIMITER, 'limiter.austral_seo_unlock_url' => ProtectionController::RATE_LIMITER_URL] as $id => $name)
    {
      $container->setDefinition($id, new Definition(RateLimiterFactory::class, [
        ['id' => $name, 'policy' => 'sliding_window', 'limit' => 5, 'interval' => '1 minute'],
        new Definition(InMemoryStorage::class),
      ]));
    }
    foreach ($syntheticServices as $id => $class)
    {
      $container->setDefinition($id, new Definition($class)->setSynthetic(true)->setPublic(true));
    }
    // Public: kept after the compilation, to read what the compiler pass of the bundle added
    $container->setDefinition(self::RESOLVE_TARGET_ENTITY, new Definition(ResolveTargetEntityListener::class)->setPublic(true));

    new AustralCacheBundle()->build($container);
    // Without its bridges: they need services of admin-bundle that this bundle does not use
    $container->setParameter('kernel.bundles', []);
    new AustralCacheExtension()->load($cacheConfigs, $container);
    $container->setParameter('kernel.bundles', $kernelBundles);
    new AustralSeoBundle()->build($container);
    new AustralSeoExtension()->load($configs, $container);
    // Set by the application (parameters.yaml points to App\Entity\Austral\SeoBundle\...)
    $container->setParameter('austral.entity.url_parameter.class', UrlParameter::class);
    $container->setParameter('austral.entity.redirection.class', Redirection::class);
    $container->setParameter('austral.entity.password_list.class', PasswordList::class);
    $container->setParameter('austral.entity.password.class', Password::class);
    $container->setParameter('austral.entity.json_ld_mapping.class', JsonLdMapping::class);
    $container->setParameter('austral.entity.json_ld_mapping_translate.class', JsonLdMappingTranslate::class);
    $container->setParameter('austral.entity.json_ld_mapping_object.class', JsonLdMappingObject::class);

    return $container;
  }

  /**
   * @param list<array<string, mixed>> $configs
   * @param list<class-string>         $bundles
   * @param list<array<string, mixed>> $cacheConfigs
   */
  private function compiledContainer(array $configs = [], array $bundles = [], bool $publicServices = true, array $cacheConfigs = [], bool $optionalServices = false): ContainerBuilder
  {
    $container = self::loadExtension($configs, $bundles, $cacheConfigs, $optionalServices);
    if ($publicServices)
    {
      foreach ($container->getDefinitions() as $id => $definition)
      {
        if (str_starts_with($id, 'Austral\\'))
        {
          $definition->setPublic(true);
        }
      }
    }
    $this->compile($container);
    if ($optionalServices)
    {
      $container->set('security.csrf.token_manager', $this->createStub(CsrfTokenManagerInterface::class));
      $container->set('austral.entity_file.link.generator', new \ReflectionClass(Generator::class)->newInstanceWithoutConstructor());
    }
    if (\in_array(self::ELASTIC_SEARCH_BUNDLE, $bundles, true))
    {
      $container->set('austral.elastic_search', new \ReflectionClass(ElasticSearch::class)->newInstanceWithoutConstructor());
      $container->set('austral.elastic_search.config', new ElasticSearchConfiguration([]));
    }
    if ($optionalServices || \in_array(self::ADMIN_BUNDLE, $bundles, true))
    {
      $container->set('security.authorization_checker', $this->createStub(AuthorizationCheckerInterface::class));
    }
    if (\in_array(self::ADMIN_BUNDLE, $bundles, true))
    {
      foreach (self::ADMIN_SERVICES as $id => $class)
      {
        $container->set($id, new \ReflectionClass($class)->newInstanceWithoutConstructor());
      }
    }

    return $container;
  }

  /**
   * Compiles the container and sets the services of the application: only stored by the services of the bundle, no
   * real instance is needed.
   */
  private function compile(ContainerBuilder $container): void
  {
    $container->compile();
    $container->set('austral.entity.mapping', new \ReflectionClass(Mapping::class)->newInstanceWithoutConstructor());
    $container->set('doctrine.orm.entity_manager', $this->createStub(EntityManagerInterface::class));
    $container->set('router', $this->createStub(RouterInterface::class));
    $container->set('twig', new \ReflectionClass(Environment::class)->newInstanceWithoutConstructor());
  }
}

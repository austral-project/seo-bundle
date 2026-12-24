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

use Austral\EntityBundle\EntityAttributes\EntitiesAttributes;
use Austral\EntityBundle\EntityManager\EntityManager;
use Austral\EntityBundle\Event\EntityManagerEvent;
use Austral\EntityBundle\Event\EntityMappingEvent;
use Austral\EntityBundle\Mapping\Mapping;
use Austral\HttpBundle\Configuration\HttpConfiguration;
use Austral\HttpBundle\Services\HttpRequest;
use Austral\SeoBundle\Configuration\SeoConfiguration;
use Austral\SeoBundle\Context\SingleSiteUrlContextProvider;
use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Context\UrlContextProviderInterface;
use Austral\SeoBundle\DependencyInjection\Configuration;
use Austral\SeoBundle\Entity\Interfaces\JsonLdMappingInterface;
use Austral\SeoBundle\Entity\Interfaces\JsonLdMappingObjectInterface;
use Austral\SeoBundle\Entity\Interfaces\JsonLdMappingTranslateInterface;
use Austral\SeoBundle\Entity\Interfaces\PasswordInterface;
use Austral\SeoBundle\Entity\Interfaces\PasswordListInterface;
use Austral\SeoBundle\Entity\Interfaces\RedirectionInterface;
use Austral\SeoBundle\Entity\Interfaces\UrlParameterInterface;
use Austral\SeoBundle\EntityManager\PasswordListEntityManager;
use Austral\SeoBundle\EntityManager\RedirectionEntityManager;
use Austral\SeoBundle\EntityManager\UrlParameterEntityManager;
use Austral\SeoBundle\Enum\UrlAccess;
use Austral\SeoBundle\Generator\PathAllocator;
use Austral\SeoBundle\Generator\RedirectionGenerator;
use Austral\SeoBundle\Generator\UrlParameterGenerator;
use Austral\SeoBundle\Index\UrlIndex;
use Austral\SeoBundle\Listener\DoctrineListener;
use Austral\SeoBundle\Listener\EntityManagerListener;
use Austral\SeoBundle\Listener\EntityMappingListener;
use Austral\SeoBundle\Mapping\UrlObjectRegistry;
use Austral\SeoBundle\Tests\Fixtures\Entity\JsonLdMapping;
use Austral\SeoBundle\Tests\Fixtures\Entity\JsonLdMappingObject;
use Austral\SeoBundle\Tests\Fixtures\Entity\JsonLdMappingTranslate;
use Austral\SeoBundle\Tests\Fixtures\Entity\Page;
use Austral\SeoBundle\Tests\Fixtures\Entity\Password;
use Austral\SeoBundle\Tests\Fixtures\Entity\PasswordList;
use Austral\SeoBundle\Tests\Fixtures\Entity\Redirection;
use Austral\SeoBundle\Tests\Fixtures\Entity\UrlParameter;
use Austral\ToolsBundle\Services\Debug;
use Doctrine\Common\EventManager;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Logging\Middleware;
use Doctrine\ORM\Configuration as OrmConfiguration;
use Doctrine\ORM\EntityManager as DoctrineEntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Events;
use Doctrine\ORM\Mapping\Driver\AttributeDriver;
use Doctrine\ORM\Tools\ResolveTargetEntityListener;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\Cache\TagAwareCacheInterface;

/**
 * The services of the bundle that write and read the URLs, on a SQLite database in memory: the entities of
 * tests/Fixtures/Entity (and of the other folders given), the interfaces resolved as by the compiler pass of the
 * bundle, the Doctrine listener of the bundle on the flush and the mapping of #[UrlParameterObject] made by
 * entity-bundle.
 */
final class SeoKit
{
  /**
   * Secret of the application (kernel.secret).
   */
  public const string SECRET = 'test-secret';

  /**
   * Language of the application (kernel.default_locale).
   */
  public const string DEFAULT_LANGUAGE = 'en';

  /**
   * @var EntityManagerInterface
   */
  public readonly EntityManagerInterface $doctrine;

  /**
   * @var EventDispatcher
   */
  public readonly EventDispatcher $dispatcher;

  /**
   * @var QueryLogger
   */
  public readonly QueryLogger $queries;

  /**
   * @var EntityManager<object>
   */
  public readonly EntityManager $pages;

  /**
   * @var UrlParameterEntityManager<object>
   */
  public readonly UrlParameterEntityManager $urlParameters;

  /**
   * @var RedirectionEntityManager<object>
   */
  public readonly RedirectionEntityManager $redirections;

  /**
   * @var PasswordListEntityManager<object>
   */
  public readonly PasswordListEntityManager $passwordLists;

  /**
   * @var Mapping<object>
   */
  public readonly Mapping $mapping;

  /**
   * @var UrlObjectRegistry<object>
   */
  public readonly UrlObjectRegistry $registry;

  /**
   * @var SeoConfiguration
   */
  public readonly SeoConfiguration $configuration;

  /**
   * @var RequestStack
   */
  public readonly RequestStack $requestStack;

  /**
   * @var HttpRequest<object>
   */
  public readonly HttpRequest $httpRequest;

  /**
   * @var UrlContextProviderInterface
   */
  public readonly UrlContextProviderInterface $contextProvider;

  /**
   * @var RedirectionGenerator<object>
   */
  public readonly RedirectionGenerator $redirectionGenerator;

  /**
   * @var PathAllocator<object>
   */
  public readonly PathAllocator $pathAllocator;

  /**
   * @var UrlParameterGenerator<object>
   */
  public readonly UrlParameterGenerator $generator;

  /**
   * @var UrlIndex<object>
   */
  public readonly UrlIndex $index;

  /**
   * @var DoctrineListener<object>
   */
  public readonly DoctrineListener $doctrineListener;

  /**
   * SeoKit constructor
   *
   * @param array<string, mixed>             $config          configuration austral_seo
   * @param UrlContextProviderInterface|null $contextProvider SingleSiteUrlContextProvider by default
   * @param TagAwareCacheInterface|null      $cache           cache of the index
   * @param array<string, mixed>             $httpConfig      configuration austral_http
   * @param list<string>                     $entityPaths     other folders of entities (tests/Fixtures/JsonLd/Entity)
   */
  public function __construct(
    array $config = [],
    ?UrlContextProviderInterface $contextProvider = null,
    ?TagAwareCacheInterface $cache = null,
    array $httpConfig = [],
    array $entityPaths = [],
  ) {
    $ormConfiguration = new OrmConfiguration();
    $ormConfiguration->setMetadataDriverImpl(new AttributeDriver([__DIR__.'/Entity', ...$entityPaths]));
    $ormConfiguration->enableNativeLazyObjects(true);
    $this->queries = new QueryLogger();
    $ormConfiguration->setMiddlewares([new Middleware($this->queries)]);

    $resolver = new ResolveTargetEntityListener();
    $resolver->addResolveTargetEntity(UrlParameterInterface::class, UrlParameter::class, []);
    $resolver->addResolveTargetEntity(RedirectionInterface::class, Redirection::class, []);
    $resolver->addResolveTargetEntity(PasswordListInterface::class, PasswordList::class, []);
    $resolver->addResolveTargetEntity(PasswordInterface::class, Password::class, []);
    $resolver->addResolveTargetEntity(JsonLdMappingInterface::class, JsonLdMapping::class, []);
    $resolver->addResolveTargetEntity(JsonLdMappingTranslateInterface::class, JsonLdMappingTranslate::class, []);
    $resolver->addResolveTargetEntity(JsonLdMappingObjectInterface::class, JsonLdMappingObject::class, []);
    $eventManager = new EventManager();
    $eventManager->addEventListener([Events::loadClassMetadata, Events::onClassMetadataNotFound], $resolver);

    $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], $ormConfiguration);
    $this->doctrine = new DoctrineEntityManager($connection, $ormConfiguration, $eventManager);
    new SchemaTool($this->doctrine)->createSchema($this->doctrine->getMetadataFactory()->getAllMetadata());

    $this->dispatcher = new EventDispatcher();
    // The services of the bundle share one type of object (T): the managers are typed object, as in the container
    /** @var EntityManager<object> $pages */
    $pages = new EntityManager($this->doctrine, $this->dispatcher, Page::class);
    $this->pages = $pages;
    /** @var UrlParameterEntityManager<object> $urlParameters */
    $urlParameters = new UrlParameterEntityManager($this->doctrine, $this->dispatcher, UrlParameter::class);
    $this->urlParameters = $urlParameters;
    /** @var RedirectionEntityManager<object> $redirections */
    $redirections = new RedirectionEntityManager($this->doctrine, $this->dispatcher, Redirection::class);
    $this->redirections = $redirections;
    /** @var PasswordListEntityManager<object> $passwordLists */
    $passwordLists = new PasswordListEntityManager($this->doctrine, $this->dispatcher, PasswordList::class);
    $this->passwordLists = $passwordLists;

    // The mapping of entity-bundle, with the listener of the bundle on its initialisation
    $this->dispatcher->addListener(EntityMappingEvent::EVENT_AUSTRAL_ENTITY_INITIALISE_MAPPING, [new EntityMappingListener(), 'mapping']);
    $this->mapping = new Mapping($pages, new Debug(), $this->dispatcher, static fn (): EntitiesAttributes => new EntitiesAttributes($pages, new Debug()));
    $this->registry = new UrlObjectRegistry($this->mapping, $this->doctrine);

    $config = new Processor()->processConfiguration(new Configuration(), [$config]);
    if ([] === $config['languages'])
    {
      $config['languages'] = [self::DEFAULT_LANGUAGE];
    }
    $this->configuration = new SeoConfiguration($config);
    $this->requestStack = new RequestStack();
    $this->httpRequest = new HttpRequest(new HttpConfiguration($httpConfig + ['default_language' => self::DEFAULT_LANGUAGE]));
    $this->contextProvider = $contextProvider ?? new SingleSiteUrlContextProvider($this->requestStack, $this->httpRequest, $this->configuration);

    $this->redirectionGenerator = new RedirectionGenerator($this->redirections, $this->configuration);
    $this->pathAllocator = new PathAllocator($this->urlParameters);
    $this->generator = new UrlParameterGenerator($this->urlParameters, $this->contextProvider, $this->registry, $this->redirectionGenerator, $this->pathAllocator, $this->dispatcher);
    $this->index = new UrlIndex($this->urlParameters, $this->contextProvider, $this->registry, $cache);
    $this->doctrineListener = new DoctrineListener($this->generator, $this->registry, $this->index);
    $eventManager->addEventListener([Events::postLoad, Events::onFlush, Events::postFlush], $this->doctrineListener);
    $this->dispatcher->addListener(EntityManagerEvent::EVENT_DUPLICATE, [new EntityManagerListener($this->generator), 'duplicate']);
  }

  /**
   * context
   * The context of the single domain in a language.
   *
   * @param string $language
   *
   * @return UrlContext
   */
  public function context(string $language = self::DEFAULT_LANGUAGE): UrlContext
  {
    return new UrlContext(null, $language);
  }

  /**
   * page
   * A page persisted (saved by the next flush).
   *
   * @param string      $name
   * @param Page|null   $parent
   * @param string|null $slug
   *
   * @return Page
   */
  public function page(string $name, ?Page $parent = null, ?string $slug = null): Page
  {
    $page = new Page($name, $parent, $slug);
    $this->doctrine->persist($page);

    return $page;
  }

  /**
   * save
   * Writes the entities (the URLs are generated by the flush) and empties the unit of work: the next reads come from
   * the database.
   *
   * @return void
   */
  public function save(): void
  {
    $this->doctrine->flush();
    $this->doctrine->clear();
  }

  /**
   * url
   * The URL of an object saved in a context.
   *
   * @param object          $object
   * @param UrlContext|null $context
   *
   * @return UrlParameter|null
   */
  public function url(object $object, ?UrlContext $context = null): ?UrlParameter
  {
    $this->doctrine->clear();
    $urlParameter = $this->urlParameters->getRepository()?->retrieveByObject($this->registry->getObjectClass($object), $object->getId(), $context ?? $this->context());

    return $urlParameter instanceof UrlParameter ? $urlParameter : null;
  }

  /**
   * paths
   * The paths of the URLs of a context, by object name.
   *
   * @param UrlContext|null $context
   *
   * @return array<string, string>
   */
  public function paths(?UrlContext $context = null): array
  {
    $this->doctrine->clear();
    $paths = [];
    foreach ($this->urlParameters->getRepository()?->selectByContext($context ?? $this->context()) ?? [] as $urlParameter)
    {
      $paths[(string) $urlParameter->getName()] = $urlParameter->getPath();
    }
    ksort($paths);

    return $paths;
  }

  /**
   * redirections
   * The redirections of a context: "source => destination", the active ones only, or all of them with " (inactive)"
   * after the disabled ones.
   *
   * @param UrlContext|null $context
   * @param bool            $activeOnly
   *
   * @return list<string>
   */
  public function redirections(?UrlContext $context = null, bool $activeOnly = true): array
  {
    $this->doctrine->clear();
    $context ??= $this->context();
    $lines = [];
    foreach ($this->redirections->getRepository()?->findAll() ?? [] as $redirection)
    {
      if (!$redirection instanceof Redirection || !$redirection->getContext()->equals($context) || ($activeOnly && !$redirection->getIsActive()))
      {
        continue;
      }
      $line = "{$redirection->getUrlSource()} => {$redirection->getUrlDestination()}";
      $lines[] = $activeOnly ? $line : $line.($redirection->getIsActive() ? '' : ' (inactive)');
    }
    sort($lines);

    return $lines;
  }

  /**
   * passwordList
   * A password list saved, with a password by plain password.
   *
   * @param string       $name
   * @param list<string> $plainPasswords
   *
   * @return PasswordList
   */
  public function passwordList(string $name, array $plainPasswords = []): PasswordList
  {
    $passwordList = new PasswordList();
    $passwordList->setName($name);
    foreach ($plainPasswords as $plainPassword)
    {
      $password = new Password();
      $password->setLabel($plainPassword)->setPlainPassword($plainPassword);
      $passwordList->addPassword($password);
    }
    $this->doctrine->persist($passwordList);
    $this->doctrine->flush();

    return $passwordList;
  }

  /**
   * protect
   * Protects the URL of an object in a context (with password lists) and saves it.
   *
   * @param object             $object
   * @param list<PasswordList> $passwordLists
   * @param UrlContext|null    $context
   *
   * @return UrlParameter
   */
  public function protect(object $object, array $passwordLists = [], ?UrlContext $context = null): UrlParameter
  {
    $urlParameter = $this->url($object, $context);
    if (null === $urlParameter)
    {
      throw new \LogicException('The object has no URL.');
    }
    $urlParameter->setAccess(UrlAccess::Protected);
    foreach ($passwordLists as $passwordList)
    {
      $managed = $this->doctrine->find(PasswordList::class, $passwordList->getId());
      if ($managed instanceof PasswordList)
      {
        $urlParameter->addPasswordList($managed);
      }
    }
    $this->save();

    return $urlParameter;
  }
}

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

use Austral\EntityBundle\Event\EntityMappingEvent;
use Austral\EntityBundle\Mapping\EntityMapping;
use Austral\EntityFileBundle\Attribute\Path;
use Austral\EntityFileBundle\Attribute\UploadParameters;
use Austral\EntityFileBundle\File\Link\Generator as FileLinkGenerator;
use Austral\EntityFileBundle\File\Mapping\FieldFileMapping;
use Austral\SeoBundle\Context\UrlContextProviderInterface;
use Austral\SeoBundle\Entity\Interfaces\JsonLdMappingInterface;
use Austral\SeoBundle\Entity\Interfaces\UrlParameterInterface;
use Austral\SeoBundle\EntityManager\JsonLdMappingEntityManager;
use Austral\SeoBundle\Enum\JsonLdMappingTarget;
use Austral\SeoBundle\JsonLd\Catalog\JsonLdTypeInterface;
use Austral\SeoBundle\JsonLd\Catalog\JsonLdTypeRegistry;
use Austral\SeoBundle\JsonLd\JsonLdCollector;
use Austral\SeoBundle\JsonLd\JsonLdContext;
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
use Austral\SeoBundle\JsonLd\Variable\VariableScope;
use Austral\SeoBundle\Routing\UrlGenerator;
use Austral\SeoBundle\Routing\UrlResolver;
use Austral\SeoBundle\Seo\SeoMetadata;
use Austral\SeoBundle\Seo\SocialProfiles;
use Austral\SeoBundle\Tests\Fixtures\Entity\JsonLdMapping;
use Austral\SeoBundle\Tests\Fixtures\Entity\JsonLdMappingObject;
use Austral\SeoBundle\Tests\Fixtures\Entity\UrlParameter;
use Austral\SeoBundle\Tests\Fixtures\JsonLd\Entity\Recipe;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\RequestContext;

/**
 * The services of the JSON-LD set without code (catalog, variables, mappings, provider) on the services of SeoKit, the
 * entities of tests/Fixtures/JsonLd/Entity included: the order of the services and their arguments are those of
 * config/services.yaml. The requests run on https://www.site.test; the image of a recipe is a public picture, its
 * document a private file (as entity-file maps them).
 */
final class JsonLdKit
{
  /**
   * The 35 types of the catalog, in the order of config/services.yaml (the order of the select).
   */
  public const array TYPES = [
    Type\WebSiteType::class,
    Type\OrganizationType::class,
    Type\WebPageType::class,
    Type\BreadcrumbListType::class,
    Type\ArticleType::class,
    Type\ItemListType::class,
    Type\FaqPageType::class,
    Type\CourseType::class,
    Type\DatasetType::class,
    Type\DiscussionForumPostingType::class,
    Type\QuizType::class,
    Type\EmployerAggregateRatingType::class,
    Type\EventType::class,
    Type\ImageObjectType::class,
    Type\JobPostingType::class,
    Type\LocalBusinessType::class,
    Type\MathSolverType::class,
    Type\MovieType::class,
    Type\ProductType::class,
    Type\ProfilePageType::class,
    Type\QaPageType::class,
    Type\RecipeType::class,
    Type\ReviewType::class,
    Type\AggregateRatingType::class,
    Type\SoftwareApplicationType::class,
    Type\VacationRentalType::class,
    Type\VideoObjectType::class,
    Type\PersonType::class,
    Type\ServiceType::class,
    Type\PlaceType::class,
    Type\OfferType::class,
    Type\BrandType::class,
    Type\HowToType::class,
    Type\ClaimReviewType::class,
    Type\BookType::class,
  ];

  /**
   * @var SeoKit
   */
  public readonly SeoKit $seo;

  /**
   * @var UrlGenerator<object>
   */
  public readonly UrlGenerator $urlGenerator;

  /**
   * @var SiteVariables
   */
  public readonly SiteVariables $siteVariables;

  /**
   * @var ObjectVariableDiscoverer
   */
  public readonly ObjectVariableDiscoverer $discoverer;

  /**
   * @var VariableCatalog
   */
  public readonly VariableCatalog $catalog;

  /**
   * @var TemplateParser
   */
  public readonly TemplateParser $parser;

  /**
   * @var VariableResolver
   */
  public readonly VariableResolver $resolver;

  /**
   * @var JsonLdTypeRegistry
   */
  public readonly JsonLdTypeRegistry $registry;

  /**
   * @var JsonLdMappingEntityManager
   */
  public readonly JsonLdMappingEntityManager $mappings;

  /**
   * @var MappingResolver
   */
  public readonly MappingResolver $mappingResolver;

  /**
   * @var JsonLdItemList
   */
  public readonly JsonLdItemList $itemList;

  /**
   * @var ItemListLoader
   */
  public readonly ItemListLoader $itemListLoader;

  /**
   * @var JsonLdNodeBuilder
   */
  public readonly JsonLdNodeBuilder $builder;

  /**
   * @var MappedJsonLdProvider
   */
  public readonly MappedJsonLdProvider $provider;

  /**
   * @var JsonLdCollector
   */
  public readonly JsonLdCollector $collector;

  /**
   * @var SeoMetadata<object>
   */
  public readonly SeoMetadata $metadata;

  /**
   * JsonLdKit constructor
   *
   * @param array<string, mixed>                $config            configuration austral_seo
   * @param list<SiteVariableProviderInterface> $siteProviders     providers of the site by priority (before the one of seo-bundle)
   * @param UrlContextProviderInterface|null    $contextProvider   SingleSiteUrlContextProvider by default
   * @param FileLinkGenerator<object>|null      $fileLinkGenerator
   * @param LoggerInterface|null                $logger
   * @param list<ItemListResolverInterface>     $itemListResolvers resolvers of the lists of the pages, by priority
   */
  public function __construct(
    array $config = [],
    array $siteProviders = [],
    ?UrlContextProviderInterface $contextProvider = null,
    ?FileLinkGenerator $fileLinkGenerator = null,
    ?LoggerInterface $logger = null,
    array $itemListResolvers = [],
  ) {
    $this->seo = new SeoKit($config, $contextProvider, entityPaths: [__DIR__.'/JsonLd/Entity']);
    $kit = $this->seo;
    // The files of a recipe, mapped as entity-file does it (#[UploadParameters]): a public picture, a private file
    $kit->dispatcher->addListener(EntityMappingEvent::EVENT_AUSTRAL_ENTITY_INITIALISE_MAPPING, static function (EntityMappingEvent $event): void {
      $mapping = $event->getMapping();
      $entityMapping = $mapping->getEntityMapping(Recipe::class) ?? new EntityMapping(Recipe::class, 'recipe');
      foreach (['image' => [['image/jpeg', 'image/png'], UploadParameters::VISIBILITY_PUBLIC], 'privateDocument' => [['application/pdf'], UploadParameters::VISIBILITY_PRIVATE]] as $field => [$mimeTypes, $visibility])
      {
        $fieldMapping = new FieldFileMapping(new UploadParameters($field, mimeTypes: $mimeTypes, visibility: $visibility), new Path());
        $fieldMapping->setFieldname($field);
        $entityMapping->addFieldMapping($field, $fieldMapping);
      }
      $mapping->addEntityMapping(Recipe::class, $entityMapping);
    }, -100);

    $request = Request::create('https://www.site.test/page');
    $kit->requestStack->push($request);
    $router = TestRouter::create(new RequestContext()->fromRequest($request));
    $this->urlGenerator = new UrlGenerator($router, $kit->requestStack, $kit->index, $kit->contextProvider, $kit->registry, $kit->configuration);

    $this->siteVariables = new SiteVariables([...$siteProviders, new SeoSiteVariableProvider($kit->contextProvider, $this->urlGenerator)], $logger);
    $this->discoverer = new ObjectVariableDiscoverer($kit->doctrine, $kit->mapping, $kit->dispatcher);
    $this->catalog = new VariableCatalog($this->discoverer, $this->siteVariables);
    $this->parser = new TemplateParser();
    $this->resolver = new VariableResolver($this->catalog, $this->siteVariables, $fileLinkGenerator, null, $kit->index, $kit->registry, $kit->contextProvider);
    $types = [];
    foreach (self::TYPES as $class)
    {
      $types[] = match ($class)
      {
        Type\BreadcrumbListType::class => new Type\BreadcrumbListType($kit->index, $this->urlGenerator),
        Type\ItemListType::class => new Type\ItemListType($kit->index, $this->urlGenerator),
        default => new $class(),
      };
    }
    $this->registry = new JsonLdTypeRegistry($types, $kit->configuration);
    $mappings = new JsonLdMappingEntityManager($kit->doctrine, $kit->dispatcher, JsonLdMapping::class, $kit->requestStack, SeoKit::DEFAULT_LANGUAGE, JsonLdMappingObject::class);
    $this->mappings = $mappings;
    $this->mappingResolver = new MappingResolver($this->registry, $this->mappings, $this->parser, $this->catalog, $logger);
    $this->itemList = new JsonLdItemList();
    $this->itemListLoader = new ItemListLoader($this->itemList, $kit->index, $kit->registry, $this->discoverer, $kit->doctrine, $itemListResolvers, $logger);
    $this->builder = new JsonLdNodeBuilder($this->resolver, $this->catalog, $this->parser, $this->itemListLoader);
    $this->provider = new MappedJsonLdProvider($this->mappingResolver, $this->registry, $this->builder, $logger);
    $this->collector = new JsonLdCollector([$this->provider], $logger);
    $this->metadata = new SeoMetadata($kit->requestStack, new UrlResolver($kit->urlParameters, $kit->redirections, $kit->contextProvider, $kit->registry, $kit->doctrine), $kit->index, $this->urlGenerator, $kit->contextProvider, $fileLinkGenerator, new SocialProfiles($this->siteVariables), $this->collector, $logger);
  }

  /**
   * type
   * A type of the catalog by its key.
   *
   * @param string $key
   *
   * @return JsonLdTypeInterface
   */
  public function type(string $key): JsonLdTypeInterface
  {
    $type = $this->registry->get($key);
    if (null === $type)
    {
      throw new \LogicException("No JSON-LD type \"{$key}\".");
    }

    return $type;
  }

  /**
   * recipe
   * A recipe saved, with its URL.
   *
   * @param string $name
   *
   * @return Recipe
   */
  public function recipe(string $name): Recipe
  {
    $recipe = new Recipe($name);
    $this->seo->doctrine->persist($recipe);
    $this->seo->doctrine->flush();

    return $recipe;
  }

  /**
   * mapping
   * A mapping of the module "Structured data", saved with the fixed texts of the languages given (path => text, by
   * language). Its target, when it is not given: a URL with a URL, the site without class, a type of page otherwise
   * (every page of the type, or the pages chosen). A mapping of a URL saves its page as the module does (one page
   * chosen: the object of the URL).
   *
   * @param string                               $typeKey
   * @param string|null                          $objectClass
   * @param array<string, array<string, mixed>>  $values       the source of the properties by path
   * @param array<string, array<string, string>> $texts        language => path => text
   * @param UrlParameterInterface<object>|null   $urlParameter
   * @param string|null                          $domainId
   * @param bool                                 $enabled
   * @param string|null                          $subType
   * @param list<string>                         $objectIds    the pages chosen of a type of page (identifiers of objects)
   * @param JsonLdMappingTarget|null             $target
   *
   * @return JsonLdMapping
   */
  public function mapping(string $typeKey, ?string $objectClass, array $values = [], array $texts = [], ?UrlParameterInterface $urlParameter = null, ?string $domainId = null, bool $enabled = true, ?string $subType = null, array $objectIds = [], ?JsonLdMappingTarget $target = null): JsonLdMapping
  {
    $languages = array_keys($texts) ?: [SeoKit::DEFAULT_LANGUAGE];
    $mapping = $this->mappings->createByLanguage($languages[0]);
    self::assertMapping($mapping);
    $mapping->setTarget($target ?? match (true)
    {
      null !== $urlParameter => JsonLdMappingTarget::Url,
      null === $objectClass => JsonLdMappingTarget::Site,
      default => JsonLdMappingTarget::ObjectClass,
    });
    $mapping->setObjectClass($objectClass);
    if (null !== $urlParameter)
    {
      // A line of a URL: the class of the URL (setUrlParameter() copies it) and its page
      $managed = $this->seo->doctrine->find(UrlParameter::class, $urlParameter->getId());
      $mapping->setUrlParameter($managed instanceof UrlParameter ? $managed : $urlParameter);
      $objectIds = [(string) $urlParameter->getObjectId()];
    }
    $this->mappings->setObjectIds($mapping, $objectIds);
    $mapping->setTypeKey($typeKey)->setDomainId($domainId)->setIsEnabled($enabled)->setSubType($subType)->setPropertyValues($values);
    foreach ($texts as $language => $languageTexts)
    {
      $mapping->setCurrentLanguage($language);
      if (null === $mapping->getTranslateByLanguage($language))
      {
        $mapping->createNewTranslateByLanguage();
      }
      foreach ($languageTexts as $path => $text)
      {
        $mapping->setText($path, $text);
      }
    }
    $this->seo->doctrine->persist($mapping);
    $this->seo->doctrine->flush();

    return $mapping;
  }

  /**
   * page
   * The JSON-LD context of the page of a URL (as SeoMetadata gives it to the providers).
   *
   * @param UrlParameterInterface<object>|null $urlParameter
   *
   * @return JsonLdContext
   */
  public function page(?UrlParameterInterface $urlParameter): JsonLdContext
  {
    $this->metadata->reset();
    if (null !== $urlParameter)
    {
      $this->metadata->setUrlParameter($urlParameter);
    }

    return $this->metadata->getJsonLdContext();
  }

  /**
   * scope
   * The variables of the page of a URL and of its object.
   *
   * @param UrlParameterInterface<object>|null $urlParameter
   *
   * @return VariableScope
   */
  public function scope(?UrlParameterInterface $urlParameter): VariableScope
  {
    $page = $this->page($urlParameter);
    $class = $urlParameter?->getObjectClass();

    return new VariableScope($page, $page->getObject(), null !== $class && class_exists($class) ? $class : null);
  }

  /**
   * graph
   * The decoded JSON-LD of the page of a URL (null without node), read again after a reset of the services of a
   * request.
   *
   * @param UrlParameterInterface<object>|null $urlParameter
   *
   * @return array<string, mixed>|null
   */
  public function graph(?UrlParameterInterface $urlParameter): ?array
  {
    $this->resetRequest();
    $this->metadata->reset();
    if (null !== $urlParameter)
    {
      $this->metadata->setUrlParameter($urlParameter);
    }
    $json = $this->metadata->getJsonLd();
    if (null === $json)
    {
      return null;
    }
    $graph = json_decode($json, true, 512, \JSON_THROW_ON_ERROR);

    return \is_array($graph) ? $graph : null;
  }

  /**
   * nodes
   * The nodes of the graph of a page, by their type.
   *
   * @param UrlParameterInterface<object>|null $urlParameter
   *
   * @return array<string, array<string, mixed>>
   */
  public function nodes(?UrlParameterInterface $urlParameter): array
  {
    $nodes = [];
    foreach ($this->graph($urlParameter)['@graph'] ?? [] as $node)
    {
      if (\is_array($node) && \is_string($node['@type'] ?? null))
      {
        $nodes[$node['@type']] = $node;
      }
    }

    return $nodes;
  }

  /**
   * resetRequest
   * kernel.reset between two requests: the services with a state of the request.
   *
   * @return void
   */
  public function resetRequest(): void
  {
    $this->mappingResolver->reset();
    $this->itemList->reset();
    $this->siteVariables->reset();
    $this->collector->reset();
    $this->seo->doctrine->clear();
  }

  /**
   * assertMapping
   *
   * @param JsonLdMappingInterface $mapping
   *
   * @return void
   *
   * @phpstan-assert JsonLdMapping $mapping
   */
  private static function assertMapping(JsonLdMappingInterface $mapping): void
  {
    if (!$mapping instanceof JsonLdMapping)
    {
      throw new \LogicException('The mapping of the tests is '.JsonLdMapping::class.'.');
    }
  }
}

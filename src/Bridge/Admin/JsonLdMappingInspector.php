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

namespace Austral\SeoBundle\Bridge\Admin;

use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Context\UrlContextProviderInterface;
use Austral\SeoBundle\Entity\Interfaces\JsonLdMappingInterface;
use Austral\SeoBundle\Entity\Interfaces\UrlParameterInterface;
use Austral\SeoBundle\EntityManager\UrlParameterEntityManager;
use Austral\SeoBundle\Enum\JsonLdMappingTarget;
use Austral\SeoBundle\Index\IndexedUrl;
use Austral\SeoBundle\Index\UrlIndex;
use Austral\SeoBundle\JsonLd\Catalog\JsonLdTypeRegistry;
use Austral\SeoBundle\JsonLd\JsonLdCollector;
use Austral\SeoBundle\JsonLd\JsonLdContext;
use Austral\SeoBundle\JsonLd\Mapping\BuiltNode;
use Austral\SeoBundle\JsonLd\Mapping\JsonLdNodeBuilder;
use Austral\SeoBundle\JsonLd\Mapping\MappingResolver;
use Austral\SeoBundle\JsonLd\Mapping\MappingRow;
use Austral\SeoBundle\JsonLd\Variable\VariableScope;
use Austral\SeoBundle\Routing\UrlGenerator;
use Austral\SeoBundle\Routing\UrlResolver;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Austral Json Ld Mapping Inspector.
 *
 * The checks of a mapping in the module "Structured data", on the pages of its target (targetUrls()): every page of
 * the site, every page of a class, the pages chosen (all their languages and URLs) or one URL, in its domain:
 * - preview(): the JSON-LD of the mapping built on a real page (the URL of the mapping, else the first published page
 *   of its target, the homepage first for a mapping of the site), its required properties without value, and the link
 *   to the test of the rich results of Google for that page; a mapping of pages chosen is shown over the mappings of
 *   every page of its class (and of the site), a mapping of a URL over the mappings of its object;
 * - pageCount(): the number of pages concerned (the objects with a published and public URL of its target in its
 *   domain, a page counted once whatever its languages; 1 for a URL), read in the index of the URLs without query,
 *   counted once by domain for every class (list of the module); the pages without object (search, controllers of the
 *   application) are not in the index, never counted;
 * - statistics(): the number of pages concerned and the number of them with a required property without value,
 *   checked on the first STATISTICS_LIMIT pages of each context (by class of these pages: two queries, the URLs and
 *   their objects), kept for the request; computed on demand only (form of a mapping), never for the rows of the list;
 * - objectLabel(): the name (else the path) of the first URL of an object, for the list of the module.
 * Nothing is saved.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class JsonLdMappingInspector implements ResetInterface
{
  /**
   * Test of the rich results of Google, the URL of the page added.
   */
  public const string GOOGLE_TEST_URL = 'https://search.google.com/test/rich-results?url=';

  /**
   * Pages checked by context for the number of pages with a required property without value.
   */
  public const int STATISTICS_LIMIT = 50;

  /**
   * @var array<string, array{pages: int, missing: int, truncated: bool}> statistics by mapping
   */
  private array $statistics = [];

  /**
   * @var array<string, array<string, int>> numbers of objects with a published and public URL by domain, then by class
   */
  private array $pageCounts = [];

  /**
   * JsonLdMappingInspector constructor
   *
   * @param JsonLdTypeRegistry                $typeRegistry
   * @param MappingResolver                   $mappingResolver
   * @param JsonLdNodeBuilder                 $nodeBuilder
   * @param UrlParameterEntityManager<object> $urlParameterEntityManager
   * @param UrlIndex<object>                  $urlIndex
   * @param UrlGenerator<object>              $urlGenerator
   * @param UrlResolver<object>               $urlResolver
   * @param UrlContextProviderInterface       $urlContextProvider
   * @param EntityManagerInterface            $entityManager
   */
  public function __construct(
    private readonly JsonLdTypeRegistry $typeRegistry,
    private readonly MappingResolver $mappingResolver,
    private readonly JsonLdNodeBuilder $nodeBuilder,
    private readonly UrlParameterEntityManager $urlParameterEntityManager,
    private readonly UrlIndex $urlIndex,
    private readonly UrlGenerator $urlGenerator,
    private readonly UrlResolver $urlResolver,
    private readonly UrlContextProviderInterface $urlContextProvider,
    private readonly EntityManagerInterface $entityManager,
  ) {
  }

  /**
   * preview
   * The JSON-LD of a mapping on a real page; null when its type is unknown or no page can show it.
   *
   * @param JsonLdMappingInterface $mapping
   *
   * @return array{json: string, missing: list<string>, url: string|null, testUrl: string|null}|null
   *
   * @throws \JsonException when the node cannot be encoded
   */
  public function preview(JsonLdMappingInterface $mapping): ?array
  {
    $urlParameter = $mapping->getUrlParameter() ?? $this->firstUrlParameter($mapping);
    if (null === $urlParameter)
    {
      return null;
    }
    $built = $this->build($mapping, $urlParameter, null);
    if (null === $built)
    {
      return null;
    }
    $url = $this->pageUrl($urlParameter);
    $json = null !== $built->node ? json_encode(['@context' => 'https://schema.org'] + $built->node, JsonLdCollector::JSON_FLAGS | \JSON_PRETTY_PRINT) : '';

    return [
      'json' => $json,
      'missing' => $built->missing,
      'url' => $url,
      'testUrl' => null !== $url && $urlParameter->isPublished() ? self::GOOGLE_TEST_URL.rawurlencode($url) : null,
    ];
  }

  /**
   * statistics
   * The number of pages of a mapping and the number of them with a required property without value.
   *
   * @param JsonLdMappingInterface $mapping
   *
   * @return array{pages: int, missing: int, truncated: bool}
   */
  public function statistics(JsonLdMappingInterface $mapping): array
  {
    return $this->statistics[$mapping->getId()] ??= $this->computeStatistics($mapping);
  }

  /**
   * pageCount
   * The number of pages of a mapping (index of the URLs, no query): the objects with a published and public URL in
   * the contexts of the domain of the mapping, a page counted once whatever its languages and URLs:
   * - a URL: 1 (0 without URL yet);
   * - pages chosen: those of its pages;
   * - a class: the objects of the class;
   * - the site: every object.
   *
   * @param JsonLdMappingInterface $mapping
   *
   * @return int
   */
  public function pageCount(JsonLdMappingInterface $mapping): int
  {
    if (JsonLdMappingTarget::Url === $mapping->getTarget())
    {
      return null !== $mapping->getUrlParameter() ? 1 : 0;
    }
    $class = JsonLdMappingTarget::Site !== $mapping->getTarget() ? $mapping->getObjectClass() : null;
    if (null !== $class && [] !== $mapping->getObjectIds())
    {
      $pages = [];
      foreach ($this->targetUrls($mapping) as $url)
      {
        if ($url->isPublished() && !$url->isProtected())
        {
          $pages[$url->objectId] = true;
        }
      }

      return \count($pages);
    }
    $key = $mapping->getDomainId() ?? '';
    if (!isset($this->pageCounts[$key]))
    {
      $objects = [];
      foreach ($this->contexts($mapping) as $context)
      {
        foreach ($this->urlIndex->all($context) as $indexedUrl)
        {
          if ($indexedUrl->isPublished() && !$indexedUrl->isProtected())
          {
            $objects[$indexedUrl->objectClass][$indexedUrl->objectId] = true;
          }
        }
      }
      $this->pageCounts[$key] = array_map(\count(...), $objects);
    }

    return null !== $class ? $this->pageCounts[$key][$class] ?? 0 : array_sum($this->pageCounts[$key]);
  }

  /**
   * objectLabel
   * The name of an object: the name of its first URL in the index, else its path, else its identifier.
   *
   * @param string $class
   * @param string $objectId
   *
   * @return string
   */
  public function objectLabel(string $class, string $objectId): string
  {
    foreach ($this->urlContextProvider->getContexts() as $context)
    {
      $indexedUrl = $this->urlIndex->find($class, $objectId, $context);
      if (null !== $indexedUrl)
      {
        return null !== $indexedUrl->name && '' !== $indexedUrl->name ? $indexedUrl->name : '/'.$indexedUrl->path;
      }
    }

    return $objectId;
  }

  /**
   * {@inheritDoc}
   */
  public function reset(): void
  {
    $this->statistics = [];
    $this->pageCounts = [];
  }

  /**
   * computeStatistics
   *
   * @param JsonLdMappingInterface $mapping
   *
   * @return array{pages: int, missing: int, truncated: bool}
   */
  private function computeStatistics(JsonLdMappingInterface $mapping): array
  {
    if (JsonLdMappingTarget::Url === $mapping->getTarget())
    {
      $urlParameter = $mapping->getUrlParameter();
      $built = null !== $urlParameter ? $this->build($mapping, $urlParameter, null) : null;

      return ['pages' => null !== $urlParameter ? 1 : 0, 'missing' => null !== $built && !$built->isComplete() ? 1 : 0, 'truncated' => false];
    }
    $class = $mapping->getObjectClass();
    if ((null !== $class && !class_exists($class)) || !$this->typeRegistry->has((string) $mapping->getTypeKey()))
    {
      return ['pages' => 0, 'missing' => 0, 'truncated' => false];
    }
    $byContext = [];
    foreach ($this->targetUrls($mapping) as $indexedUrl)
    {
      if ($indexedUrl->isPublished() && !$indexedUrl->isProtected())
      {
        $byContext[$indexedUrl->context->getKey()][] = $indexedUrl;
      }
    }
    $pages = 0;
    $missing = 0;
    $truncated = false;
    foreach ($byContext as $indexedUrls)
    {
      $pages += \count($indexedUrls);
      $truncated = $truncated || \count($indexedUrls) > self::STATISTICS_LIMIT;
      $byClass = [];
      foreach (\array_slice($indexedUrls, 0, self::STATISTICS_LIMIT) as $indexedUrl)
      {
        $byClass[$indexedUrl->objectClass][] = $indexedUrl;
      }
      foreach ($byClass as $objectClass => $classUrls)
      {
        if (!class_exists($objectClass))
        {
          continue;
        }
        $urlParameters = $this->urlParameterEntityManager->getRepository()?->selectByIds($classUrls[0]->context, $objectClass, array_map(static fn (IndexedUrl $url): string => $url->id, $classUrls)) ?? [];
        $objects = $this->objects($objectClass, array_map(static fn (IndexedUrl $url): string => $url->objectId, $classUrls));
        foreach ($urlParameters as $one)
        {
          $built = $this->build($mapping, $one, $objects[(string) $one->getObjectId()] ?? null);
          if (null !== $built && !$built->isComplete())
          {
            ++$missing;
          }
        }
      }
    }

    return ['pages' => $pages, 'missing' => $missing, 'truncated' => $truncated];
  }

  /**
   * build
   * The node of a mapping on a page, null when its type is unknown or disabled.
   *
   * @param JsonLdMappingInterface        $mapping
   * @param UrlParameterInterface<object> $urlParameter
   * @param object|null                   $object       The object of the page when it is already loaded
   *
   * @return BuiltNode|null
   */
  private function build(JsonLdMappingInterface $mapping, UrlParameterInterface $urlParameter, ?object $object): ?BuiltNode
  {
    $type = $this->typeRegistry->get((string) $mapping->getTypeKey());
    if (null === $type)
    {
      return null;
    }
    $context = $urlParameter->getContext();
    $objectClass = $urlParameter->getObjectClass();
    $row = MappingRow::fromEntity($mapping, $context->language);
    $target = $mapping->getTarget();
    if (null !== $objectClass && (JsonLdMappingTarget::Url === $target || (JsonLdMappingTarget::ObjectClass === $target && [] !== $mapping->getObjectIds())))
    {
      // The mapping over the level above it: every page of the class for pages chosen, the object for a URL
      $base = JsonLdMappingTarget::Url === $target
        ? $this->mappingResolver->resolveObject($objectClass, $urlParameter->getObjectId(), $context->domainId, $context->language)
        : $this->mappingResolver->resolveClass($objectClass, $context->domainId, $context->language);
      $baseRow = $base[$row->typeKey] ?? null;
      $row = null !== $baseRow ? $baseRow->withOverrides($row) : $row;
    }
    $jsonLdContext = new JsonLdContext(
      $context,
      $urlParameter,
      $this->urlIndex->findById($urlParameter->getId(), $context, false),
      '' === $urlParameter->getPath(),
      $this->pageUrl($urlParameter),
      $this->urlGenerator->generateByPath('', $context, null, [], UrlGeneratorInterface::ABSOLUTE_URL),
      null !== $object ? static fn (): object => $object : fn (): ?object => $this->urlResolver->resolveObject($urlParameter),
    );
    // A mapping of the site: the variables of the page and of the site only, as on the pages (MappedJsonLdProvider)
    $scope = $row->isOfSite()
      ? new VariableScope($jsonLdContext)
      : new VariableScope($jsonLdContext, $jsonLdContext->getObject(), null !== $objectClass && class_exists($objectClass) ? $objectClass : null);

    return $this->nodeBuilder->build($type, $row, $scope);
  }

  /**
   * firstUrlParameter
   * The first published and public page of the target of a mapping in its domain (the homepage first for a mapping of
   * the site), else its first page.
   *
   * @param JsonLdMappingInterface $mapping
   *
   * @return UrlParameterInterface<object>|null
   */
  private function firstUrlParameter(JsonLdMappingInterface $mapping): ?UrlParameterInterface
  {
    $first = null;
    $published = null;
    foreach ($this->targetUrls($mapping) as $indexedUrl)
    {
      $first ??= $indexedUrl;
      if (!$indexedUrl->isPublished() || $indexedUrl->isProtected())
      {
        continue;
      }
      $published ??= $indexedUrl;
      if (JsonLdMappingTarget::Site !== $mapping->getTarget() || $indexedUrl->isHomepage())
      {
        $published = $indexedUrl;
        break;
      }
    }
    $indexedUrl = $published ?? $first;
    $urlParameter = null !== $indexedUrl ? $this->urlParameterEntityManager->retrieveById($indexedUrl->id) : null;

    return $urlParameter instanceof UrlParameterInterface ? $urlParameter : null;
  }

  /**
   * targetUrls
   * The pages of the target of a mapping in its contexts, from the index: every URL for the site, the URLs of a class,
   * the URLs of the pages chosen or of the page of a mapping of a URL (one by context at most for each).
   *
   * @param JsonLdMappingInterface $mapping
   *
   * @return list<IndexedUrl>
   */
  private function targetUrls(JsonLdMappingInterface $mapping): array
  {
    $class = JsonLdMappingTarget::Site !== $mapping->getTarget() ? $mapping->getObjectClass() : null;
    $objectIds = null !== $class ? $mapping->getObjectIds() : [];
    $urls = [];
    foreach ($this->contexts($mapping) as $context)
    {
      if ([] !== $objectIds)
      {
        foreach ($objectIds as $objectId)
        {
          $indexedUrl = $this->urlIndex->find($class, $objectId, $context);
          if (null !== $indexedUrl)
          {
            $urls[] = $indexedUrl;
          }
        }
        continue;
      }
      foreach ($this->urlIndex->all($context) as $indexedUrl)
      {
        if (null === $class || $indexedUrl->objectClass === $class)
        {
          $urls[] = $indexedUrl;
        }
      }
    }

    return $urls;
  }

  /**
   * contexts
   * The contexts of a mapping: every context, or the contexts of its domain.
   *
   * @param JsonLdMappingInterface $mapping
   *
   * @return list<UrlContext>
   */
  private function contexts(JsonLdMappingInterface $mapping): array
  {
    $domainId = $mapping->getDomainId();

    return array_values(array_filter($this->urlContextProvider->getContexts(), static fn (UrlContext $context): bool => null === $domainId || $context->domainId === $domainId));
  }

  /**
   * objects
   * The objects of a class by identifier, in one query.
   *
   * @param class-string $class
   * @param list<string> $ids
   *
   * @return array<string, object>
   */
  private function objects(string $class, array $ids): array
  {
    $metadata = $this->entityManager->getClassMetadata($class);
    $identifier = $metadata->getSingleIdentifierFieldName();
    $objects = [];
    foreach ($this->entityManager->getRepository($class)->findBy([$identifier => $ids]) as $object)
    {
      $id = $metadata->getIdentifierValues($object)[$identifier] ?? null;
      if (\is_scalar($id))
      {
        $objects[(string) $id] = $object;
      }
    }

    return $objects;
  }

  /**
   * pageUrl
   * The absolute URL of a page.
   *
   * @param UrlParameterInterface<object> $urlParameter
   *
   * @return string|null
   */
  private function pageUrl(UrlParameterInterface $urlParameter): ?string
  {
    return $this->urlGenerator->generate($urlParameter, [], null, UrlGeneratorInterface::ABSOLUTE_URL);
  }
}

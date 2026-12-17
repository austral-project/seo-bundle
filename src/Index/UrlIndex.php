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

namespace Austral\SeoBundle\Index;

use Austral\Contracts\Enum\PublicationStatus;
use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Context\UrlContextProviderInterface;
use Austral\SeoBundle\EntityManager\UrlParameterEntityManager;
use Austral\SeoBundle\Enum\UrlAccess;
use Austral\SeoBundle\Mapping\UrlObjectRegistry;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\Cache\TagAwareCacheInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Austral Url Index.
 *
 * The compact index of the URLs of a context: "<class>::<id>" => [id, path, name, status, effective access, password
 * lists], without entity. A context is loaded at its first use in the request (one query, two with the password
 * lists), kept in the tag-aware pool of cache-bundle (austral_cache.render) when the cache is enabled, and dropped
 * when a URL or a password list is saved (DoctrineListener calls invalidate()).
 *
 * The effective access is computed when a context is loaded: a URL under a protected URL (path "<parent>/...") is
 * protected by the password lists of its nearest protected parent.
 *
 * @template T of object
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class UrlIndex implements ResetInterface
{
  /**
   * Tag of every context of the index in the cache.
   */
  public const string CACHE_TAG = 'austral_seo.index';

  /**
   * Values of a URL in the index.
   */
  private const int ROW_ID = 0;
  private const int ROW_OBJECT_CLASS = 1;
  private const int ROW_OBJECT_ID = 2;
  private const int ROW_PATH = 3;
  private const int ROW_NAME = 4;
  private const int ROW_STATUS = 5;
  private const int ROW_ACCESS = 6;
  private const int ROW_PASSWORD_LISTS = 7;

  /**
   * @var array<string, array{objects: array<string, list<mixed>>, ids: array<string, string>}> loaded contexts by key
   */
  private array $contexts = [];

  /**
   * UrlIndex constructor
   *
   * @param UrlParameterEntityManager<T> $urlParameterEntityManager
   * @param UrlContextProviderInterface  $urlContextProvider
   * @param UrlObjectRegistry<T>         $urlObjectRegistry
   * @param TagAwareCacheInterface|null  $cache                     null without cache (austral_cache.enabled: false)
   */
  public function __construct(
    private readonly UrlParameterEntityManager $urlParameterEntityManager,
    private readonly UrlContextProviderInterface $urlContextProvider,
    private readonly UrlObjectRegistry $urlObjectRegistry,
    private readonly ?TagAwareCacheInterface $cache = null,
  ) {
  }

  /**
   * find
   * The URL of an object in a context, the current one by default.
   *
   * @param string          $objectClass
   * @param string          $objectId
   * @param UrlContext|null $context
   *
   * @return IndexedUrl|null
   */
  public function find(string $objectClass, string $objectId, ?UrlContext $context = null): ?IndexedUrl
  {
    $context ??= $this->urlContextProvider->getCurrentContext();
    $row = $this->load($context)['objects'][$this->objectKey($objectClass, $objectId)] ?? null;

    return null !== $row ? $this->indexedUrl($row, $context) : null;
  }

  /**
   * findByObject
   * The URL of an entity in a context, the current one by default.
   *
   * @param object          $object
   * @param UrlContext|null $context
   *
   * @return IndexedUrl|null
   */
  public function findByObject(object $object, ?UrlContext $context = null): ?IndexedUrl
  {
    if (!method_exists($object, 'getId'))
    {
      return null;
    }
    $id = $object->getId();

    return \is_scalar($id) ? $this->find($this->urlObjectRegistry->getObjectClass($object), (string) $id, $context) : null;
  }

  /**
   * findById
   * A URL by its identifier: in the context given (the current one by default), then in the other contexts.
   *
   * @param string          $urlParameterId
   * @param UrlContext|null $context
   * @param bool            $otherContexts  false to search in the context only
   *
   * @return IndexedUrl|null
   */
  public function findById(string $urlParameterId, ?UrlContext $context = null, bool $otherContexts = true): ?IndexedUrl
  {
    $context ??= $this->urlContextProvider->getCurrentContext();
    $contexts = [$context];
    foreach ($otherContexts ? $this->urlContextProvider->getContexts() : [] as $other)
    {
      if (!$other->equals($context))
      {
        $contexts[] = $other;
      }
    }
    foreach ($contexts as $one)
    {
      $index = $this->load($one);
      $objectKey = $index['ids'][$urlParameterId] ?? null;
      if (null !== $objectKey)
      {
        return $this->indexedUrl($index['objects'][$objectKey], $one);
      }
    }

    return null;
  }

  /**
   * findByPath
   * The URL of a path in a context, from the index.
   *
   * @param UrlContext $context
   * @param string     $path
   *
   * @return IndexedUrl|null
   */
  public function findByPath(UrlContext $context, string $path): ?IndexedUrl
  {
    foreach ($this->load($context)['objects'] as $row)
    {
      if ($row[self::ROW_PATH] === $path)
      {
        return $this->indexedUrl($row, $context);
      }
    }

    return null;
  }

  /**
   * getAlternates
   * The URLs of the same object in the other languages of its domain (hreflang), in the order of the contexts.
   *
   * @param IndexedUrl $indexedUrl
   *
   * @return list<IndexedUrl>
   */
  public function getAlternates(IndexedUrl $indexedUrl): array
  {
    $alternates = [];
    foreach ($this->urlContextProvider->getContexts() as $context)
    {
      if ($context->domainId !== $indexedUrl->context->domainId || $context->equals($indexedUrl->context))
      {
        continue;
      }
      if ($alternate = $this->find($indexedUrl->objectClass, $indexedUrl->objectId, $context))
      {
        $alternates[] = $alternate;
      }
    }

    return $alternates;
  }

  /**
   * all
   * Every URL of a context, by path.
   *
   * @param UrlContext $context
   *
   * @return list<IndexedUrl>
   */
  public function all(UrlContext $context): array
  {
    $urls = [];
    foreach ($this->load($context)['objects'] as $row)
    {
      $urls[] = $this->indexedUrl($row, $context);
    }

    return $urls;
  }

  /**
   * loader
   * The loader given to the objects (UrlParameterTrait): their URL in a context, from the index.
   *
   * @return \Closure(object, UrlContext|null): (IndexedUrl|null)
   */
  public function loader(): \Closure
  {
    return fn (object $object, ?UrlContext $context = null): ?IndexedUrl => $this->findByObject($object, $context);
  }

  /**
   * invalidate
   * Drops the loaded contexts and the contexts kept in the cache.
   *
   * @return void
   */
  public function invalidate(): void
  {
    $this->contexts = [];
    $this->cache?->invalidateTags([self::CACHE_TAG]);
  }

  /**
   * {@inheritDoc}
   */
  public function reset(): void
  {
    $this->contexts = [];
  }

  /**
   * load
   * The index of a context, from the memory, the cache or the database.
   *
   * @param UrlContext $context
   *
   * @return array{objects: array<string, list<mixed>>, ids: array<string, string>}
   */
  private function load(UrlContext $context): array
  {
    $key = $context->getKey();
    if (!isset($this->contexts[$key]))
    {
      if (null !== $this->cache)
      {
        $this->contexts[$key] = $this->cache->get(self::CACHE_TAG.'.'.$key, function (ItemInterface $item) use ($context): array {
          $item->tag([self::CACHE_TAG]);

          return $this->build($context);
        });
      }
      else
      {
        $this->contexts[$key] = $this->build($context);
      }
    }

    return $this->contexts[$key];
  }

  /**
   * build
   * The index of a context from the database, with the effective access of each URL.
   *
   * @param UrlContext $context
   *
   * @return array{objects: array<string, list<mixed>>, ids: array<string, string>}
   */
  private function build(UrlContext $context): array
  {
    $repository = $this->urlParameterEntityManager->getRepository();
    if (null === $repository)
    {
      return ['objects' => [], 'ids' => []];
    }
    $passwordListsById = [];
    foreach ($repository->selectIndexPasswordLists($context) as $row)
    {
      $passwordListsById[(string) $row['id']][] = (string) $row['passwordListId'];
    }

    $objects = [];
    $ids = [];
    /** @var array<string, array{0: string, 1: list<string>}> $effectiveByPath access and lists by path */
    $effectiveByPath = [];
    // Ordered by path: a parent comes before its children
    foreach ($repository->selectIndexRows($context) as $row)
    {
      $id = (string) $row['id'];
      $path = (string) $row['path'];
      $access = $this->enumValue($row['access'], UrlAccess::Public->value);
      $lists = $passwordListsById[$id] ?? [];
      if (UrlAccess::Protected->value !== $access)
      {
        $parent = $this->protectedParent($path, $effectiveByPath);
        if (null !== $parent)
        {
          [$access, $lists] = $parent;
        }
      }
      if ('' !== $path)
      {
        $effectiveByPath[$path] = [$access, $lists];
      }
      $objectKey = $this->objectKey((string) $row['objectClass'], (string) $row['objectId']);
      $objects[$objectKey] = [
        self::ROW_ID => $id,
        self::ROW_OBJECT_CLASS => (string) $row['objectClass'],
        self::ROW_OBJECT_ID => (string) $row['objectId'],
        self::ROW_PATH => $path,
        self::ROW_NAME => null !== $row['name'] ? (string) $row['name'] : null,
        self::ROW_STATUS => $this->enumValue($row['status'], PublicationStatus::Unpublished->value),
        self::ROW_ACCESS => $access,
        self::ROW_PASSWORD_LISTS => $lists,
      ];
      $ids[$id] = $objectKey;
    }

    return ['objects' => $objects, 'ids' => $ids];
  }

  /**
   * protectedParent
   * The effective access of the nearest protected parent of a path, null when no parent is protected.
   *
   * @param string                                           $path
   * @param array<string, array{0: string, 1: list<string>}> $effectiveByPath
   *
   * @return array{0: string, 1: list<string>}|null
   */
  private function protectedParent(string $path, array $effectiveByPath): ?array
  {
    $parentPath = $path;
    while (false !== ($position = strrpos($parentPath, '/')))
    {
      $parentPath = substr($parentPath, 0, $position);
      $effective = $effectiveByPath[$parentPath] ?? null;
      if (null !== $effective)
      {
        // The nearest known parent holds the access inherited from its own parents
        return UrlAccess::Protected->value === $effective[0] ? $effective : null;
      }
    }

    return null;
  }

  /**
   * enumValue
   * The value of an enumeration column read in an array result (an enum or its value).
   *
   * @param mixed  $value
   * @param string $default
   *
   * @return string
   */
  private function enumValue(mixed $value, string $default): string
  {
    return match (true)
    {
      $value instanceof \BackedEnum => (string) $value->value,
      \is_string($value) && '' !== $value => $value,
      default => $default,
    };
  }

  /**
   * objectKey
   * Key of an object in the index.
   *
   * @param string $objectClass
   * @param string $objectId
   *
   * @return string
   */
  private function objectKey(string $objectClass, string $objectId): string
  {
    return "{$objectClass}::{$objectId}";
  }

  /**
   * indexedUrl
   *
   * @param list<mixed> $row
   * @param UrlContext  $context
   *
   * @return IndexedUrl
   */
  private function indexedUrl(array $row, UrlContext $context): IndexedUrl
  {
    /** @var class-string $objectClass */
    $objectClass = (string) $row[self::ROW_OBJECT_CLASS];
    /** @var list<string> $lists */
    $lists = $row[self::ROW_PASSWORD_LISTS];

    return new IndexedUrl(
      (string) $row[self::ROW_ID],
      $objectClass,
      (string) $row[self::ROW_OBJECT_ID],
      $context,
      (string) $row[self::ROW_PATH],
      null !== $row[self::ROW_NAME] ? (string) $row[self::ROW_NAME] : null,
      PublicationStatus::tryFrom((string) $row[self::ROW_STATUS]) ?? PublicationStatus::Unpublished,
      UrlAccess::tryFrom((string) $row[self::ROW_ACCESS]) ?? UrlAccess::Public,
      $lists,
    );
  }
}

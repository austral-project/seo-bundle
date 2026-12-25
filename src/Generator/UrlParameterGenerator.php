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

namespace Austral\SeoBundle\Generator;

use Austral\Contracts\Entity\EntityInterface;
use Austral\Contracts\Enum\PublicationStatus;
use Austral\Contracts\Translate\TranslateMasterInterface;
use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Context\UrlContextProviderInterface;
use Austral\SeoBundle\Entity\Interfaces\RedirectionInterface;
use Austral\SeoBundle\Entity\Interfaces\TreePageInterface;
use Austral\SeoBundle\Entity\Interfaces\UrlParameterInterface;
use Austral\SeoBundle\EntityManager\UrlParameterEntityManager;
use Austral\SeoBundle\Event\TreePageParentEvent;
use Austral\SeoBundle\Exception\InvalidTreePageParentException;
use Austral\SeoBundle\Mapping\UrlObjectRegistry;
use Austral\SeoBundle\Mapping\UrlParameterMapping;
use Austral\ToolsBundle\AustralTools;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Austral UrlParameter Generator.
 *
 * Generates the URLs of the objects with #[UrlParameterObject], only when they are written (DoctrineListener, the
 * command austral:seo:generate), never when they are read:
 * - one URL by context of the object (UrlContextProviderInterface::getObjectContexts()), only in the languages of
 *   its translations for a translated object;
 * - the name comes from methodUrlName, the last segment (pathLast) from methodGenerateLastPath when it is empty;
 * - each URL (one by context: domain + language) has its own last segment: when it is created, the segment is made
 *   from the object, the same in every context, then made unique in its context ("-2", "-3"... added when the path
 *   is taken, PathAllocator); a segment changed in a context is not copied to the other contexts;
 * - the path is "<path of the parent in the same context>/<pathLast>" (TreePageInterface); an object without parent
 *   in memory for the domain of the context is asked to the other bundles (TreePageParentEvent);
 * - a URL is saved only when it is new or when its name, its path or its context changed;
 * - when a path changes, the paths of the URLs under it change too (by prefix, in the same context only), with an
 *   automatic redirection for each in this context (RedirectionGenerator);
 * - the copy of an object gets the values of the URLs of its source, "<pathLast>-copy" and the status unpublished;
 * - a URL whose context is not a context of its object any more (its domain changed: another site, a domain deleted,
 *   every domain) is deleted when all the URLs of the object are generated, without redirection (the host of the
 *   context changes); a context kept without translation in its language keeps its URL, as before, and an object
 *   without any context (domain disabled or deleted) keeps all its URLs.
 *
 * The URLs created, changed or deleted are kept until they are saved (getChanges(), getRemovals()): the generator does
 * not write in the database itself. The URLs of an object can be prepared before its form is saved (prepare()):
 * the values given in the form are kept by the generation.
 *
 * @template T of object
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class UrlParameterGenerator implements ResetInterface
{
  /**
   * Suffix of the last segment of the path of a copy.
   */
  public const string COPY_SUFFIX = '-copy';

  /**
   * @var array<int, array{object: EntityInterface<T>, rows: array<string, UrlParameterInterface<T>>}> new URLs
   *                                                                                                   prepared, by object
   */
  private array $pending = [];

  /**
   * @var array<int, EntityInterface<T>> sources of the copies, by copy
   */
  private array $duplicates = [];

  /**
   * @var array<string, array<string, UrlParameterInterface<T>>> URLs by object ("<class>::<id>") and by context
   */
  private array $loaded = [];

  /**
   * @var array<int, array<string, true>> contexts already generated, by object
   */
  private array $generated = [];

  /**
   * @var array<string, UrlParameterInterface<T>> URLs created or changed, by id
   */
  private array $changes = [];

  /**
   * @var array<string, UrlParameterInterface<T>> URLs to delete, by id
   */
  private array $removals = [];

  /**
   * UrlParameterGenerator constructor
   *
   * @param UrlParameterEntityManager<T> $urlParameterEntityManager
   * @param UrlContextProviderInterface  $urlContextProvider
   * @param UrlObjectRegistry<T>         $urlObjectRegistry
   * @param RedirectionGenerator<T>      $redirectionGenerator
   * @param PathAllocator<T>             $pathAllocator
   * @param EventDispatcherInterface     $eventDispatcher
   */
  public function __construct(
    private readonly UrlParameterEntityManager $urlParameterEntityManager,
    private readonly UrlContextProviderInterface $urlContextProvider,
    private readonly UrlObjectRegistry $urlObjectRegistry,
    private readonly RedirectionGenerator $redirectionGenerator,
    private readonly PathAllocator $pathAllocator,
    private readonly EventDispatcherInterface $eventDispatcher,
  ) {
  }

  /**
   * prepare
   * The URLs of an object in its contexts (of the language of its current translation for a translated object), by
   * key of context: the saved ones, and new ones (not saved) for the contexts without URL. Used by the SEO form of the
   * object; the new URLs are saved with the object.
   *
   * @param EntityInterface<T> $object
   *
   * @return array<string, UrlParameterInterface<T>>
   */
  public function prepare(EntityInterface $object): array
  {
    $mapping = $this->urlObjectRegistry->getMapping($object);
    if (null === $mapping)
    {
      return [];
    }
    // Never getIsCreate(): an object created then saved in the same request is still "new" for entity-bundle
    $saved = $this->rowsOf($this->urlObjectRegistry->getObjectClass($object), $object->getId());
    $pending = $this->pending[spl_object_id($object)]['rows'] ?? [];
    // As in 3.1, a translated object shows the URLs of the language of its current translation
    $language = $object instanceof TranslateMasterInterface ? $object->getLanguageCurrent() : null;
    $rows = [];
    foreach ($this->urlContextProvider->getObjectContexts($object) as $context)
    {
      if (null !== $language && $context->language !== $language)
      {
        continue;
      }
      $key = $context->getKey();
      $row = $saved[$key] ?? $pending[$key] ?? null;
      if (null === $row)
      {
        $row = $this->newRow($object, $context);
        $row->setName($this->callMethod($object, $mapping->getMethodUrlName()));
        $pending[$key] = $row;
      }
      $rows[$key] = $row;
    }
    if ([] !== $pending)
    {
      $this->pending[spl_object_id($object)] = ['object' => $object, 'rows' => $pending];
    }

    return $rows;
  }

  /**
   * getPendingRows
   * The new URLs prepared for an object (not saved yet).
   *
   * @param EntityInterface<T> $object
   *
   * @return list<UrlParameterInterface<T>>
   */
  public function getPendingRows(EntityInterface $object): array
  {
    return array_values($this->pending[spl_object_id($object)]['rows'] ?? []);
  }

  /**
   * getPendingObject
   * The object of a new URL prepared by prepare(), null for another URL.
   *
   * @param UrlParameterInterface<T> $urlParameter
   *
   * @return EntityInterface<T>|null
   */
  public function getPendingObject(UrlParameterInterface $urlParameter): ?EntityInterface
  {
    foreach ($this->pending as $pending)
    {
      if (\in_array($urlParameter, $pending['rows'], true))
      {
        return $pending['object'];
      }
    }

    return null;
  }

  /**
   * markDuplicate
   * The object is a copy of another one: its URLs are made from the URLs of its source.
   *
   * @param EntityInterface<T> $copy
   * @param EntityInterface<T> $source
   *
   * @return void
   */
  public function markDuplicate(EntityInterface $copy, EntityInterface $source): void
  {
    $this->duplicates[spl_object_id($copy)] = $source;
  }

  /**
   * generate
   * Creates or updates the URLs of an object in its contexts (or in one of them). When the domain of the object
   * changed ($domainChanged, given by DoctrineListener when the changeset of the object has domainId or domainIds) and
   * every context is generated ($only null), the URLs of the contexts that are not contexts of the object any more are
   * deleted (removeStaleRows()). Never on a save without change of domain, nor by the command austral:seo:generate
   * (a URL of a context that is not read for now is kept).
   *
   * @param EntityInterface<T> $object
   * @param UrlContext|null    $only          Only this context (command austral:seo:generate --context)
   * @param bool               $domainChanged Whether the domain of the object changed in the flush
   *
   * @return void
   *
   * @throws InvalidTreePageParentException when the parent of the object is refused by the provider of the contexts
   */
  public function generate(EntityInterface $object, ?UrlContext $only = null, bool $domainChanged = false): void
  {
    $mapping = $this->urlObjectRegistry->getMapping($object);
    if (null === $mapping)
    {
      return;
    }
    $splId = spl_object_id($object);
    $objectClass = $this->urlObjectRegistry->getObjectClass($object);
    $rows = $this->rowsOf($objectClass, $object->getId());
    $pending = $this->pending[$splId]['rows'] ?? [];
    $source = $this->duplicates[$splId] ?? null;
    $sourceRows = null !== $source ? $this->rowsOf($this->urlObjectRegistry->getObjectClass($source), $source->getId()) : [];

    $languageCurrent = $object instanceof TranslateMasterInterface ? $object->getLanguageCurrent() : null;
    /** @var array<string, true> $contextKeys keys of the contexts of the object, with or without translation */
    $contextKeys = [];
    try
    {
      foreach ($this->urlContextProvider->getObjectContexts($object) as $context)
      {
        $key = $context->getKey();
        $contextKeys[$key] = true;
        if ((null !== $only && !$only->equals($context)) || isset($this->generated[$splId][$key]))
        {
          continue;
        }
        $this->generated[$splId][$key] = true;
        if ($object instanceof TranslateMasterInterface)
        {
          // A translated object has a URL in the languages of its translations only
          if (null === $object->getTranslateByLanguage($context->language))
          {
            // A URL prepared for this language is not saved
            if (isset($pending[$key]))
            {
              $this->removals[$pending[$key]->getId()] = $pending[$key];
            }
            continue;
          }
          $object->setCurrentLanguage($context->language);
        }
        $row = $rows[$key] ?? $pending[$key] ?? null;
        if (null === $row && isset($sourceRows[$key]))
        {
          $row = $this->copyRow($sourceRows[$key], $object);
        }
        $row ??= $this->newRow($object, $context);
        $snapshot = $this->snapshot($row);
        $oldPath = $row->getIsCreate() ? null : $row->getPath();
        $pathLast = $this->prepareRow($object, $objectClass, $mapping, $context, $row);
        $this->applyRow($row, $this->parentPathOf($object, $context), $pathLast, $oldPath, $snapshot);
      }
    }
    finally
    {
      if ($object instanceof TranslateMasterInterface)
      {
        $object->setCurrentLanguage($languageCurrent);
      }
    }
    if (null === $only)
    {
      if ($domainChanged)
      {
        $this->removeStaleRows($objectClass, $object->getId(), $contextKeys, $pending);
      }
      unset($this->pending[$splId]);
    }
  }

  /**
   * regenerate
   * The last segment of a URL was changed without its object (module of the URLs): its path is made again under the
   * same parent, unique in its context. The URLs of the same object in the other contexts are not changed.
   *
   * @param UrlParameterInterface<T> $urlParameter
   * @param string                   $oldPath      Path saved in the database
   * @param string|null              $oldPathLast  Last segment saved in the database
   *
   * @return void
   */
  public function regenerate(UrlParameterInterface $urlParameter, string $oldPath, ?string $oldPathLast): void
  {
    if ($this->isHandled($urlParameter))
    {
      return;
    }
    $pathLast = $urlParameter->getPathLast();
    if (null === $pathLast || '' === $pathLast)
    {
      // Without its object, an empty segment cannot be generated again: the saved one is kept
      $pathLast = $oldPathLast ?? '';
    }
    // The values before the generation (the last segment given included): the URL is saved again when its path or
    // its last segment are changed by the generation
    $this->applyRow($urlParameter, $this->parentPath($oldPath, $oldPathLast), $pathLast, $oldPath, $this->snapshot($urlParameter));
  }

  /**
   * remove
   * The object is deleted: its URLs are deleted, and the automatic redirections to them disabled.
   *
   * @param EntityInterface<T> $object
   *
   * @return void
   */
  public function remove(EntityInterface $object): void
  {
    unset($this->pending[spl_object_id($object)]);
    if (!$this->urlObjectRegistry->isMapped($object))
    {
      return;
    }
    $objectClass = $this->urlObjectRegistry->getObjectClass($object);
    foreach ($this->rowsOf($objectClass, $object->getId()) as $row)
    {
      $this->redirectionGenerator->onRemove($row);
      $this->pathAllocator->release($row);
      unset($this->changes[$row->getId()]);
      $this->removals[$row->getId()] = $row;
    }
    $this->loaded[$this->objectKey($objectClass, $object->getId())] = [];
  }

  /**
   * removeStaleRows
   * Called by generate() only when the domain of the object changed in the flush.
   * Deletes the URLs of an object whose context is not one of its contexts any more (its domain changed), as remove()
   * does for one URL: the path is released and the automatic redirections to the URL are disabled
   * (RedirectionGenerator::onRemove()), no redirection is created (the host of the context is another one). A new URL
   * prepared for such a context (prepare()) is not saved. The URLs of the contexts of the object are kept, those
   * without translation in their language included. An object without any context keeps all its URLs: its domain is
   * disabled or unknown for now (a disabled site has no context), its URLs come back with it.
   *
   * @param class-string                            $objectClass
   * @param string                                  $objectId
   * @param array<string, true>                     $contextKeys Keys of the contexts of the object
   * @param array<string, UrlParameterInterface<T>> $pending     New URLs prepared for the object, by key of context
   *
   * @return void
   */
  private function removeStaleRows(string $objectClass, string $objectId, array $contextKeys, array $pending): void
  {
    if ([] === $contextKeys)
    {
      return;
    }
    $objectKey = $this->objectKey($objectClass, $objectId);
    foreach ($this->rowsOf($objectClass, $objectId) as $key => $row)
    {
      if (\array_key_exists($key, $contextKeys))
      {
        continue;
      }
      $this->redirectionGenerator->onRemove($row);
      $this->pathAllocator->release($row);
      unset($this->changes[$row->getId()], $this->loaded[$objectKey][$key]);
      $this->removals[$row->getId()] = $row;
    }
    foreach ($pending as $key => $row)
    {
      if (!\array_key_exists($key, $contextKeys))
      {
        unset($this->changes[$row->getId()]);
        $this->removals[$row->getId()] = $row;
      }
    }
  }

  /**
   * isHandled
   * Whether a URL was already created, changed or deleted by the generator since the last reset.
   *
   * @param UrlParameterInterface<T> $urlParameter
   *
   * @return bool
   */
  public function isHandled(UrlParameterInterface $urlParameter): bool
  {
    return isset($this->changes[$urlParameter->getId()]) || isset($this->removals[$urlParameter->getId()]);
  }

  /**
   * getChanges
   * The URLs and the redirections created or changed, to save.
   *
   * @return list<UrlParameterInterface<T>|RedirectionInterface<T>>
   */
  public function getChanges(): array
  {
    return [...array_values($this->changes), ...$this->redirectionGenerator->getChanges()];
  }

  /**
   * getRemovals
   * The URLs to delete.
   *
   * @return list<UrlParameterInterface<T>>
   */
  public function getRemovals(): array
  {
    return array_values($this->removals);
  }

  /**
   * clear
   * Forgets the work of a flush (called once it is saved): the URLs saved are not new any more; the URLs prepared for
   * other objects are kept.
   *
   * @return void
   */
  public function clear(): void
  {
    // The URLs saved are not new any more
    foreach ($this->changes as $row)
    {
      $row->setIsCreate(false);
    }
    $this->duplicates = [];
    $this->loaded = [];
    $this->generated = [];
    $this->changes = [];
    $this->removals = [];
    $this->pathAllocator->reset();
    $this->redirectionGenerator->reset();
  }

  /**
   * {@inheritDoc}
   */
  public function reset(): void
  {
    $this->clear();
    $this->pending = [];
  }

  /**
   * prepareRow
   * Sets the name and the context of the URL of an object in a context, and gives its last segment: the one of the
   * URL, or generated from the object when it is empty.
   *
   * @param EntityInterface<T>       $object
   * @param class-string             $objectClass
   * @param UrlParameterMapping<T>   $mapping
   * @param UrlContext               $context
   * @param UrlParameterInterface<T> $row
   *
   * @return string
   */
  private function prepareRow(EntityInterface $object, string $objectClass, UrlParameterMapping $mapping, UrlContext $context, UrlParameterInterface $row): string
  {
    $row->setObjectClass($objectClass)
      ->setObjectId($object->getId())
      ->setDomainId($context->domainId)
      ->setLanguage($context->language)
      ->setName($this->callMethod($object, $mapping->getMethodUrlName()));
    $pathLast = (string) $row->getPathLast();
    if ('' === $pathLast)
    {
      $pathLast = AustralTools::slugger($this->callMethod($object, $mapping->getMethodGenerateLastPath()), true, true);
    }

    return $pathLast;
  }

  /**
   * applyRow
   * The last segment of a URL made free in its context (under its parent), then its path. The URL is kept to be saved
   * when it is new or when its values differ from the ones before the generation.
   *
   * @param UrlParameterInterface<T> $row
   * @param string                   $parentPath The path of the parent of the URL in its context
   * @param string                   $pathLast   The last segment wanted, made unique in the context
   * @param string|null              $oldPath    The path saved in the database, null for a new URL
   * @param list<?string>            $snapshot   The values of the URL before the generation (snapshot())
   *
   * @return void
   */
  private function applyRow(UrlParameterInterface $row, string $parentPath, string $pathLast, ?string $oldPath, array $snapshot): void
  {
    $pathLast = $this->pathAllocator->allocate($row, $parentPath, $pathLast);
    $row->setPathLast($pathLast);
    $this->applyPath($row, $this->pathAllocator->join($parentPath, $pathLast), $oldPath);
    if ($row->getIsCreate() || $snapshot !== $this->snapshot($row))
    {
      $this->keep($row);
    }
  }

  /**
   * snapshot
   * The values of a URL set by the generation: a URL whose values did not change is not saved again.
   *
   * @param UrlParameterInterface<T> $row
   *
   * @return list<?string>
   */
  private function snapshot(UrlParameterInterface $row): array
  {
    return [
      $row->getName(),
      $row->getPathLast(),
      $row->getPath(),
      $row->getObjectClass(),
      $row->getObjectId(),
      $row->getDomainId(),
      $row->getLanguage(),
    ];
  }

  /**
   * parentPathOf
   * The path of the parent page of an object in a context, "" without parent. Without parent in memory for the domain
   * of the context, the parent is asked to the other bundles (TreePageParentEvent); a parent given is checked as the
   * others, then kept on the object when it can hold it (TreePageParentTrait). The URLs of a parent that has none in
   * this context yet are generated first.
   *
   * @param EntityInterface<T> $object
   * @param UrlContext         $context
   *
   * @return string
   *
   * @throws InvalidTreePageParentException
   */
  private function parentPathOf(EntityInterface $object, UrlContext $context): string
  {
    if (!$object instanceof TreePageInterface)
    {
      return '';
    }
    // The parent page is an object of the generator too (its URLs are generated by it)
    /** @var TreePageInterface<T>|null $parent */
    $parent = $object->getTreePageParent($context->domainId);
    $given = false;
    if (null === $parent)
    {
      /** @var TreePageParentEvent<T> $event */
      $event = $this->eventDispatcher->dispatch(new TreePageParentEvent($object, $context), TreePageParentEvent::NAME);
      $parent = $event->getParent();
      $given = true;
    }
    if (null === $parent || $parent === $object)
    {
      return '';
    }
    if (!$this->urlContextProvider->isAllowedParent($object, $parent))
    {
      throw new InvalidTreePageParentException(\sprintf('The object "%s" (%s) cannot belong to the page "%s" (%s) in the context "%s".', $object->getId(), $object::class, $parent->getId(), $parent::class, $context->getKey()));
    }
    // The parent given by a listener is kept on the object: it is not asked again for the other contexts
    if ($given && method_exists($object, 'addTreePageParent'))
    {
      $object->addTreePageParent($parent, $context->domainId);
    }
    $parentClass = $this->urlObjectRegistry->getObjectClass($parent);
    $parentRow = $this->rowsOf($parentClass, $parent->getId())[$context->getKey()] ?? null;
    if (null === $parentRow && !isset($this->generated[spl_object_id($parent)][$context->getKey()]))
    {
      $this->generate($parent, $context);
      $parentRow = $this->rowsOf($parentClass, $parent->getId())[$context->getKey()] ?? null;
    }

    return $parentRow?->getPath() ?? '';
  }

  /**
   * applyPath
   * Sets the path of a URL: automatic redirections and paths of the URLs under it when it changes.
   *
   * @param UrlParameterInterface<T> $row
   * @param string                   $path
   * @param string|null              $oldPath null for a new URL
   *
   * @return void
   */
  private function applyPath(UrlParameterInterface $row, string $path, ?string $oldPath): void
  {
    $this->pathAllocator->reserve($row, $path);
    $row->setPath($path);
    if (null === $oldPath)
    {
      $this->redirectionGenerator->onNewPath($row);

      return;
    }
    if ($oldPath !== $path)
    {
      $this->redirectionGenerator->onPathChange($row, $oldPath, $path);
      $this->cascade($row, $oldPath, $path);
    }
  }

  /**
   * cascade
   * The URLs under a path that changed get the new path as prefix.
   *
   * @param UrlParameterInterface<T> $row
   * @param string                   $oldPath
   * @param string                   $newPath
   *
   * @return void
   */
  private function cascade(UrlParameterInterface $row, string $oldPath, string $newPath): void
  {
    if ('' === $oldPath)
    {
      return;
    }
    $context = $row->getContext();
    $prefix = $oldPath.'/';
    $descendants = [];
    foreach ($this->urlParameterEntityManager->getRepository()?->selectDescendants($context, $oldPath) ?? [] as $descendant)
    {
      $descendants[$descendant->getId()] = $descendant;
    }
    foreach ($this->changes as $changed)
    {
      if ($changed->getContext()->equals($context))
      {
        $descendants[$changed->getId()] = $changed;
      }
    }
    unset($descendants[$row->getId()]);
    foreach ($descendants as $descendant)
    {
      $descendantPath = $descendant->getPath();
      // The values in memory are the true ones: a URL already moved is left
      if (!str_starts_with($descendantPath, $prefix) || isset($this->removals[$descendant->getId()]))
      {
        continue;
      }
      $path = $this->pathAllocator->join($newPath, substr($descendantPath, \strlen($prefix)));
      $this->pathAllocator->reserve($descendant, $path);
      $descendant->setPath($path);
      $this->redirectionGenerator->onPathChange($descendant, $descendantPath, $path);
      $this->keep($descendant);
    }
  }

  /**
   * keep
   * A URL to save.
   *
   * @param UrlParameterInterface<T> $row
   *
   * @return void
   */
  private function keep(UrlParameterInterface $row): void
  {
    $this->changes[$row->getId()] = $row;
    $objectClass = $row->getObjectClass();
    $objectId = $row->getObjectId();
    if (null !== $objectClass && null !== $objectId)
    {
      $this->loaded[$this->objectKey($objectClass, $objectId)][$row->getContext()->getKey()] = $row;
    }
  }

  /**
   * rowsOf
   * The URLs of an object by key of context: the saved ones, changed in memory.
   *
   * @param class-string $objectClass
   * @param string       $objectId
   *
   * @return array<string, UrlParameterInterface<T>>
   */
  private function rowsOf(string $objectClass, string $objectId): array
  {
    $key = $this->objectKey($objectClass, $objectId);
    if (!isset($this->loaded[$key]))
    {
      $this->loaded[$key] = [];
      foreach ($this->urlParameterEntityManager->getRepository()?->selectByObject($objectClass, $objectId) ?? [] as $row)
      {
        if (!isset($this->removals[$row->getId()]))
        {
          $this->loaded[$key][$row->getContext()->getKey()] = $row;
        }
      }
    }

    return $this->loaded[$key];
  }

  /**
   * newRow
   * A new URL of an object in a context (not saved).
   *
   * @param EntityInterface<T> $object
   * @param UrlContext         $context
   *
   * @return UrlParameterInterface<T>
   */
  private function newRow(EntityInterface $object, UrlContext $context): UrlParameterInterface
  {
    /** @var class-string<UrlParameterInterface<T>> $class */
    $class = $this->urlParameterEntityManager->getClass();
    $row = new $class();
    $row->setObjectClass($this->urlObjectRegistry->getObjectClass($object))
      ->setObjectId($object->getId())
      ->setDomainId($context->domainId)
      ->setLanguage($context->language);

    return $row;
  }

  /**
   * copyRow
   * The URL of a copy made from the URL of its source: its values, "<pathLast>-copy", unpublished.
   *
   * @param UrlParameterInterface<T> $sourceRow
   * @param EntityInterface<T>       $object
   *
   * @return UrlParameterInterface<T>
   */
  private function copyRow(UrlParameterInterface $sourceRow, EntityInterface $object): UrlParameterInterface
  {
    $row = clone $sourceRow;
    $row->setIsCreate(true);
    $row->setObjectClass($this->urlObjectRegistry->getObjectClass($object))
      ->setObjectId($object->getId())
      ->setPath('')
      ->setPathLast($sourceRow->getPathLast().self::COPY_SUFFIX)
      ->setStatus(PublicationStatus::Unpublished);

    return $row;
  }

  /**
   * callMethod
   * The value of a method of the object (__toString() when it does not exist), as a string.
   *
   * @param EntityInterface<T> $object
   * @param string|null        $method
   *
   * @return string
   */
  private function callMethod(EntityInterface $object, ?string $method): string
  {
    $method = null !== $method && method_exists($object, $method) ? $method : '__toString';
    $value = $object->{$method}();

    return \is_scalar($value) || $value instanceof \Stringable ? (string) $value : '';
  }

  /**
   * parentPath
   * The path of the parent of a saved URL: its path without its last segment.
   *
   * @param string      $path
   * @param string|null $pathLast
   *
   * @return string
   */
  private function parentPath(string $path, ?string $pathLast): string
  {
    if (null !== $pathLast && '' !== $pathLast && str_ends_with($path, $pathLast))
    {
      return rtrim(substr($path, 0, -\strlen($pathLast)), '/');
    }
    $position = strrpos($path, '/');

    return false !== $position ? substr($path, 0, $position) : '';
  }

  /**
   * objectKey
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
}

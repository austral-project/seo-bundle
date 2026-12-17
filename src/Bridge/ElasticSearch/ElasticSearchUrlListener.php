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

namespace Austral\SeoBundle\Bridge\ElasticSearch;

use Austral\Contracts\Entity\EntityInterface;
use Austral\ElasticSearchBundle\Configuration\ElasticSearchConfiguration;
use Austral\ElasticSearchBundle\Mapping\ElasticSearchMapping;
use Austral\ElasticSearchBundle\Services\ElasticSearch;
use Austral\EntityBundle\Mapping\Mapping;
use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Entity\Interfaces\UrlParameterInterface;
use Austral\SeoBundle\EntityManager\UrlParameterEntityManager;
use Austral\SeoBundle\Index\UrlIndex;
use Austral\ToolsBundle\AustralTools;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Elastic\Elasticsearch\Exception\ClientResponseException;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Austral ElasticSearch Url Listener.
 *
 * The documents of the URLs follow the URLs (elastic-search-bundle indexes the objects only):
 * - onFlush: the URLs inserted, updated or deleted are noted; when the access, the password lists or the path of a
 *   URL change, the URLs under it too (their inherited protection changes);
 * - postFlush: the objects of these URLs are indexed again (the published and public URLs, ElasticSearchListener),
 *   and the document of a URL deleted, unpublished or protected is deleted (only for a class indexed by
 *   elastic-search-bundle; a document already absent is ignored, another error is logged without stopping the flush,
 *   as elastic-search-bundle does).
 *
 * @template T of object
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class ElasticSearchUrlListener implements ResetInterface
{
  /**
   * @var array<string, array{objectClass: string, objectId: string, context: UrlContext, deleted: bool}> URLs to
   *                                                                                                      index, by id
   */
  private array $urls = [];

  /**
   * ElasticSearchUrlListener constructor
   *
   * @param ElasticSearch                $elasticSearch
   * @param ElasticSearchConfiguration   $elasticSearchConfiguration
   * @param ElasticSearchListener<T>     $elasticSearchListener
   * @param UrlParameterEntityManager<T> $urlParameterEntityManager
   * @param UrlIndex<T>                  $urlIndex
   * @param Mapping<T>                   $mapping
   * @param LoggerInterface|null         $logger
   */
  public function __construct(
    private readonly ElasticSearch $elasticSearch,
    private readonly ElasticSearchConfiguration $elasticSearchConfiguration,
    private readonly ElasticSearchListener $elasticSearchListener,
    private readonly UrlParameterEntityManager $urlParameterEntityManager,
    private readonly UrlIndex $urlIndex,
    private readonly Mapping $mapping,
    private readonly ?LoggerInterface $logger = null,
  ) {
  }

  /**
   * onFlush
   *
   * @param OnFlushEventArgs $args
   *
   * @return void
   */
  public function onFlush(OnFlushEventArgs $args): void
  {
    if (!$this->elasticSearchConfiguration->get('enabled'))
    {
      return;
    }
    $unitOfWork = $args->getObjectManager()->getUnitOfWork();
    foreach ($unitOfWork->getScheduledEntityDeletions() as $entity)
    {
      if ($entity instanceof UrlParameterInterface)
      {
        $this->note($entity, true);
      }
    }
    foreach ([...$unitOfWork->getScheduledEntityInsertions(), ...$unitOfWork->getScheduledEntityUpdates()] as $entity)
    {
      if (!$entity instanceof UrlParameterInterface)
      {
        continue;
      }
      $this->note($entity, false);
      $changeSet = $unitOfWork->getEntityChangeSet($entity);
      if (\array_key_exists('access', $changeSet) || \array_key_exists('path', $changeSet))
      {
        $this->noteDescendants($entity, \is_string($changeSet['path'][0] ?? null) ? $changeSet['path'][0] : $entity->getPath());
      }
    }
    foreach ($unitOfWork->getScheduledCollectionUpdates() as $collection)
    {
      $owner = $collection->getOwner();
      if ($owner instanceof UrlParameterInterface)
      {
        $this->note($owner, false);
        $this->noteDescendants($owner, $owner->getPath());
      }
    }
  }

  /**
   * postFlush
   *
   * @param PostFlushEventArgs $args
   *
   * @return void
   */
  public function postFlush(PostFlushEventArgs $args): void
  {
    if ([] === $this->urls)
    {
      return;
    }
    $urls = $this->urls;
    $this->urls = [];
    $this->urlIndex->invalidate();
    $entityManager = $args->getObjectManager();
    $indexed = [];
    foreach ($urls as $urlParameterId => $url)
    {
      $object = null;
      if (!$url['deleted'])
      {
        $objectKey = "{$url['objectClass']}::{$url['objectId']}";
        $object = $indexed[$objectKey] ?? $this->indexObject($entityManager, $url['objectClass'], $url['objectId']);
        $indexed[$objectKey] = $object;
      }
      $urlParameter = $object instanceof EntityInterface ? $this->urlParameterEntityManager->getRepository()?->retrieveByObject($url['objectClass'], $url['objectId'], $url['context']) : null;
      if (null === $urlParameter || $urlParameter->getId() !== $urlParameterId || !$this->elasticSearchListener->isIndexable($urlParameter))
      {
        $this->deleteDocument($url['objectClass'], $url['objectId'], $urlParameterId);
      }
    }
  }

  /**
   * {@inheritDoc}
   */
  public function reset(): void
  {
    $this->urls = [];
  }

  /**
   * note
   *
   * @param UrlParameterInterface<T> $urlParameter
   * @param bool                     $deleted
   *
   * @return void
   */
  private function note(UrlParameterInterface $urlParameter, bool $deleted): void
  {
    $objectClass = $urlParameter->getObjectClass();
    $objectId = $urlParameter->getObjectId();
    if (null !== $objectClass && null !== $objectId)
    {
      $this->urls[$urlParameter->getId()] = [
        'objectClass' => $objectClass,
        'objectId' => $objectId,
        'context' => $urlParameter->getContext(),
        'deleted' => $deleted || ($this->urls[$urlParameter->getId()]['deleted'] ?? false),
      ];
    }
  }

  /**
   * noteDescendants
   * The URLs under a path, whose inherited protection follows the URL.
   *
   * @param UrlParameterInterface<T> $urlParameter
   * @param string                   $path         Path saved in the database
   *
   * @return void
   */
  private function noteDescendants(UrlParameterInterface $urlParameter, string $path): void
  {
    foreach ($this->urlParameterEntityManager->getRepository()?->selectDescendants($urlParameter->getContext(), $path) ?? [] as $descendant)
    {
      $this->note($descendant, false);
    }
  }

  /**
   * indexObject
   * Indexes again an object, its published and public URLs.
   *
   * @param EntityManagerInterface $entityManager
   * @param string                 $objectClass
   * @param string                 $objectId
   *
   * @return object|null
   */
  private function indexObject(EntityManagerInterface $entityManager, string $objectClass, string $objectId): ?object
  {
    if (!class_exists($objectClass))
    {
      return null;
    }
    $object = $entityManager->find($objectClass, $objectId);
    if ($object instanceof EntityInterface)
    {
      $this->elasticSearch->createOrUpdateObject($object);
    }

    return $object;
  }

  /**
   * deleteDocument
   * Deletes the document of a URL ("<slugger of the class>_<id of the object>_<id of the URL>", as
   * ElasticSearchListener names it), when it exists and its class is indexed by elastic-search-bundle.
   *
   * @param string $objectClass
   * @param string $objectId
   * @param string $urlParameterId
   *
   * @return void
   */
  private function deleteDocument(string $objectClass, string $objectId, string $urlParameterId): void
  {
    if (!class_exists($objectClass) || !$this->mapping->getEntityMapping($objectClass)?->getEntityClassMapping(ElasticSearchMapping::class) instanceof ElasticSearchMapping)
    {
      return;
    }
    $slugger = AustralTools::generatorKey(new \ReflectionClass($objectClass)->getShortName());
    try
    {
      $this->elasticSearch->getClient()->delete([
        'index' => $this->elasticSearchConfiguration->get('index_name'),
        'id' => \sprintf('%s_%s_%s', $slugger, $objectId, $urlParameterId),
      ]);
    }
    catch (ClientResponseException $exception)
    {
      // No document for this URL
      if (404 !== $exception->getCode())
      {
        $this->logger?->error('Seo: the document {id} of a URL is not deleted from Elasticsearch: {message}', ['id' => $urlParameterId, 'message' => $exception->getMessage()]);
      }
    }
    catch (\Exception $exception)
    {
      $this->logger?->error('Seo: the document {id} of a URL is not deleted from Elasticsearch: {message}', ['id' => $urlParameterId, 'message' => $exception->getMessage()]);
    }
  }
}

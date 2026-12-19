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

namespace Austral\SeoBundle\Listener;

use Austral\Contracts\Entity\EntityInterface;
use Austral\Contracts\Translate\TranslateChildInterface;
use Austral\SeoBundle\Entity\Interfaces\PasswordListInterface;
use Austral\SeoBundle\Entity\Interfaces\UrlParameterAwareInterface;
use Austral\SeoBundle\Entity\Interfaces\UrlParameterInterface;
use Austral\SeoBundle\Generator\UrlParameterGenerator;
use Austral\SeoBundle\Index\UrlIndex;
use Austral\SeoBundle\Mapping\UrlObjectRegistry;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Event\PostLoadEventArgs;
use Doctrine\ORM\UnitOfWork;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Austral Doctrine Listener.
 *
 * - postLoad: an object with UrlParameterTrait gets the loader of its URLs (UrlIndex), nothing is read or created;
 * - onFlush: the URLs of the objects inserted, updated (or whose translation is) and deleted are generated
 *   (UrlParameterGenerator), the paths of the URLs whose last segment changed are made again (the deepest first: their
 *   parents then move them), and the URLs and the redirections created or changed are added to the flush; when the
 *   domain of an object changed (domainId or domainIds in the changeset of the object, or of its master for a
 *   translation), the generator is told so, and deletes the URLs of the contexts the object does not have any more
 *   (only then);
 * - the index of the URLs is invalidated when a URL or a password list changed: at the end of onFlush (the
 *   listeners of the flush read the new values) and again in postFlush (an index read during the flush is dropped);
 *   the generator forgets the work of the flush in postFlush (every flush is handled, not only the first one).
 *
 * @template T of object
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class DoctrineListener implements ResetInterface
{
  /**
   * Fields of the domain of an object (domain-bundle: domainId for one domain, domainIds for several domains): a
   * change of one of them in the flush is a change of domain.
   */
  public const array DOMAIN_FIELDS = ['domainId', 'domainIds'];

  /**
   * @var bool a URL or a password list changed in the flush
   */
  private bool $indexChanged = false;

  /**
   * DoctrineListener constructor
   *
   * @param UrlParameterGenerator<T> $urlParameterGenerator
   * @param UrlObjectRegistry<T>     $urlObjectRegistry
   * @param UrlIndex<T>              $urlIndex
   */
  public function __construct(
    private readonly UrlParameterGenerator $urlParameterGenerator,
    private readonly UrlObjectRegistry $urlObjectRegistry,
    private readonly UrlIndex $urlIndex,
  ) {
  }

  /**
   * postLoad
   *
   * @param PostLoadEventArgs $args
   *
   * @return void
   */
  public function postLoad(PostLoadEventArgs $args): void
  {
    $object = $args->getObject();
    if ($object instanceof UrlParameterAwareInterface)
    {
      $object->setUrlParameterLoader($this->urlIndex->loader());
    }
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
    $entityManager = $args->getObjectManager();
    $unitOfWork = $entityManager->getUnitOfWork();

    foreach ($unitOfWork->getScheduledEntityDeletions() as $entity)
    {
      if ($entity instanceof UrlParameterInterface || $entity instanceof PasswordListInterface)
      {
        $this->indexChanged = true;
      }
      elseif ($entity instanceof EntityInterface && $this->urlObjectRegistry->isMapped($entity))
      {
        $this->urlParameterGenerator->remove($entity);
      }
    }

    $urlParameters = [];
    foreach ([...$unitOfWork->getScheduledEntityInsertions(), ...$unitOfWork->getScheduledEntityUpdates()] as $entity)
    {
      if ($entity instanceof UrlParameterInterface)
      {
        $urlParameters[] = $entity;
        $this->indexChanged = true;
        continue;
      }
      $object = $entity instanceof TranslateChildInterface ? $entity->getMaster() : $entity;
      if ($object instanceof EntityInterface && !$unitOfWork->isScheduledForDelete($object) && $this->urlObjectRegistry->isMapped($object))
      {
        $this->urlParameterGenerator->generate($object, null, $this->domainChanged($unitOfWork, $object));
      }
    }

    // The deepest URLs first: a URL whose last segment changed is made again before its parent, whose cascade then
    // moves it (made after its parent, it would be moved with its old segment and not made again)
    usort($urlParameters, static fn (UrlParameterInterface $a, UrlParameterInterface $b): int => substr_count($b->getPath(), '/') <=> substr_count($a->getPath(), '/'));
    foreach ($urlParameters as $urlParameter)
    {
      // A new URL prepared by the form of its object, whose object did not change
      $object = $this->urlParameterGenerator->getPendingObject($urlParameter);
      if (null !== $object)
      {
        $this->urlParameterGenerator->generate($object, null, $this->domainChanged($unitOfWork, $object));
        continue;
      }
      if ($unitOfWork->isScheduledForUpdate($urlParameter) && !$this->urlParameterGenerator->isHandled($urlParameter))
      {
        $changeSet = $unitOfWork->getEntityChangeSet($urlParameter);
        if (\array_key_exists('pathLast', $changeSet))
        {
          $oldPath = \array_key_exists('path', $changeSet) ? $changeSet['path'][0] : $urlParameter->getPath();
          $oldPathLast = $changeSet['pathLast'][0];
          $this->urlParameterGenerator->regenerate($urlParameter, \is_string($oldPath) ? $oldPath : '', \is_string($oldPathLast) ? $oldPathLast : null);
        }
      }
    }

    foreach ($unitOfWork->getScheduledCollectionUpdates() as $collection)
    {
      if ($collection->getOwner() instanceof UrlParameterInterface)
      {
        $this->indexChanged = true;
      }
    }

    $this->applyChanges($entityManager, $unitOfWork);
    // The listeners of the flush (indexing of elastic-search-bundle) read the URLs of the flush, not an old index
    if ($this->indexChanged)
    {
      $this->urlIndex->invalidate();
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
    if ($this->indexChanged)
    {
      $this->urlIndex->invalidate();
    }
    $this->indexChanged = false;
    $this->urlParameterGenerator->clear();
  }

  /**
   * {@inheritDoc}
   */
  public function reset(): void
  {
    $this->indexChanged = false;
  }

  /**
   * domainChanged
   * Whether the domain of an object changed in the flush: domainId or domainIds (DOMAIN_FIELDS) in its changeset
   * (empty when the object is not scheduled, as the master of a translation changed alone).
   *
   * @param UnitOfWork $unitOfWork
   * @param object     $object
   *
   * @return bool
   */
  private function domainChanged(UnitOfWork $unitOfWork, object $object): bool
  {
    $changeSet = $unitOfWork->getEntityChangeSet($object);
    foreach (self::DOMAIN_FIELDS as $field)
    {
      if (\array_key_exists($field, $changeSet))
      {
        return true;
      }
    }

    return false;
  }

  /**
   * applyChanges
   * Adds the URLs and the redirections created, changed or deleted by the generator to the flush.
   *
   * @param EntityManagerInterface $entityManager
   * @param UnitOfWork             $unitOfWork
   *
   * @return void
   */
  private function applyChanges(EntityManagerInterface $entityManager, UnitOfWork $unitOfWork): void
  {
    $now = new \DateTime();
    foreach ($this->urlParameterGenerator->getChanges() as $entity)
    {
      $this->indexChanged = true;
      $metadata = $entityManager->getClassMetadata($entity::class);
      if (method_exists($entity, 'setUpdated'))
      {
        $entity->setUpdated($now);
      }
      if (UnitOfWork::STATE_NEW === $unitOfWork->getEntityState($entity))
      {
        if (method_exists($entity, 'setCreated'))
        {
          $entity->setCreated($now);
        }
        $entityManager->persist($entity);
        $unitOfWork->computeChangeSet($metadata, $entity);
      }
      else
      {
        $unitOfWork->recomputeSingleEntityChangeSet($metadata, $entity);
      }
    }
    foreach ($this->urlParameterGenerator->getRemovals() as $entity)
    {
      $this->indexChanged = true;
      if (UnitOfWork::STATE_MANAGED === $unitOfWork->getEntityState($entity))
      {
        $entityManager->remove($entity);
      }
    }
  }
}

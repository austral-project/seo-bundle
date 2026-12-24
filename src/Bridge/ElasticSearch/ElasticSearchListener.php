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

use Austral\ElasticSearchBundle\Event\ElasticSearchSelectObjectsEvent;
use Austral\ElasticSearchBundle\Model\ObjectToHydrate;
use Austral\ElasticSearchBundle\Model\Result;
use Austral\SeoBundle\Entity\Interfaces\UrlParameterInterface;
use Austral\SeoBundle\EntityManager\UrlParameterEntityManager;
use Austral\SeoBundle\Index\UrlIndex;
use Austral\SeoBundle\Mapping\UrlObjectRegistry;
use Austral\SeoBundle\Routing\UrlGenerator;

/**
 * Austral ElasticSearch Listener.
 *
 * Listener of austral.elastic_search.select.objects: an object with URLs is indexed once by URL (one document by
 * domain and language), with the title, the description, the status and the path of the URL. The document has the
 * language of the URL: elastic-search-bundle reads the values of the object in this language. Only the published and
 * public URLs are indexed: the decision is taken on the values of the URL being saved (its status, its own access)
 * and on the access of its parents (index of the URLs, invalidated by the flush). The changes of the URLs alone are
 * indexed by ElasticSearchUrlListener.
 *
 * @template T of object
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class ElasticSearchListener
{
  /**
   * Value of the document holding the domain of the URL.
   */
  public const string VALUE_DOMAIN_ID = 'domain_id';

  /**
   * ElasticSearchListener constructor
   *
   * @param UrlParameterEntityManager<T> $urlParameterEntityManager
   * @param UrlIndex<T>                  $urlIndex
   * @param UrlGenerator<T>              $urlGenerator
   * @param UrlObjectRegistry<T>         $urlObjectRegistry
   */
  public function __construct(
    private readonly UrlParameterEntityManager $urlParameterEntityManager,
    private readonly UrlIndex $urlIndex,
    private readonly UrlGenerator $urlGenerator,
    private readonly UrlObjectRegistry $urlObjectRegistry,
  ) {
  }

  /**
   * objects
   *
   * @param ElasticSearchSelectObjectsEvent $event
   *
   * @return void
   */
  public function objects(ElasticSearchSelectObjectsEvent $event): void
  {
    if (!$this->urlObjectRegistry->isMapped($event->getEntityClass()))
    {
      return;
    }
    $repository = $this->urlParameterEntityManager->getRepository();
    $objectsToHydrate = [];
    /** @var ObjectToHydrate $objectToHydrate */
    foreach ($event->getObjectsToHydrate() as $objectToHydrate)
    {
      $object = $objectToHydrate->getObject();
      /** @var class-string $objectClass */
      $objectClass = $this->urlObjectRegistry->getObjectClass($object);
      foreach ($repository?->selectByObject($objectClass, $object->getId()) ?? [] as $urlParameter)
      {
        if (!$this->isIndexable($urlParameter))
        {
          continue;
        }
        $clone = clone $objectToHydrate;
        $clone->addValuesParameters(Result::VALUE_REF_TITLE, $urlParameter->getSeoTitle());
        $clone->addValuesParameters(Result::VALUE_REF_DESCRIPTION, $urlParameter->getSeoDescription());
        $clone->addValuesParameters(Result::VALUE_STATUS, $urlParameter->getStatus()->value);
        $clone->addValuesParameters(Result::VALUE_REF_URL, $this->urlGenerator->generate($urlParameter));
        $clone->addValuesParameters(self::VALUE_DOMAIN_ID, $urlParameter->getDomainId());
        $clone->setElasticSearchId(\sprintf('%s_%s', $objectToHydrate->getElasticSearchId(), $urlParameter->getId()));
        $clone->setLanguage($urlParameter->getLanguage());
        $objectsToHydrate[$clone->getElasticSearchId()] = $clone;
      }
    }
    $event->setObjectsToHydrate($objectsToHydrate);
  }

  /**
   * isIndexable
   * Whether a URL is indexed: published, public, and no parent protected.
   *
   * @param UrlParameterInterface<T> $urlParameter
   *
   * @return bool
   */
  public function isIndexable(UrlParameterInterface $urlParameter): bool
  {
    if (!$urlParameter->isPublished() || $urlParameter->getAccess()->isProtected())
    {
      return false;
    }
    $context = $urlParameter->getContext();
    $path = $urlParameter->getPath();
    while (false !== ($position = strrpos($path, '/')))
    {
      $path = substr($path, 0, $position);
      if ($this->urlIndex->findByPath($context, $path)?->isProtected())
      {
        return false;
      }
    }

    return true;
  }
}

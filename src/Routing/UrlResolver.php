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

namespace Austral\SeoBundle\Routing;

use Austral\Contracts\Translate\TranslateMasterInterface;
use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Context\UrlContextProviderInterface;
use Austral\SeoBundle\Entity\Interfaces\RedirectionInterface;
use Austral\SeoBundle\Entity\Interfaces\UrlParameterInterface;
use Austral\SeoBundle\EntityManager\RedirectionEntityManager;
use Austral\SeoBundle\EntityManager\UrlParameterEntityManager;
use Austral\SeoBundle\Index\IndexedUrl;
use Austral\SeoBundle\Mapping\UrlObjectRegistry;
use Austral\SeoBundle\Validator\UrlDestinationRules;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\NonUniqueResultException;
use Symfony\Component\HttpFoundation\Request;

/**
 * Austral Url Resolver.
 *
 * The URL of a path in a context (the current one by default): one indexed query; when no URL has this path, the
 * active redirection of the path in the same context, but never a redirection to itself; null otherwise (404). The
 * front controller that displays the page keeps the URL in the attribute REQUEST_ATTRIBUTE of the request
 * (setRequestUrlParameter()): the protection (ProtectionListener) and the SEO of the page (SeoMetadata) read it there.
 * The object of a URL is loaded by resolveObject(): one query, its translations included, none when Doctrine already
 * holds it.
 *
 * @template T of object
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class UrlResolver
{
  /**
   * Attribute of the request holding the UrlParameter of the page displayed.
   */
  public const string REQUEST_ATTRIBUTE = '_austral_seo_url_parameter';

  /**
   * UrlResolver constructor
   *
   * @param UrlParameterEntityManager<T> $urlParameterEntityManager
   * @param RedirectionEntityManager<T>  $redirectionEntityManager
   * @param UrlContextProviderInterface  $urlContextProvider
   * @param UrlObjectRegistry<T>         $urlObjectRegistry
   * @param EntityManagerInterface       $entityManager
   */
  public function __construct(
    private readonly UrlParameterEntityManager $urlParameterEntityManager,
    private readonly RedirectionEntityManager $redirectionEntityManager,
    private readonly UrlContextProviderInterface $urlContextProvider,
    private readonly UrlObjectRegistry $urlObjectRegistry,
    private readonly EntityManagerInterface $entityManager,
  ) {
  }

  /**
   * resolve
   * The URL of a path, or the active redirection of the path, or null. The path is used as given: it must be decoded
   * already (a route parameter, a path of the index), it is never decoded again (no double decoding). A redirection to
   * its own path (saved before the form refused it) is ignored: the browser would follow it endlessly.
   *
   * @param string          $path    Decoded path of the request, with or without its slashes
   * @param UrlContext|null $context The current context by default
   *
   * @return UrlParameterInterface<T>|RedirectionInterface<T>|null
   *
   * @throws NonUniqueResultException
   */
  public function resolve(string $path, ?UrlContext $context = null): UrlParameterInterface|RedirectionInterface|null
  {
    $context ??= $this->urlContextProvider->getCurrentContext();
    $path = trim($path, '/');

    $urlParameter = $this->urlParameterEntityManager->getRepository()?->retrieveByPath($context, $path);
    if (null !== $urlParameter)
    {
      return $urlParameter;
    }
    $redirection = $this->redirectionEntityManager->getRepository()?->retrieveActiveBySource($context, $path);
    if (null !== $redirection && RedirectionInterface::STATUS_CODE_GONE !== $redirection->getStatusCode() && UrlDestinationRules::isSamePath($path, (string) $redirection->getUrlDestination()))
    {
      return null;
    }

    return $redirection;
  }

  /**
   * resolveUrlParameter
   * The URL of a path, without the redirections (decoded path, used as given).
   *
   * @param string          $path    Decoded path, with or without its slashes
   * @param UrlContext|null $context
   *
   * @return UrlParameterInterface<T>|null
   *
   * @throws NonUniqueResultException
   */
  public function resolveUrlParameter(string $path, ?UrlContext $context = null): ?UrlParameterInterface
  {
    $context ??= $this->urlContextProvider->getCurrentContext();

    return $this->urlParameterEntityManager->getRepository()?->retrieveByPath($context, trim($path, '/'));
  }

  /**
   * resolveObject
   * The object of a URL (its class and its id), null when its class has no URL (#[UrlParameterObject]) or when the
   * object does not exist. A translated object (TranslateMasterInterface with a relation "translates") is loaded with
   * its translations in the same query, and its current language is the language of the URL. An object already held
   * by Doctrine is not loaded again.
   *
   * @param UrlParameterInterface<T>|IndexedUrl $url
   *
   * @return object|null
   *
   * @throws NonUniqueResultException
   */
  public function resolveObject(UrlParameterInterface|IndexedUrl $url): ?object
  {
    if ($url instanceof IndexedUrl)
    {
      [$objectClass, $objectId, $language] = [$url->objectClass, $url->objectId, $url->context->language];
    }
    else
    {
      [$objectClass, $objectId, $language] = [$url->getObjectClass(), $url->getObjectId(), $url->getLanguage()];
    }
    if (null === $objectClass || null === $objectId || !$this->urlObjectRegistry->isMapped($objectClass))
    {
      return null;
    }
    $metadata = $this->entityManager->getClassMetadata($objectClass);
    $object = $this->entityManager->getUnitOfWork()->tryGetById($objectId, $metadata->rootEntityName);
    if (!\is_object($object) || !$object instanceof $objectClass || $this->entityManager->isUninitializedObject($object))
    {
      $queryBuilder = $this->entityManager->createQueryBuilder()
        ->select('root')
        ->from($metadata->getName(), 'root')
        ->where("root.{$metadata->getSingleIdentifierFieldName()} = :id")
        ->setParameter('id', $objectId);
      // The translations in the same query: all of them, a collection partly loaded would lose the others
      if (is_a($objectClass, TranslateMasterInterface::class, true) && $metadata->hasAssociation('translates') && $metadata->isCollectionValuedAssociation('translates'))
      {
        $queryBuilder->leftJoin('root.translates', 'translates')->addSelect('translates');
      }
      $object = $queryBuilder->getQuery()->getOneOrNullResult();
      if (!\is_object($object))
      {
        return null;
      }
    }
    if ($object instanceof TranslateMasterInterface)
    {
      $object->setCurrentLanguage($language);
    }

    return $object;
  }

  /**
   * setRequestUrlParameter
   * Keeps the URL of the page displayed in the request.
   *
   * @param Request                  $request
   * @param UrlParameterInterface<T> $urlParameter
   *
   * @return void
   */
  public function setRequestUrlParameter(Request $request, UrlParameterInterface $urlParameter): void
  {
    $request->attributes->set(self::REQUEST_ATTRIBUTE, $urlParameter);
  }

  /**
   * getRequestUrlParameter
   * The URL of the page displayed by a request, null when the request is not a page with a URL.
   *
   * @param Request|null $request
   *
   * @return UrlParameterInterface<T>|null
   */
  public function getRequestUrlParameter(?Request $request): ?UrlParameterInterface
  {
    $urlParameter = $request?->attributes->get(self::REQUEST_ATTRIBUTE);

    return $urlParameter instanceof UrlParameterInterface ? $urlParameter : null;
  }
}

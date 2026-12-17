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

use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Context\UrlContextProviderInterface;
use Austral\SeoBundle\Entity\Interfaces\RedirectionInterface;
use Austral\SeoBundle\Entity\Interfaces\UrlParameterInterface;
use Austral\SeoBundle\EntityManager\RedirectionEntityManager;
use Austral\SeoBundle\EntityManager\UrlParameterEntityManager;
use Doctrine\ORM\NonUniqueResultException;
use Symfony\Component\HttpFoundation\Request;

/**
 * Austral Url Resolver.
 *
 * The URL of a path in a context (the current one by default): one indexed query; when no URL has this path, the
 * active redirection of the path in the same context; null otherwise (404). The front controller that displays the
 * page keeps the URL in the attribute REQUEST_ATTRIBUTE of the request (setRequestUrlParameter()): the protection
 * (ProtectionListener) and the SEO of the page (SeoMetadata) read it there.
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
   */
  public function __construct(
    private readonly UrlParameterEntityManager $urlParameterEntityManager,
    private readonly RedirectionEntityManager $redirectionEntityManager,
    private readonly UrlContextProviderInterface $urlContextProvider,
  ) {
  }

  /**
   * resolve
   * The URL of a path, or the active redirection of the path, or null.
   *
   * @param string          $path    Path of the request, with or without its slashes
   * @param UrlContext|null $context The current context by default
   *
   * @return UrlParameterInterface<T>|RedirectionInterface<T>|null
   *
   * @throws NonUniqueResultException
   */
  public function resolve(string $path, ?UrlContext $context = null): UrlParameterInterface|RedirectionInterface|null
  {
    $context ??= $this->urlContextProvider->getCurrentContext();
    $path = trim(rawurldecode($path), '/');

    return $this->urlParameterEntityManager->getRepository()?->retrieveByPath($context, $path)
      ?? $this->redirectionEntityManager->getRepository()?->retrieveActiveBySource($context, $path);
  }

  /**
   * resolveUrlParameter
   * The URL of a path, without the redirections.
   *
   * @param string          $path
   * @param UrlContext|null $context
   *
   * @return UrlParameterInterface<T>|null
   *
   * @throws NonUniqueResultException
   */
  public function resolveUrlParameter(string $path, ?UrlContext $context = null): ?UrlParameterInterface
  {
    $context ??= $this->urlContextProvider->getCurrentContext();

    return $this->urlParameterEntityManager->getRepository()?->retrieveByPath($context, trim(rawurldecode($path), '/'));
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

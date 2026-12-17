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

use Austral\SeoBundle\Controller\ProtectionController;
use Austral\SeoBundle\Entity\Interfaces\UrlParameterInterface;
use Austral\SeoBundle\Index\IndexedUrl;
use Austral\SeoBundle\Index\UrlIndex;
use Austral\SeoBundle\Protection\ProtectionChecker;
use Austral\SeoBundle\Routing\UrlResolver;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Environment;

/**
 * Austral Protection Listener.
 *
 * On the request of a page whose UrlParameter is resolved (attribute UrlResolver::REQUEST_ATTRIBUTE), when its
 * effective access is protected (UrlIndex):
 * - kernel.controller: a visitor who does not open the URL (ProtectionChecker) gets the form of the password, in
 *   place of the controller, when the URL has password lists; otherwise (URL reserved to the role of the
 *   protection) the access is denied (the firewall sends him to the login page);
 * - kernel.response: the answer of a protected URL is private.
 *
 * The form is the template TEMPLATE, overridden in templates/bundles/AustralSeoBundle/protection/unlock.html.twig.
 *
 * @template T of object
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class ProtectionListener
{
  /**
   * Template of the form of the password.
   */
  public const string TEMPLATE = '@AustralSeo/protection/unlock.html.twig';

  /**
   * Attribute of the request of a protected URL.
   */
  public const string PROTECTED_ATTRIBUTE = '_austral_seo_protected';

  /**
   * Flash message of an error of the form.
   */
  public const string FLASH_ERROR = 'austral_seo_protection_error';

  /**
   * ProtectionListener constructor
   *
   * @param UrlResolver<T>                 $urlResolver
   * @param UrlIndex<T>                    $urlIndex
   * @param ProtectionChecker<T>           $protectionChecker
   * @param Environment                    $twig
   * @param UrlGeneratorInterface          $router
   * @param CsrfTokenManagerInterface|null $csrfTokenManager
   */
  public function __construct(
    private readonly UrlResolver $urlResolver,
    private readonly UrlIndex $urlIndex,
    private readonly ProtectionChecker $protectionChecker,
    private readonly Environment $twig,
    private readonly UrlGeneratorInterface $router,
    private readonly ?CsrfTokenManagerInterface $csrfTokenManager = null,
  ) {
  }

  /**
   * onController
   * Listener of kernel.controller.
   *
   * @param ControllerEvent $event
   *
   * @return void
   *
   * @throws AccessDeniedException when the URL has no password list and the user does not have the role of the protection
   */
  public function onController(ControllerEvent $event): void
  {
    if (!$event->isMainRequest())
    {
      return;
    }
    $request = $event->getRequest();
    $urlParameter = $this->urlResolver->getRequestUrlParameter($request);
    if (null === $urlParameter)
    {
      return;
    }
    $indexedUrl = $this->indexedUrl($urlParameter);
    if (!$indexedUrl->isProtected())
    {
      return;
    }
    $request->attributes->set(self::PROTECTED_ATTRIBUTE, true);
    if ($this->protectionChecker->isGranted($indexedUrl))
    {
      return;
    }
    if (!$this->protectionChecker->needsPassword($indexedUrl))
    {
      throw new AccessDeniedException('This page is reserved to the users with the role of the protection.');
    }
    $event->setController(fn (): Response => $this->unlockForm($request, $indexedUrl));
  }

  /**
   * onResponse
   * Listener of kernel.response.
   *
   * @param ResponseEvent $event
   *
   * @return void
   */
  public function onResponse(ResponseEvent $event): void
  {
    if ($event->isMainRequest() && true === $event->getRequest()->attributes->get(self::PROTECTED_ATTRIBUTE))
    {
      $event->getResponse()->setPrivate();
    }
  }

  /**
   * unlockForm
   * The page of the form of the password of a URL.
   *
   * @param Request    $request
   * @param IndexedUrl $indexedUrl
   *
   * @return Response
   */
  private function unlockForm(Request $request, IndexedUrl $indexedUrl): Response
  {
    $errors = [];
    $session = $request->hasSession() ? $request->getSession() : null;
    if ($session instanceof FlashBagAwareSessionInterface)
    {
      $errors = $session->getFlashBag()->get(self::FLASH_ERROR);
    }
    $content = $this->twig->render(self::TEMPLATE, [
      'url_parameter' => $indexedUrl,
      'action' => $this->router->generate(ProtectionController::ROUTE_UNLOCK),
      'csrf_token' => $this->csrfTokenManager?->getToken(ProtectionController::CSRF_TOKEN_ID)->getValue(),
      'errors' => $errors,
    ]);
    $response = new Response($content, Response::HTTP_FORBIDDEN);
    $response->setPrivate();

    return $response;
  }

  /**
   * indexedUrl
   * The URL of the request in the index (effective access), or made from the entity when the index does not have it.
   *
   * @param UrlParameterInterface<T> $urlParameter
   *
   * @return IndexedUrl
   */
  private function indexedUrl(UrlParameterInterface $urlParameter): IndexedUrl
  {
    $indexedUrl = $this->urlIndex->findById($urlParameter->getId(), $urlParameter->getContext());
    if (null !== $indexedUrl)
    {
      return $indexedUrl;
    }
    $passwordListIds = [];
    foreach ($urlParameter->getPasswordLists() as $passwordList)
    {
      $passwordListIds[] = $passwordList->getId();
    }

    return new IndexedUrl(
      $urlParameter->getId(),
      (string) $urlParameter->getObjectClass(),
      (string) $urlParameter->getObjectId(),
      $urlParameter->getContext(),
      $urlParameter->getPath(),
      $urlParameter->getName(),
      $urlParameter->getStatus(),
      $urlParameter->getAccess(),
      $passwordListIds,
    );
  }
}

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

namespace Austral\SeoBundle\Controller;

use Austral\SeoBundle\Context\UrlContextProviderInterface;
use Austral\SeoBundle\Index\IndexedUrl;
use Austral\SeoBundle\Index\UrlIndex;
use Austral\SeoBundle\Listener\ProtectionListener;
use Austral\SeoBundle\Protection\ProtectionChecker;
use Austral\SeoBundle\Routing\UrlGenerator;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * Austral Protection Controller.
 *
 * Route austral_seo_protection_unlock (POST): the password given in the form of a protected URL. The CSRF token is
 * checked first, then the rate limiter by IP of symfony/rate-limiter ("austral_seo_unlock", one token by attempt),
 * then the URL is searched in the contexts of the host of the request only, in every language: the route has no
 * language (the same 404 when it does not exist, is a URL of another host, is not published or does not ask for a
 * password: never a redirection to the path of a draft), then the rate limiter by URL ("austral_seo_unlock_url", one
 * token by password refused only); both are added by the extension. A valid password is kept in the session for its list (ProtectionChecker::unlock()). The visitor always goes back to the URL
 * of the protected page computed by UrlGenerator (never to a URL given by the form), with an error message when the
 * password is refused.
 *
 * @template T of object
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ProtectionController
{
  /**
   * Route of the form of the password.
   */
  public const string ROUTE_UNLOCK = 'austral_seo_protection_unlock';

  /**
   * Identifier of the CSRF token of the form.
   */
  public const string CSRF_TOKEN_ID = 'austral_seo_unlock';

  /**
   * Rate limiter of the form by IP (framework.rate_limiter.austral_seo_unlock, added by the extension).
   */
  public const string RATE_LIMITER = 'austral_seo_unlock';

  /**
   * Rate limiter of the form by URL (framework.rate_limiter.austral_seo_unlock_url, added by the extension).
   */
  public const string RATE_LIMITER_URL = 'austral_seo_unlock_url';

  /**
   * ProtectionController constructor
   *
   * @param UrlIndex<T>                    $urlIndex
   * @param ProtectionChecker<T>           $protectionChecker
   * @param UrlGenerator<T>                $urlGenerator
   * @param UrlContextProviderInterface    $urlContextProvider
   * @param RateLimiterFactoryInterface    $rateLimiter        By IP
   * @param RateLimiterFactoryInterface    $urlRateLimiter     By URL
   * @param CsrfTokenManagerInterface|null $csrfTokenManager   null without the CSRF protection: every password is refused
   */
  public function __construct(
    private readonly UrlIndex $urlIndex,
    private readonly ProtectionChecker $protectionChecker,
    private readonly UrlGenerator $urlGenerator,
    private readonly UrlContextProviderInterface $urlContextProvider,
    private readonly RateLimiterFactoryInterface $rateLimiter,
    private readonly RateLimiterFactoryInterface $urlRateLimiter,
    private readonly ?CsrfTokenManagerInterface $csrfTokenManager = null,
  ) {
  }

  /**
   * unlock
   *
   * @param Request $request
   *
   * @return Response
   *
   * @throws BadRequestHttpException when the CSRF token is not valid
   * @throws NotFoundHttpException   when the URL does not exist in the contexts of the host, is not published or
   *                                 does not ask for a password
   */
  public function unlock(Request $request): Response
  {
    if (null === $this->csrfTokenManager || !$this->csrfTokenManager->isTokenValid(new CsrfToken(self::CSRF_TOKEN_ID, $request->request->getString('_token'))))
    {
      throw new BadRequestHttpException('Invalid CSRF token.');
    }
    $error = null;
    if (!$this->rateLimiter->create($request->getClientIp() ?? 'unknown')->consume()->isAccepted())
    {
      $error = 'protection.errors.tooManyAttempts';
    }
    $urlParameterId = $request->request->getString('url_parameter');
    $indexedUrl = '' !== $urlParameterId ? $this->indexedUrl($request, $urlParameterId) : null;
    // The same answer for a URL that does not exist, a draft and a URL without password: nothing is told about it
    if (null === $indexedUrl || !$indexedUrl->isPublished() || !$this->protectionChecker->needsPassword($indexedUrl))
    {
      throw new NotFoundHttpException('Unknown URL.');
    }
    // The attempts on a URL are counted only when its password is refused, so that valid passwords never lock a page:
    // its limit is read without a token, then a token is taken on a refusal. Parallel requests may read the limit
    // before one of them takes its token, so a few more attempts than the limit may pass on a URL; this overrun is
    // bounded by the rate limiter by IP, consumed on every attempt.
    $urlLimiter = $this->urlRateLimiter->create($indexedUrl->getId());
    if (null === $error && 0 === $urlLimiter->consume(0)->getRemainingTokens())
    {
      $error = 'protection.errors.tooManyAttempts';
    }
    if (null === $error && !$this->protectionChecker->unlock($indexedUrl, $request->request->getString('password')))
    {
      $urlLimiter->consume();
      $error = 'protection.errors.password';
    }
    if (null !== $error)
    {
      $session = $request->hasSession() ? $request->getSession() : null;
      if ($session instanceof FlashBagAwareSessionInterface)
      {
        $session->getFlashBag()->add(ProtectionListener::FLASH_ERROR, $error);
      }
    }

    return new RedirectResponse($this->urlGenerator->generate($indexedUrl) ?? '/', Response::HTTP_SEE_OTHER);
  }

  /**
   * indexedUrl
   * A URL by its identifier: in the current context, then in the other contexts served by the host of the request (the
   * other languages of the site). A context whose host is not known is served when it has the domain of the current one.
   *
   * @param Request $request
   * @param string  $urlParameterId
   *
   * @return IndexedUrl|null null when the URL does not exist or is a URL of another host
   */
  private function indexedUrl(Request $request, string $urlParameterId): ?IndexedUrl
  {
    $currentContext = $this->urlContextProvider->getCurrentContext();
    $indexedUrl = $this->urlIndex->findById($urlParameterId, $currentContext, false);
    if (null !== $indexedUrl)
    {
      return $indexedUrl;
    }
    foreach ($this->urlContextProvider->getContexts() as $context)
    {
      $host = $this->urlContextProvider->getHost($context);
      $isServed = null !== $host ? $host === $request->getHost() : $context->domainId === $currentContext->domainId;
      $indexedUrl = $isServed ? $this->urlIndex->findById($urlParameterId, $context, false) : null;
      if (null !== $indexedUrl)
      {
        return $indexedUrl;
      }
    }

    return null;
  }
}

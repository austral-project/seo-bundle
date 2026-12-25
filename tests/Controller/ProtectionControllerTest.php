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

namespace Austral\SeoBundle\Tests\Controller;

use Austral\Contracts\Enum\PublicationStatus;
use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Controller\ProtectionController;
use Austral\SeoBundle\Index\IndexedUrl;
use Austral\SeoBundle\Listener\ProtectionListener;
use Austral\SeoBundle\Protection\ProtectionChecker;
use Austral\SeoBundle\Routing\UrlGenerator;
use Austral\SeoBundle\Tests\Fixtures\Entity\Page;
use Austral\SeoBundle\Tests\Fixtures\MultiDomainUrlContextProvider;
use Austral\SeoBundle\Tests\Fixtures\SeoKit;
use Austral\SeoBundle\Tests\Fixtures\TestRouter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;
use Symfony\Component\Security\Csrf\CsrfTokenManager;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Csrf\TokenGenerator\UriSafeTokenGenerator;
use Symfony\Component\Security\Csrf\TokenStorage\SessionTokenStorage;

/**
 * The form of the password of a protected URL (POST): CSRF token, rate limiter, password of one of the lists of the
 * URL, rate limiters by visitor and by URL; always back to the URL of the page.
 */
#[CoversClass(ProtectionController::class)]
final class ProtectionControllerTest extends TestCase
{
  public function testAValidPasswordOpensThePage(): void
  {
    [$kit, $page] = $this->protectedPage();
    $session = $this->session($kit);
    $controller = $this->controller($kit);

    $response = $controller->unlock($this->post($kit, $page, 'secret'));

    self::assertInstanceOf(RedirectResponse::class, $response);
    self::assertSame(Response::HTTP_SEE_OTHER, $response->getStatusCode());
    self::assertSame('/private', $response->getTargetUrl());
    self::assertSame([], $session->getFlashBag()->peekAll());
    self::assertTrue($this->checker($kit)->isGranted($this->indexed($kit, $page)));
  }

  /**
   * @return iterable<string, array{string}>
   */
  public static function givenTargets(): iterable
  {
    yield 'path of the site' => ['/private?tab=2'];
    yield 'other host' => ['https://evil.test/'];
    yield 'protocol-relative' => ['//evil.test/'];
    yield 'backslash' => ['/\\evil.test/'];
    yield 'javascript' => ['javascript:alert(1)'];
    yield 'tab' => ["/\t/evil.test/"];
    yield 'line feed' => ["/\n/evil.test/"];
  }

  /**
   * The page to go back to is always the URL of the protected page, computed: a target sent by the form is ignored.
   */
  #[DataProvider('givenTargets')]
  public function testThePageToGoBackToIsTheUrlOfThePage(string $target): void
  {
    [$kit, $page] = $this->protectedPage();
    $this->session($kit);
    $request = $this->post($kit, $page, 'secret');
    $request->request->set('target', $target);

    $response = $this->controller($kit)->unlock($request);

    self::assertInstanceOf(RedirectResponse::class, $response);
    self::assertSame('/private', $response->getTargetUrl());
  }

  public function testAWrongPassword(): void
  {
    [$kit, $page] = $this->protectedPage();
    $session = $this->session($kit);

    $response = $this->controller($kit)->unlock($this->post($kit, $page, 'wrong'));

    self::assertInstanceOf(RedirectResponse::class, $response);
    self::assertSame('/private', $response->getTargetUrl());
    self::assertSame(['protection.errors.password'], $session->getFlashBag()->get(ProtectionListener::FLASH_ERROR));
    self::assertFalse($this->checker($kit)->isGranted($this->indexed($kit, $page)));
  }

  /**
   * @return iterable<string, array{string|null}>
   */
  public static function invalidTokens(): iterable
  {
    yield 'wrong' => ['wrong'];
    yield 'missing' => [null];
  }

  /**
   * An invalid CSRF token: 400, checked before anything else (even an unknown URL).
   */
  #[DataProvider('invalidTokens')]
  public function testAnInvalidCsrfTokenIsABadRequest(?string $token): void
  {
    [$kit, $page] = $this->protectedPage();
    $this->session($kit);
    $request = $this->post($kit, $page, 'secret');
    $request->request->set('url_parameter', 'unknown');
    if (null === $token)
    {
      $request->request->remove('_token');
    }
    else
    {
      $request->request->set('_token', $token);
    }

    try
    {
      $this->controller($kit)->unlock($request);
      self::fail('A bad request.');
    }
    catch (BadRequestHttpException $exception)
    {
      self::assertSame(Response::HTTP_BAD_REQUEST, $exception->getStatusCode());
    }
    self::assertFalse($this->checker($kit)->isGranted($this->indexed($kit, $page)));
  }

  /**
   * Without the CSRF protection of the application, the form is refused (never opened without token).
   */
  public function testWithoutCsrfProtectionNothingIsOpened(): void
  {
    [$kit, $page] = $this->protectedPage();
    $this->session($kit);
    $controller = new ProtectionController($kit->index, $this->checker($kit), $this->urlGenerator($kit), $kit->contextProvider, $this->limiter(), $this->limiter());

    try
    {
      $controller->unlock($this->post($kit, $page, 'secret'));
      self::fail('A bad request.');
    }
    catch (BadRequestHttpException)
    {
    }
    self::assertFalse($this->checker($kit)->isGranted($this->indexed($kit, $page)));
  }

  /**
   * After the attempts of a visitor (IP), even the right password is refused; another visitor is not limited.
   */
  public function testTheAttemptsOfAVisitorAreLimited(): void
  {
    [$kit, $page] = $this->protectedPage();
    $session = $this->session($kit);
    $controller = $this->controller($kit, $this->limiter(2));

    $controller->unlock($this->post($kit, $page, 'wrong'));
    $controller->unlock($this->post($kit, $page, 'wrong'));
    $session->getFlashBag()->clear();
    $controller->unlock($this->post($kit, $page, 'secret'));

    self::assertSame(['protection.errors.tooManyAttempts'], $session->getFlashBag()->get(ProtectionListener::FLASH_ERROR));
    self::assertFalse($this->checker($kit)->isGranted($this->indexed($kit, $page)));

    $other = $this->post($kit, $page, 'secret');
    $other->server->set('REMOTE_ADDR', '10.0.0.2');
    $controller->unlock($other);
    self::assertTrue($this->checker($kit)->isGranted($this->indexed($kit, $page)));
  }

  /**
   * The attempts on a URL are limited too, whatever the IP (a distributed attack); another URL is not limited.
   */
  public function testTheAttemptsOnAUrlAreLimited(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('Private');
    $other = $kit->page('Other');
    $kit->save();
    $list = $kit->passwordList('Customers', ['secret']);
    $kit->protect($page, [$list]);
    $kit->protect($other, [$list]);
    $session = $this->session($kit);
    $controller = $this->controller($kit, null, $this->limiter(2));

    foreach (['10.0.0.1', '10.0.0.2'] as $ip)
    {
      $request = $this->post($kit, $page, 'wrong');
      $request->server->set('REMOTE_ADDR', $ip);
      $controller->unlock($request);
    }
    $session->getFlashBag()->clear();
    $request = $this->post($kit, $page, 'secret');
    $request->server->set('REMOTE_ADDR', '10.0.0.3');
    $controller->unlock($request);

    self::assertSame(['protection.errors.tooManyAttempts'], $session->getFlashBag()->get(ProtectionListener::FLASH_ERROR));
    self::assertFalse($this->checker($kit)->isGranted($this->indexed($kit, $page)));

    $request = $this->post($kit, $other, 'secret');
    $request->server->set('REMOTE_ADDR', '10.0.0.3');
    $controller->unlock($request);
    self::assertTrue($this->checker($kit)->isGranted($this->indexed($kit, $other)));
  }

  /**
   * The limit of a URL counts the refused passwords only: the right password does not use it.
   */
  public function testTheRightPasswordDoesNotUseTheLimitOfTheUrl(): void
  {
    [$kit, $page] = $this->protectedPage();
    $session = $this->session($kit);
    $controller = $this->controller($kit, null, $this->limiter(1));

    foreach (['10.0.0.1', '10.0.0.2', '10.0.0.3'] as $ip)
    {
      $request = $this->post($kit, $page, 'secret');
      $request->server->set('REMOTE_ADDR', $ip);
      $controller->unlock($request);
    }

    self::assertSame([], $session->getFlashBag()->peekAll());
    self::assertTrue($this->checker($kit)->isGranted($this->indexed($kit, $page)));

    $controller->unlock($this->post($kit, $page, 'wrong'));
    self::assertSame(['protection.errors.password'], $session->getFlashBag()->get(ProtectionListener::FLASH_ERROR));
    $controller->unlock($this->post($kit, $page, 'secret'));
    self::assertSame(['protection.errors.tooManyAttempts'], $session->getFlashBag()->get(ProtectionListener::FLASH_ERROR), 'The limit is reached by the refused password.');
  }

  /**
   * An unknown URL: 404, the attempt counted for the visitor.
   */
  public function testAnUnknownUrlIsCountedForTheVisitor(): void
  {
    [$kit, $page] = $this->protectedPage();
    $session = $this->session($kit);
    $controller = $this->controller($kit, $this->limiter(1));
    $request = $this->post($kit, $page, 'secret');
    $request->request->set('url_parameter', 'unknown');
    try
    {
      $controller->unlock($request);
      self::fail('Not found.');
    }
    catch (NotFoundHttpException)
    {
    }

    $controller->unlock($this->post($kit, $page, 'secret'));

    self::assertSame(['protection.errors.tooManyAttempts'], $session->getFlashBag()->get(ProtectionListener::FLASH_ERROR));
    self::assertFalse($this->checker($kit)->isGranted($this->indexed($kit, $page)));
  }

  public function testAnUnknownUrl(): void
  {
    [$kit, $page] = $this->protectedPage();
    $this->session($kit);
    $request = $this->post($kit, $page, 'secret');
    $request->request->set('url_parameter', 'unknown');

    $this->expectException(NotFoundHttpException::class);
    $this->controller($kit)->unlock($request);
  }

  /**
   * @return iterable<string, array{string}>
   */
  public static function urlsWithoutForm(): iterable
  {
    yield 'draft' => ['draft'];
    yield 'unpublished' => ['unpublished'];
    yield 'public' => ['public'];
    yield 'protected without list' => ['without list'];
  }

  /**
   * The same 404 as an unknown URL for a URL that does not ask for a password or is not published: nothing is told
   * about it, never a redirection to a draft.
   */
  #[DataProvider('urlsWithoutForm')]
  public function testAUrlWithoutPasswordOrNotPublishedIsUnknown(string $case): void
  {
    $kit = new SeoKit();
    $page = $kit->page('Private');
    $kit->save();
    $list = $kit->passwordList('Customers', ['secret']);
    match ($case)
    {
      'draft', 'unpublished' => $kit->protect($page, [$list])->getId(),
      'without list' => $kit->protect($page)->getId(),
      default => '',
    };
    if ('draft' === $case || 'unpublished' === $case)
    {
      $url = $kit->url($page);
      self::assertNotNull($url);
      $url->setStatus('draft' === $case ? PublicationStatus::Draft : PublicationStatus::Unpublished);
      $kit->save();
    }
    $this->session($kit);

    $this->expectException(NotFoundHttpException::class);
    $this->expectExceptionMessage('Unknown URL.');
    $this->controller($kit)->unlock($this->post($kit, $page, 'secret'));
  }

  /**
   * A sub-page of a page protected by a list: its form is the one of its parent.
   */
  public function testASubPageOfAProtectedPageHasItsForm(): void
  {
    $kit = new SeoKit();
    $private = $kit->page('Private');
    $child = $kit->page('Child', $private);
    $kit->save();
    $kit->protect($private, [$kit->passwordList('Customers', ['secret'])]);
    $this->session($kit);

    $response = $this->controller($kit)->unlock($this->post($kit, $child, 'secret'));

    self::assertInstanceOf(RedirectResponse::class, $response);
    self::assertSame('/private/child', $response->getTargetUrl());
    self::assertTrue($this->checker($kit)->isGranted($this->indexed($kit, $child)));
  }

  /**
   * The route of the form has no language: the request is in the first language, the password opens the page of the
   * other one, and the visitor goes back to it.
   */
  public function testThePasswordOpensThePageOfAnotherLanguage(): void
  {
    $kit = new SeoKit(['languages' => ['fr', 'en'], 'routes' => ['page' => 'test_localized_page', 'homepage' => 'test_localized_homepage']]);
    $page = $kit->page('Private');
    $kit->save();
    $kit->protect($page, [$kit->passwordList('Customers', ['secret'])], $kit->context('en'));
    $session = $this->session($kit);
    $kit->httpRequest->setLanguage('fr');
    $english = $this->indexedIn($kit, $page, $kit->context('en'));
    $request = $this->post($kit, $page, 'wrong');
    $request->request->set('url_parameter', $english->id);
    $controller = $this->controller($kit);

    $response = $controller->unlock($request);
    self::assertInstanceOf(RedirectResponse::class, $response);
    self::assertSame('/en/private', $response->getTargetUrl());
    self::assertSame(['protection.errors.password'], $session->getFlashBag()->get(ProtectionListener::FLASH_ERROR));
    self::assertFalse($this->checker($kit)->isGranted($english));

    $request->request->set('password', 'secret');
    $response = $controller->unlock($request);
    self::assertInstanceOf(RedirectResponse::class, $response);
    self::assertSame('/en/private', $response->getTargetUrl());
    self::assertTrue($this->checker($kit)->isGranted($english));
  }

  /**
   * @return iterable<string, array{UrlContext, array<string, string>, bool}>
   */
  public static function contextsOfTheUrl(): iterable
  {
    yield 'other language, host of the request' => [new UrlContext('a', 'en'), ['a' => 'localhost', 'b' => 'other.test'], true];
    yield 'other language, host not known' => [new UrlContext('a', 'en'), [], true];
    yield 'other host' => [new UrlContext('b', 'fr'), ['a' => 'localhost', 'b' => 'other.test'], false];
    yield 'other domain, host not known' => [new UrlContext('b', 'fr'), ['a' => 'localhost'], false];
    yield 'other language on another host' => [new UrlContext('a', 'en'), ['a' => 'other.test'], false];
  }

  /**
   * The URL is searched in the contexts of the host of the request only: the URL of another host is unknown.
   *
   * @param array<string, string> $hosts
   */
  #[DataProvider('contextsOfTheUrl')]
  public function testAUrlOfAnotherHostIsUnknown(UrlContext $context, array $hosts, bool $isFound): void
  {
    $kit = new SeoKit([], new MultiDomainUrlContextProvider([new UrlContext('a', 'fr'), new UrlContext('a', 'en'), new UrlContext('b', 'fr')], $hosts));
    $page = $kit->page('Private');
    $kit->save();
    $kit->protect($page, [$kit->passwordList('Customers', ['secret'])], $context);
    $this->session($kit);
    $url = $this->indexedIn($kit, $page, $context);
    $request = $this->post($kit, $page, 'secret');
    $request->request->set('url_parameter', $url->id);

    if (!$isFound)
    {
      $this->expectException(NotFoundHttpException::class);
    }
    $response = $this->controller($kit)->unlock($request);

    self::assertInstanceOf(RedirectResponse::class, $response);
    self::assertSame('/private', $response->getTargetUrl());
    self::assertTrue($this->checker($kit)->isGranted($url));
  }

  /**
   * A protected page with the password list "Customers" (password "secret").
   *
   * @return array{SeoKit, Page}
   */
  private function protectedPage(): array
  {
    $kit = new SeoKit();
    $page = $kit->page('Private');
    $kit->save();
    $kit->protect($page, [$kit->passwordList('Customers', ['secret'])]);

    return [$kit, $page];
  }

  private function indexed(SeoKit $kit, Page $page): IndexedUrl
  {
    return $this->indexedIn($kit, $page);
  }

  /**
   * The URL of a page in a context, the current one by default.
   */
  private function indexedIn(SeoKit $kit, Page $page, ?UrlContext $context = null): IndexedUrl
  {
    $indexedUrl = $kit->index->find(Page::class, $page->getId(), $context);
    self::assertInstanceOf(IndexedUrl::class, $indexedUrl);

    return $indexedUrl;
  }

  /**
   * The session of the visitor, on the page of the form.
   */
  private function session(SeoKit $kit): Session
  {
    $session = new Session(new MockArraySessionStorage());
    $session->start();
    $request = Request::create('/private');
    $request->setSession($session);
    $kit->requestStack->push($request);

    return $session;
  }

  /**
   * The form sent, with the CSRF token of the session.
   */
  private function post(SeoKit $kit, Page $page, string $password): Request
  {
    $main = $kit->requestStack->getMainRequest();
    self::assertNotNull($main);
    $request = Request::create('/austral-seo/unlock', 'POST', [
      '_token' => $this->csrfTokenManager($kit)->getToken(ProtectionController::CSRF_TOKEN_ID)->getValue(),
      'url_parameter' => $this->indexed($kit, $page)->id,
      'password' => $password,
    ]);
    $request->setSession($main->getSession());

    return $request;
  }

  private function csrfTokenManager(SeoKit $kit): CsrfTokenManagerInterface
  {
    return new CsrfTokenManager(new UriSafeTokenGenerator(), new SessionTokenStorage($kit->requestStack));
  }

  /**
   * @return ProtectionChecker<object>
   */
  private function checker(SeoKit $kit): ProtectionChecker
  {
    return new ProtectionChecker($kit->requestStack, $kit->passwordLists, $kit->configuration, SeoKit::SECRET);
  }

  /**
   * @return UrlGenerator<object>
   */
  private function urlGenerator(SeoKit $kit): UrlGenerator
  {
    return new UrlGenerator(TestRouter::create(), $kit->requestStack, $kit->index, $kit->contextProvider, $kit->registry, $kit->configuration);
  }

  /**
   * A rate limiter in memory, generous by default.
   */
  private function limiter(int $limit = 100): RateLimiterFactory
  {
    return new RateLimiterFactory(['id' => ProtectionController::RATE_LIMITER, 'policy' => 'fixed_window', 'limit' => $limit, 'interval' => '1 minute'], new InMemoryStorage());
  }

  /**
   * @return ProtectionController<object>
   */
  private function controller(SeoKit $kit, ?RateLimiterFactory $rateLimiter = null, ?RateLimiterFactory $urlRateLimiter = null): ProtectionController
  {
    return new ProtectionController($kit->index, $this->checker($kit), $this->urlGenerator($kit), $kit->contextProvider, $rateLimiter ?? $this->limiter(), $urlRateLimiter ?? $this->limiter(), $this->csrfTokenManager($kit));
  }
}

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

namespace Austral\SeoBundle\Tests\Listener;

use Austral\SeoBundle\Enum\UrlAccess;
use Austral\SeoBundle\Listener\ProtectionListener;
use Austral\SeoBundle\Protection\ProtectionChecker;
use Austral\SeoBundle\Routing\UrlResolver;
use Austral\SeoBundle\Tests\Fixtures\Entity\Page;
use Austral\SeoBundle\Tests\Fixtures\Entity\UrlParameter;
use Austral\SeoBundle\Tests\Fixtures\SeoKit;
use Austral\SeoBundle\Tests\Fixtures\TestRouter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Csrf\CsrfTokenManager;
use Symfony\Component\Security\Csrf\TokenGenerator\UriSafeTokenGenerator;
use Symfony\Component\Security\Csrf\TokenStorage\SessionTokenStorage;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

/**
 * The check of the protection on kernel.controller, for the request whose URL is resolved: the page, the form of the
 * password (403), or a 403 for the visitors who are not logged; a protected page is private in the caches.
 */
#[CoversClass(ProtectionListener::class)]
final class ProtectionListenerTest extends TestCase
{
  public function testAPublicPageIsNotTouched(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('Public');
    $kit->save();
    $request = $this->request($kit, $kit->url($page));
    $event = $this->controllerEvent($request);
    $controller = $event->getController();

    $this->listener($kit)->onController($event);

    self::assertSame($controller, $event->getController());
    self::assertFalse($request->attributes->has(ProtectionListener::PROTECTED_ATTRIBUTE));
  }

  public function testARequestWithoutUrlIsNotTouched(): void
  {
    $kit = new SeoKit();
    $request = $this->request($kit, null);
    $event = $this->controllerEvent($request);
    $controller = $event->getController();

    $this->listener($kit)->onController($event);

    self::assertSame($controller, $event->getController());
  }

  public function testASubRequestIsNotTouched(): void
  {
    [$kit, $page] = $this->protectedPage();
    $request = $this->request($kit, $kit->url($page));
    $event = $this->controllerEvent($request, HttpKernelInterface::SUB_REQUEST);
    $controller = $event->getController();

    $this->listener($kit)->onController($event);

    self::assertSame($controller, $event->getController());
  }

  /**
   * The form of the password in place of the page, 403 and private.
   */
  public function testTheFormOfThePasswordOfAProtectedPage(): void
  {
    [$kit, $page] = $this->protectedPage();
    $url = $kit->url($page);
    self::assertNotNull($url);
    $request = $this->request($kit, $url, '/private?tab=2');
    $session = $request->getSession();
    self::assertInstanceOf(Session::class, $session);
    $session->getFlashBag()->add(ProtectionListener::FLASH_ERROR, 'protection.errors.password');
    $event = $this->controllerEvent($request);

    $this->listener($kit)->onController($event);
    $response = ($event->getController())();

    self::assertInstanceOf(Response::class, $response);
    self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
    self::assertTrue($response->headers->hasCacheControlDirective('private'));
    self::assertTrue($request->attributes->get(ProtectionListener::PROTECTED_ATTRIBUTE));
    $content = (string) $response->getContent();
    self::assertStringContainsString('<form method="post" action="/austral-seo/unlock">', $content);
    self::assertStringContainsString('name="url_parameter" value="'.$url->getId().'"', $content);
    self::assertStringNotContainsString('name="target"', $content, 'Back to the URL of the page, computed.');
    self::assertStringNotContainsString('Private', $content, 'The name of the page is not shown.');
    self::assertMatchesRegularExpression('/name="_token" value="[^"]+"/', $content);
    self::assertStringContainsString('protection.errors.password', $content);
    self::assertStringContainsString('<meta name="robots" content="noindex, nofollow">', $content);
    self::assertSame([], $session->getFlashBag()->peekAll(), 'The errors are shown once.');
  }

  public function testTheVisitorWhoGaveThePasswordSeesThePage(): void
  {
    [$kit, $page] = $this->protectedPage();
    $request = $this->request($kit, $kit->url($page));
    $indexedUrl = $kit->index->find(Page::class, $page->getId());
    self::assertNotNull($indexedUrl);
    $this->checker($kit)->unlock($indexedUrl, 'secret');
    $event = $this->controllerEvent($request);
    $controller = $event->getController();

    $this->listener($kit)->onController($event);

    self::assertSame($controller, $event->getController());
    self::assertTrue($request->attributes->get(ProtectionListener::PROTECTED_ATTRIBUTE));
  }

  /**
   * Protected by its parent: the protection is read in the index.
   */
  public function testASubPageOfAProtectedPageIsProtected(): void
  {
    $kit = new SeoKit();
    $private = $kit->page('Private');
    $child = $kit->page('Child', $private);
    $kit->save();
    $kit->protect($private, [$kit->passwordList('Customers', ['secret'])]);
    $event = $this->controllerEvent($this->request($kit, $kit->url($child)));

    $this->listener($kit)->onController($event);

    $response = ($event->getController())();
    self::assertInstanceOf(Response::class, $response);
    self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
  }

  /**
   * A URL not in the index yet: its own access.
   */
  public function testAUrlNotInTheIndexIsCheckedWithItsOwnAccess(): void
  {
    $kit = new SeoKit();
    $url = new UrlParameter();
    $url->setObjectClass(Page::class)->setObjectId('new')->setLanguage(SeoKit::DEFAULT_LANGUAGE)->setPath('new')->setAccess(UrlAccess::Protected);
    $url->addPasswordList($kit->passwordList('Customers', ['secret']));
    $event = $this->controllerEvent($this->request($kit, $url));

    $this->listener($kit)->onController($event);

    $response = ($event->getController())();
    self::assertInstanceOf(Response::class, $response);
    self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
  }

  /**
   * Without password list: the users with the role of the protection only, a 403 for the others (logged or not).
   */
  public function testAPageForTheRoleOfTheProtection(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('Members');
    $kit->save();
    $kit->protect($page);
    $request = $this->request($kit, $kit->url($page));

    $event = $this->controllerEvent($request);
    $controller = $event->getController();
    $this->listener($kit, ['ROLE_SEO_PROTECTED_ACCESS'])->onController($event);
    self::assertSame($controller, $event->getController(), 'The role of the protection.');

    $this->expectException(AccessDeniedException::class);
    $this->listener($kit, ['IS_AUTHENTICATED', 'ROLE_USER'])->onController($this->controllerEvent($request));
  }

  public function testTheResponseOfAProtectedPageIsPrivate(): void
  {
    $kit = new SeoKit();
    $request = Request::create('/private');
    $kernel = $this->createStub(HttpKernelInterface::class);
    $public = new Response('', Response::HTTP_OK, ['Cache-Control' => 'public, max-age=600']);
    $this->listener($kit)->onResponse(new ResponseEvent($kernel, $request, HttpKernelInterface::MAIN_REQUEST, $public));
    self::assertTrue($public->headers->hasCacheControlDirective('public'), 'Not a protected page.');

    $request->attributes->set(ProtectionListener::PROTECTED_ATTRIBUTE, true);
    $response = new Response('', Response::HTTP_OK, ['Cache-Control' => 'public, max-age=600']);
    $this->listener($kit)->onResponse(new ResponseEvent($kernel, $request, HttpKernelInterface::MAIN_REQUEST, $response));

    self::assertTrue($response->headers->hasCacheControlDirective('private'));
    self::assertFalse($response->headers->hasCacheControlDirective('public'));
  }

  /**
   * A page with the password list "Customers" (password "secret").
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

  /**
   * The request of a page with a session, its URL resolved (website-bundle).
   */
  private function request(SeoKit $kit, ?UrlParameter $url, string $uri = '/private'): Request
  {
    $session = new Session(new MockArraySessionStorage());
    $session->start();
    $request = Request::create($uri);
    $request->setSession($session);
    if (null !== $url)
    {
      $request->attributes->set(UrlResolver::REQUEST_ATTRIBUTE, $url);
    }
    $kit->requestStack->push($request);

    return $request;
  }

  private function controllerEvent(Request $request, int $requestType = HttpKernelInterface::MAIN_REQUEST): ControllerEvent
  {
    return new ControllerEvent($this->createStub(HttpKernelInterface::class), static fn (): Response => new Response('The page'), $request, $requestType);
  }

  /**
   * @param list<string> $granted
   *
   * @return ProtectionChecker<object>
   */
  private function checker(SeoKit $kit, array $granted = []): ProtectionChecker
  {
    $authorizationChecker = $this->createStub(AuthorizationCheckerInterface::class);
    $authorizationChecker->method('isGranted')->willReturnCallback(static fn (mixed $attribute): bool => \in_array($attribute, $granted, true));

    return new ProtectionChecker($kit->requestStack, $kit->passwordLists, $kit->configuration, SeoKit::SECRET, $authorizationChecker);
  }

  /**
   * @param list<string> $granted
   *
   * @return ProtectionListener<object>
   */
  private function listener(SeoKit $kit, array $granted = []): ProtectionListener
  {
    $loader = new FilesystemLoader();
    $loader->addPath(\dirname(__DIR__, 2).'/templates', 'AustralSeo');
    $twig = new Environment($loader, ['strict_variables' => true]);
    $twig->addExtension(new TranslationExtension());

    return new ProtectionListener(
      new UrlResolver($kit->urlParameters, $kit->redirections, $kit->contextProvider, $kit->registry, $kit->doctrine),
      $kit->index,
      $this->checker($kit, $granted),
      $twig,
      TestRouter::create(),
      new CsrfTokenManager(new UriSafeTokenGenerator(), new SessionTokenStorage($kit->requestStack)),
    );
  }
}

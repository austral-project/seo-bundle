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

namespace Austral\SeoBundle\Tests\Protection;

use Austral\SeoBundle\Index\IndexedUrl;
use Austral\SeoBundle\Protection\ProtectionChecker;
use Austral\SeoBundle\Tests\Fixtures\Entity\Page;
use Austral\SeoBundle\Tests\Fixtures\Entity\Password;
use Austral\SeoBundle\Tests\Fixtures\Entity\PasswordList;
use Austral\SeoBundle\Tests\Fixtures\SeoKit;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * The access of the visitor to the protected URLs: the role of the protection (root always), the logged users for a
 * URL without password list, else a valid password of one of its lists given in the session, checked again on each
 * request.
 */
#[CoversClass(ProtectionChecker::class)]
final class ProtectionCheckerTest extends TestCase
{
  public function testAPublicUrlIsOpen(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('Public');
    $kit->save();

    self::assertTrue($this->checker($kit)->isGranted($this->indexed($kit, $page)));
    self::assertFalse($this->checker($kit)->needsPassword($this->indexed($kit, $page)));
  }

  /**
   * Without password list: the users with the role of the protection (ROLE_SEO_PROTECTED_ACCESS by default) or root
   * only, never every logged user (without security: nobody).
   */
  public function testAUrlWithoutListIsOpenToTheRoleOfTheProtectionOnly(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('Members');
    $kit->save();
    $kit->protect($page);
    $indexedUrl = $this->indexed($kit, $page);

    self::assertFalse($this->checker($kit)->needsPassword($indexedUrl));
    self::assertFalse($this->checker($kit, null)->isGranted($indexedUrl), 'Without security.');
    self::assertFalse($this->checker($kit, [])->isGranted($indexedUrl));
    self::assertFalse($this->checker($kit, ['IS_AUTHENTICATED', 'ROLE_USER'])->isGranted($indexedUrl), 'A logged user.');
    self::assertTrue($this->checker($kit, ['ROLE_SEO_PROTECTED_ACCESS'])->isGranted($indexedUrl));
    self::assertTrue($this->checker($kit, [ProtectionChecker::ROLE_ROOT])->isGranted($indexedUrl));
  }

  public function testTheRoleOfTheProtectionOpensEveryUrl(): void
  {
    $kit = new SeoKit(['protection' => ['role' => 'ROLE_CUSTOMER']]);
    $private = $kit->page('Private');
    $members = $kit->page('Members');
    $kit->save();
    $kit->protect($private, [$kit->passwordList('Customers', ['secret'])]);
    $kit->protect($members);

    foreach ([$private, $members] as $page)
    {
      $indexedUrl = $this->indexed($kit, $page);
      self::assertTrue($this->checker($kit, [ProtectionChecker::ROLE_ROOT])->isGranted($indexedUrl));
      self::assertTrue($this->checker($kit, ['ROLE_CUSTOMER'])->isGranted($indexedUrl));
      self::assertFalse($this->checker($kit, ['ROLE_SEO_PROTECTED_ACCESS'])->isGranted($indexedUrl), 'The default role is replaced.');
      self::assertFalse($this->checker($kit, ['ROLE_OTHER', 'IS_AUTHENTICATED'])->isGranted($indexedUrl), 'A logged user needs the password.');
    }
  }

  /**
   * The role of the protection opens the URLs with password lists without password.
   */
  public function testTheDefaultRoleOfTheProtectionOpensTheUrlsWithAList(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('Private');
    $kit->save();
    $kit->protect($page, [$kit->passwordList('Customers', ['secret'])]);

    self::assertTrue($this->checker($kit, ['ROLE_SEO_PROTECTED_ACCESS'])->isGranted($this->indexed($kit, $page)));
    self::assertFalse($this->checker($kit, ['ROLE_CUSTOMER'])->isGranted($this->indexed($kit, $page)));
  }

  public function testAValidPasswordOpensTheUrl(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('Private');
    $kit->save();
    $kit->protect($page, [$kit->passwordList('Customers', ['secret', 'other'])]);
    $session = $this->session($kit);
    $checker = $this->checker($kit);
    $indexedUrl = $this->indexed($kit, $page);
    $sessionId = $session->getId();

    self::assertTrue($checker->needsPassword($indexedUrl));
    self::assertFalse($checker->isGranted($indexedUrl));
    self::assertTrue($checker->unlock($indexedUrl, 'other'));
    self::assertTrue($checker->isGranted($indexedUrl));
    self::assertNotSame($sessionId, $session->getId(), 'The session is migrated.');
  }

  /**
   * The session keeps the list and the password given, never the password itself nor a global "unlocked".
   */
  public function testTheSessionKeepsTheListAndThePasswordGiven(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('Private');
    $kit->save();
    $list = $kit->passwordList('Customers', ['secret']);
    $kit->protect($page, [$list]);
    $session = $this->session($kit);

    $this->checker($kit)->unlock($this->indexed($kit, $page), 'secret');

    $value = $session->get(ProtectionChecker::SESSION_KEY);
    self::assertIsArray($value);
    self::assertSame([$list->getId()], array_keys($value));
    self::assertSame($list->getPasswords()->first()->getId(), $value[$list->getId()]['password']);
    self::assertIsInt($value[$list->getId()]['at']);
    self::assertIsString($value[$list->getId()]['fingerprint']);
    self::assertNotSame($list->getPasswords()->first()->getHash(), $value[$list->getId()]['fingerprint'], 'Not the hash itself.');
    self::assertStringNotContainsString('secret', serialize($session->all()));
  }

  public function testAWrongPasswordOpensNothing(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('Private');
    $kit->save();
    $kit->protect($page, [$kit->passwordList('Customers', ['secret'])]);
    $session = $this->session($kit);
    $checker = $this->checker($kit);
    $indexedUrl = $this->indexed($kit, $page);

    self::assertFalse($checker->unlock($indexedUrl, 'wrong'));
    self::assertFalse($checker->unlock($indexedUrl, ''));
    self::assertFalse($checker->isGranted($indexedUrl));
    self::assertFalse($session->has(ProtectionChecker::SESSION_KEY));
  }

  public function testNothingToUnlockWithoutSessionOrWithoutList(): void
  {
    $kit = new SeoKit();
    $private = $kit->page('Private');
    $members = $kit->page('Members');
    $kit->save();
    $kit->protect($private, [$kit->passwordList('Customers', ['secret'])]);
    $kit->protect($members);

    self::assertFalse($this->checker($kit)->unlock($this->indexed($kit, $private), 'secret'), 'Without request.');
    $kit->requestStack->push(Request::create('/'));
    self::assertFalse($this->checker($kit)->unlock($this->indexed($kit, $private), 'secret'), 'Without session.');
    self::assertFalse($this->checker($kit)->isGranted($this->indexed($kit, $private)));

    $this->session($kit);
    self::assertFalse($this->checker($kit)->unlock($this->indexed($kit, $members), 'secret'), 'Without list.');
  }

  /**
   * A password opens every URL of its list (and the sub-pages), not the URLs of another list.
   */
  public function testAPasswordOpensTheUrlsOfItsListOnly(): void
  {
    $kit = new SeoKit();
    $first = $kit->page('First');
    $firstChild = $kit->page('First child', $first);
    $second = $kit->page('Second');
    $other = $kit->page('Other');
    $kit->save();
    $customers = $kit->passwordList('Customers', ['secret']);
    $partners = $kit->passwordList('Partners', ['secret']);
    $kit->protect($first, [$customers]);
    $kit->protect($second, [$customers, $partners]);
    $kit->protect($other, [$partners]);
    $this->session($kit);
    $checker = $this->checker($kit);

    self::assertTrue($checker->unlock($this->indexed($kit, $first), 'secret'));

    self::assertTrue($checker->isGranted($this->indexed($kit, $first)));
    self::assertTrue($checker->isGranted($this->indexed($kit, $firstChild)));
    self::assertTrue($checker->isGranted($this->indexed($kit, $second)));
    self::assertFalse($checker->isGranted($this->indexed($kit, $other)), 'The same password in another list.');
  }

  /**
   * The password is checked again on each request: disabled, expired or deleted, it opens nothing any more.
   */
  public function testARevokedPasswordOpensNothing(): void
  {
    foreach (['disabled', 'expired', 'deleted', 'changed', 'same value again'] as $revocation)
    {
      $kit = new SeoKit();
      $page = $kit->page('Private');
      $kit->save();
      $list = $kit->passwordList('Customers', ['secret']);
      $kit->protect($page, [$list]);
      $this->session($kit);
      $checker = $this->checker($kit);
      $checker->unlock($this->indexed($kit, $page), 'secret');
      self::assertTrue($checker->isGranted($this->indexed($kit, $page)));

      $password = $kit->doctrine->find(Password::class, (string) $list->getPasswords()->first()->getId());
      self::assertInstanceOf(Password::class, $password);
      match ($revocation)
      {
        'disabled' => $password->setIsActive(false),
        'expired' => $password->setExpiresAt(new \DateTime('-1 minute')),
        'deleted' => $kit->doctrine->remove($password),
        // A new value: a new hash, the fingerprint kept in the session does not match any more
        'changed' => $password->setPlainPassword('new secret'),
        'same value again' => $password->setPlainPassword('secret'),
      };
      $kit->save();
      // The next request
      $checker->reset();

      self::assertFalse($checker->isGranted($this->indexed($kit, $page)), $revocation);
    }
  }

  /**
   * The URL leaves the list: the password of the list does not open it any more.
   */
  public function testAUrlRemovedFromTheListIsClosed(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('Private');
    $kit->save();
    $customers = $kit->passwordList('Customers', ['secret']);
    $partners = $kit->passwordList('Partners', ['other']);
    $kit->protect($page, [$customers]);
    $this->session($kit);
    $checker = $this->checker($kit);
    $checker->unlock($this->indexed($kit, $page), 'secret');

    $url = $kit->url($page);
    self::assertNotNull($url);
    foreach ($url->getPasswordLists() as $passwordList)
    {
      $url->removePasswordList($passwordList);
    }
    $managed = $kit->doctrine->find(PasswordList::class, $partners->getId());
    self::assertInstanceOf(PasswordList::class, $managed);
    $url->addPasswordList($managed);
    $kit->save();

    self::assertFalse($checker->isGranted($this->indexed($kit, $page)));
  }

  public function testThePasswordExpiresInTheSession(): void
  {
    $kit = new SeoKit(['protection' => ['session_ttl' => 60]]);
    $page = $kit->page('Private');
    $kit->save();
    $list = $kit->passwordList('Customers', ['secret']);
    $kit->protect($page, [$list]);
    $session = $this->session($kit);
    $checker = $this->checker($kit);
    $checker->unlock($this->indexed($kit, $page), 'secret');
    self::assertTrue($checker->isGranted($this->indexed($kit, $page)));

    $value = $session->get(ProtectionChecker::SESSION_KEY);
    self::assertIsArray($value);
    $value[$list->getId()]['at'] = time() - 61;
    $session->set(ProtectionChecker::SESSION_KEY, $value);

    self::assertFalse($checker->isGranted($this->indexed($kit, $page)));
  }

  /**
   * A value of the session that is not a password given is ignored.
   */
  public function testAnInvalidSessionIsIgnored(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('Private');
    $kit->save();
    $list = $kit->passwordList('Customers', ['secret']);
    $kit->protect($page, [$list]);
    $session = $this->session($kit);

    $passwordId = (string) $list->getPasswords()->first()->getId();
    $hash = (string) $list->getPasswords()->first()->getHash();
    $values = [
      'unlocked',
      [$list->getId() => true],
      [$list->getId() => ['password' => 'unknown', 'fingerprint' => 'x', 'at' => time()]],
      [$list->getId() => ['password' => 1, 'fingerprint' => 'x', 'at' => 'now']],
      // The session of the 3.1 shape, without fingerprint
      [$list->getId() => ['password' => $passwordId, 'at' => time()]],
      // A forged fingerprint, or one signed with another secret
      [$list->getId() => ['password' => $passwordId, 'fingerprint' => $hash, 'at' => time()]],
      [$list->getId() => ['password' => $passwordId, 'fingerprint' => hash_hmac('sha256', $hash, 'other-secret'), 'at' => time()]],
    ];
    foreach ($values as $index => $value)
    {
      $session->set(ProtectionChecker::SESSION_KEY, $value);
      self::assertFalse($this->checker($kit)->isGranted($this->indexed($kit, $page)), (string) $index);
    }

    $session->set(ProtectionChecker::SESSION_KEY, [$list->getId() => ['password' => $passwordId, 'fingerprint' => hash_hmac('sha256', $hash, SeoKit::SECRET), 'at' => time()]]);
    self::assertTrue($this->checker($kit)->isGranted($this->indexed($kit, $page)), 'The fingerprint signed with kernel.secret.');
  }

  /**
   * The passwords of a list are read once by request.
   */
  public function testThePasswordsAreReadOnceByRequest(): void
  {
    $kit = new SeoKit();
    $first = $kit->page('First');
    $second = $kit->page('Second');
    $kit->save();
    $list = $kit->passwordList('Customers', ['secret']);
    $kit->protect($first, [$list]);
    $kit->protect($second, [$list]);
    $this->session($kit);
    $checker = $this->checker($kit);
    $checker->unlock($this->indexed($kit, $first), 'secret');
    $firstUrl = $this->indexed($kit, $first);
    $secondUrl = $this->indexed($kit, $second);
    $kit->queries->clear();

    $checker->isGranted($firstUrl);
    $checker->isGranted($secondUrl);

    self::assertSame([], $kit->queries->selects(), 'Read by unlock().');
    $checker->reset();
    $checker->isGranted($firstUrl);
    $checker->isGranted($secondUrl);
    self::assertCount(1, $kit->queries->selects());
  }

  private function indexed(SeoKit $kit, Page $page): IndexedUrl
  {
    $indexedUrl = $kit->index->find(Page::class, $page->getId());
    self::assertInstanceOf(IndexedUrl::class, $indexedUrl);

    return $indexedUrl;
  }

  /**
   * A request with a session.
   */
  private function session(SeoKit $kit): Session
  {
    $session = new Session(new MockArraySessionStorage());
    $session->start();
    $request = Request::create('/');
    $request->setSession($session);
    $kit->requestStack->push($request);

    return $session;
  }

  /**
   * @param list<string>|null $granted the attributes granted to the user, null without security
   *
   * @return ProtectionChecker<object>
   */
  private function checker(SeoKit $kit, ?array $granted = []): ProtectionChecker
  {
    $authorizationChecker = null;
    if (null !== $granted)
    {
      $authorizationChecker = $this->createStub(AuthorizationCheckerInterface::class);
      $authorizationChecker->method('isGranted')->willReturnCallback(static fn (mixed $attribute): bool => \in_array($attribute, $granted, true));
    }

    return new ProtectionChecker($kit->requestStack, $kit->passwordLists, $kit->configuration, SeoKit::SECRET, $authorizationChecker);
  }
}

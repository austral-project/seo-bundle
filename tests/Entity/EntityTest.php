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

namespace Austral\SeoBundle\Tests\Entity;

use Austral\Contracts\File\CropperInterface;
use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Entity\Password as BasePassword;
use Austral\SeoBundle\Entity\PasswordList as BasePasswordList;
use Austral\SeoBundle\Entity\Redirection as BaseRedirection;
use Austral\SeoBundle\Entity\UrlParameter as BaseUrlParameter;
use Austral\SeoBundle\Enum\UrlAccess;
use Austral\SeoBundle\Index\IndexedUrl;
use Austral\SeoBundle\Tests\Fixtures\Entity\Page;
use Austral\SeoBundle\Tests\Fixtures\Entity\Password;
use Austral\SeoBundle\Tests\Fixtures\Entity\PasswordList;
use Austral\SeoBundle\Tests\Fixtures\Entity\Redirection;
use Austral\SeoBundle\Tests\Fixtures\Entity\UrlParameter;
use Austral\SeoBundle\Tests\Fixtures\SerializableObject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The values of the entities of the bundle: the paths and the destinations normalised, the copy of a URL, the
 * passwords hashed and their validity.
 */
#[CoversClass(BaseUrlParameter::class)]
#[CoversClass(BaseRedirection::class)]
#[CoversClass(BasePassword::class)]
#[CoversClass(BasePasswordList::class)]
#[CoversClass(UrlAccess::class)]
final class EntityTest extends TestCase
{
  /**
   * @return iterable<string, array{string, string}>
   */
  public static function lastSegments(): iterable
  {
    yield 'name' => ['Hello World', 'hello-world'];
    yield 'upper case' => ['ABOUT', 'about'];
    yield 'punctuation' => ['What\'s new?', 'what-s-new'];
    // 3.1: the slashes are kept (a segment typed "a/b" in the module of the URLs)
    yield 'slash' => ['Rock/Pop music', 'rock/pop-music'];
  }

  #[DataProvider('lastSegments')]
  public function testTheLastSegmentIsASlug(string $value, string $expected): void
  {
    self::assertSame($expected, new UrlParameter()->setPathLast($value)->getPathLast());
  }

  public function testANewUrl(): void
  {
    $url = new UrlParameter();
    $url->setDomainId('a')->setLanguage('fr')->setPath('about')->setName('About');

    self::assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $url->getId());
    self::assertTrue($url->getIsCreate());
    self::assertTrue($url->isPublished());
    self::assertSame(UrlAccess::Public, $url->getAccess());
    self::assertFalse($url->getAccess()->isProtected());
    self::assertTrue($url->getIsIndex());
    self::assertTrue($url->getIsFollow());
    self::assertTrue($url->getInSitemap());
    self::assertEquals(new UrlContext('a', 'fr'), $url->getContext());
    self::assertSame('About', (string) $url);
    self::assertSame('about', (string) $url->setName(null));
    self::assertTrue(UrlAccess::Protected->isProtected());
  }

  /**
   * A copy is a new URL: its own identifier, its own collection of password lists.
   */
  public function testTheCopyOfAUrl(): void
  {
    $list = new PasswordList();
    $url = new UrlParameter();
    $url->addPasswordList($list)->addPasswordList($list);
    self::assertCount(1, $url->getPasswordLists());

    $copy = clone $url;
    $copy->removePasswordList($list);

    self::assertNotSame($url->getId(), $copy->getId());
    self::assertCount(1, $url->getPasswordLists());
    self::assertCount(0, $copy->getPasswordLists());
  }

  public function testTheSourceAndTheDestinationOfARedirection(): void
  {
    $redirection = new Redirection();
    $redirection->setUrlSource('/old/page/')->setUrlDestination('/new/page/')->setDomainId('a')->setLanguage('en');

    self::assertSame('old/page', $redirection->getUrlSource());
    self::assertSame('new/page', $redirection->getUrlDestination());
    self::assertFalse($redirection->isExternal());
    self::assertSame(Redirection::STATUS_CODE_MOVED_PERMANENTLY, $redirection->getStatusCode());
    self::assertFalse($redirection->getIsActive());
    self::assertEquals(new UrlContext('a', 'en'), $redirection->getContext());
    self::assertSame('old/page', (string) $redirection);

    $redirection->setUrlDestination('HTTPS://www.partner.test/page/');
    self::assertSame('HTTPS://www.partner.test/page/', $redirection->getUrlDestination(), 'An absolute URL is kept.');
    self::assertTrue($redirection->isExternal());

    self::assertNull($redirection->setUrlSource(null)->getUrlSource());
    self::assertNull($redirection->setUrlDestination(null)->getUrlDestination());
    self::assertFalse($redirection->isExternal());
  }

  /**
   * @return iterable<string, array{string}>
   */
  public static function refusedDestinations(): iterable
  {
    yield 'protocol-relative' => ['//evil.test/page'];
    yield 'javascript' => ['javascript:alert(1)'];
    yield 'backslash' => ['/\\evil.test'];
    yield 'user in the authority' => ['https://www.partner.test@evil.test/'];
    yield 'tab' => ["/\t/evil.test"];
  }

  /**
   * Neither a path of the site nor an absolute http / https URL: the destination is not kept.
   */
  #[DataProvider('refusedDestinations')]
  public function testAnUnsafeDestinationIsNotKept(string $destination): void
  {
    self::assertNull(new Redirection()->setUrlDestination($destination)->getUrlDestination());
  }

  /**
   * A path of the site with a query or an anchor: only the slashes around the path are removed.
   */
  public function testAnInternalDestinationWithAQuery(): void
  {
    self::assertSame('search?q=shoes&page=2', new Redirection()->setUrlDestination('/search?q=shoes&page=2')->getUrlDestination());
    self::assertSame('search?q=shoes/', new Redirection()->setUrlDestination('/search?q=shoes/')->getUrlDestination());
    self::assertSame('page#section', new Redirection()->setUrlDestination('/page/#section')->getUrlDestination());
    self::assertNull(new Redirection()->setUrlDestination("/page\n")->getUrlDestination());
  }

  public function testTheUrlIsAnImageCropper(): void
  {
    self::assertInstanceOf(CropperInterface::class, new UrlParameter());
  }

  /**
   * An object with the loader of its URLs (a closure) can be serialized (cache, session): the loader is left out.
   */
  public function testAnObjectWithItsUrlLoaderCanBeSerialized(): void
  {
    $page = new Page('About', null, 'about-us');
    $page->setUrlParameterLoader(static fn (): ?IndexedUrl => null);

    $copy = unserialize(serialize($page));

    self::assertInstanceOf(Page::class, $copy);
    self::assertSame($page->getId(), $copy->getId());
    self::assertSame('About', $copy->getName());
    self::assertSame('about-us', $copy->getSlug());
    self::assertNull($copy->getUrlParameter(), 'No loader until Doctrine loads it again.');
  }

  /**
   * The private properties of the parent classes and the readonly properties are kept.
   */
  public function testTheSerializationKeepsThePropertiesOfTheParents(): void
  {
    $object = new SerializableObject('secret', 'code');
    $object->name = 'Name';
    $object->setUrlParameterLoader(static fn (): ?IndexedUrl => null);

    $copy = unserialize(serialize($object));

    self::assertInstanceOf(SerializableObject::class, $copy);
    self::assertSame('secret', $copy->getSecret());
    self::assertSame('code', $copy->getCode());
    self::assertSame('own', $copy->getOwn());
    self::assertSame('Name', $copy->name);
    self::assertNull($copy->getUrlParameter());
    self::assertArrayNotHasKey("\0*\0urlParameterLoader", $object->__serialize());
  }

  public function testThePasswordIsHashed(): void
  {
    $password = new Password();
    self::assertFalse($password->verify('secret'), 'No password.');
    self::assertFalse($password->isValid());

    $password->setPlainPassword('secret');
    $hash = $password->getHash();

    self::assertNotNull($hash);
    self::assertNotSame('secret', $hash);
    self::assertTrue($password->verify('secret'));
    self::assertFalse($password->verify('Secret'));
    self::assertFalse($password->verify(''));
    self::assertTrue($password->isValid());

    $password->setPlainPassword('');
    $password->setPlainPassword(null);
    self::assertSame($hash, $password->getHash(), 'An empty password keeps the saved one.');
  }

  public function testTheValidityOfAPassword(): void
  {
    $password = new Password();
    $password->setPlainPassword('secret');

    $password->setExpiresAt(new \DateTime('+1 day'));
    self::assertTrue($password->isValid());
    self::assertFalse($password->isValid(new \DateTimeImmutable('+2 days')));

    $password->setExpiresAt(new \DateTime('-1 second'));
    self::assertFalse($password->isValid());

    $password->setExpiresAt(null)->setIsActive(false);
    self::assertFalse($password->isValid());
  }

  public function testThePasswordsOfAList(): void
  {
    $list = new PasswordList();
    $password = new Password();

    $list->addPassword($password)->addPassword($password);
    self::assertCount(1, $list->getPasswords());
    self::assertSame($list, $password->getPasswordList());

    $list->removePassword($password);
    self::assertCount(0, $list->getPasswords());
    self::assertNull($password->getPasswordList());
  }
}

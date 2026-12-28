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

namespace Austral\SeoBundle\Tests\Bridge\Admin;

use Austral\SecurityBundle\Entity\Interfaces\UserInterface;
use Austral\SeoBundle\Entity\Interfaces\JsonLdMappingInterface;
use Austral\SeoBundle\Entity\Interfaces\JsonLdMappingTranslateInterface;
use Austral\SeoBundle\Tests\Fixtures\Admin\AdminKernel;
use Austral\SeoBundle\Tests\Fixtures\Admin\Entity\User;
use Austral\SeoBundle\Tests\Fixtures\Admin\UrlContextScope;
use Austral\SeoBundle\Tests\Fixtures\Entity\Page;
use Austral\SeoBundle\Tests\Fixtures\Entity\UrlParameter;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\DomCrawler\Form;
use Symfony\Component\ErrorHandler\ErrorHandler;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * The test application on an empty database, with a root user and an administrator who is not root.
 */
abstract class AdminWebTestCase extends WebTestCase
{
  final protected KernelBrowser $client;

  /**
   * false: the application disables the module of the URLs.
   */
  protected static bool $withUrlModule = true;

  /**
   * Languages of the URLs of the application: a context by language.
   *
   * @var list<string>
   */
  protected static array $languages = ['en'];

  /**
   * Domains of the application (the choices of a domain in the forms of the admin): none, a single domain.
   *
   * @var list<string>
   */
  protected static array $domains = [];

  /**
   * @param array<string, mixed> $options
   */
  protected static function createKernel(array $options = []): KernelInterface
  {
    return new AdminKernel('test', false, static::$withUrlModule, static::$languages, static::$domains);
  }

  protected function setUp(): void
  {
    $this->client = static::createClient();
    $this->client->disableReboot();
    $doctrine = $this->doctrine();
    $schemaTool = new SchemaTool($doctrine);
    $metadata = $doctrine->getMetadataFactory()->getAllMetadata();
    $schemaTool->dropSchema($metadata);
    $schemaTool->createSchema($metadata);

    $this->user('root', UserInterface::USER_TYPE_ROOT);
    $this->user('admin', UserInterface::USER_TYPE_ADMIN);
  }

  protected function doctrine(): EntityManagerInterface
  {
    /* @var EntityManagerInterface */
    return static::getContainer()->get('doctrine.orm.entity_manager');
  }

  protected function user(string $username, string $type): User
  {
    $user = new User();
    $user->setUsername($username)->setEmail("{$username}@austral.dev")->setIsActive(true)->setTypeUser($type)->setLanguage('en');
    $user->setPassword('secret');
    $this->doctrine()->persist($user);
    $this->doctrine()->flush();

    return $user;
  }

  protected function login(string $username): void
  {
    // The user of a previous request keeps the roles of its session: read again
    $this->doctrine()->clear();
    $user = $this->doctrine()->getRepository(User::class)->findOneBy(['username' => $username]);
    self::assertInstanceOf(User::class, $user);
    $this->client->loginUser($user, 'austral_admin');
  }

  /**
   * A page saved in the database, with its URL.
   */
  protected function page(string $name, ?Page $parent = null): Page
  {
    $page = new Page($name, $parent);
    $this->doctrine()->persist($page);
    $this->doctrine()->flush();

    return $page;
  }

  /**
   * The URL of an object, read again from the database (of a language, with several languages).
   */
  protected function urlOf(object $object, ?string $language = null): ?UrlParameter
  {
    $this->doctrine()->clear();
    $criteria = ['objectClass' => $object::class, 'objectId' => $object->getId()] + (null !== $language ? ['language' => $language] : []);
    $url = $this->doctrine()->getRepository(UrlParameter::class)->findOneBy($criteria);

    return $url instanceof UrlParameter ? $url : null;
  }

  /**
   * CSRF token of the admin, read from a page of the admin.
   */
  protected function csrfToken(string $url = '/austral-admin/'): string
  {
    $crawler = $this->client->request('GET', $url);
    $meta = $crawler->filter('meta[name="austral-admin-csrf-token"]');
    self::assertGreaterThan(0, $meta->count(), "No CSRF token on {$url}.");

    return (string) $meta->first()->attr('content');
  }

  /**
   * choice
   * A choice field of a form of the crawler (select, radio or checkbox).
   *
   * @param Form   $form
   * @param string $name
   *
   * @return ChoiceFormField
   */
  protected function choice(Form $form, string $name): ChoiceFormField
  {
    $field = $form[$name];
    self::assertInstanceOf(ChoiceFormField::class, $field);

    return $field;
  }

  /**
   * text
   * A free text of a mapping in a language (its translation), null without translation.
   *
   * @param JsonLdMappingInterface $mapping
   * @param string                 $language
   * @param string                 $path     the property
   *
   * @return string|null
   */
  protected function text(JsonLdMappingInterface $mapping, string $language, string $path): ?string
  {
    $translate = $mapping->getTranslateByLanguage($language);

    return $translate instanceof JsonLdMappingTranslateInterface ? $translate->getText($path) : null;
  }

  /**
   * FrameworkBundle::boot() registers the ErrorHandler of Symfony as exception handler (without symfony/runtime):
   * it is removed after the test, PHPUnit fails a test that leaves a handler (risky). The client is released: PHPUnit
   * keeps every test case until the end of the suite, with its client, kernel and last response.
   */
  protected function tearDown(): void
  {
    parent::tearDown();
    unset($this->client);
    UrlContextScope::$keys = null;
    self::restoreExceptionHandlers();
  }

  private static function restoreExceptionHandlers(): void
  {
    while (true)
    {
      $handler = set_exception_handler(static fn (\Throwable $exception) => null);
      restore_exception_handler();
      if (!\is_array($handler) || !$handler[0] instanceof ErrorHandler)
      {
        return;
      }
      restore_exception_handler();
    }
  }
}

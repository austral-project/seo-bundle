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

namespace Austral\SeoBundle\Tests\DependencyInjection;

use Austral\AdminBundle\DependencyInjection\AustralAdminExtension;
use Austral\SeoBundle\DependencyInjection\AustralSeoExtension;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Austral Protection Role Test.
 *
 * The roles of the protected URLs declared by the module "seo" of the admin: ROLE_SEO_PROTECTION, and the role of the
 * configuration (austral_seo.protection.role).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[CoversClass(AustralSeoExtension::class)]
final class ProtectionRoleTest extends TestCase
{
  /**
   * configurations
   *
   * @return iterable<string, array{list<array<string, mixed>>, list<string>}> Configurations of austral_seo, roles
   */
  public static function configurations(): iterable
  {
    yield 'by default' => [[], ['ROLE_SEO_PROTECTION', 'ROLE_SEO_PROTECTED_ACCESS']];
    yield 'without role' => [[['protection' => ['session_ttl' => 60]]], ['ROLE_SEO_PROTECTION', 'ROLE_SEO_PROTECTED_ACCESS']];
    yield 'configured' => [[['protection' => ['role' => 'ROLE_PRESS']]], ['ROLE_SEO_PROTECTION', 'ROLE_PRESS']];
    yield 'the last configuration' => [[['protection' => ['role' => 'ROLE_PRESS']], ['protection' => ['role' => 'ROLE_CLUB']]], ['ROLE_SEO_PROTECTION', 'ROLE_CLUB']];
    yield 'parameter' => [[['protection' => ['role' => '%app.press_role%']]], ['ROLE_SEO_PROTECTION', 'ROLE_FROM_PARAMETER']];
    yield 'the same role' => [[['protection' => ['role' => 'ROLE_SEO_PROTECTION']]], ['ROLE_SEO_PROTECTION']];
    yield 'attribute of Symfony' => [[['protection' => ['role' => 'IS_AUTHENTICATED_FULLY']]], ['ROLE_SEO_PROTECTION']];
    yield 'role of a type of user' => [[['protection' => ['role' => 'ROLE_ADMIN_ACCESS']]], ['ROLE_SEO_PROTECTION']];
  }

  /**
   * testTheRolesOfTheModuleSeo
   *
   * @param list<array<string, mixed>> $configs
   * @param list<string>               $expected
   *
   * @return void
   */
  #[DataProvider('configurations')]
  public function testTheRolesOfTheModuleSeo(array $configs, array $expected): void
  {
    $container = $this->container($configs);
    $container->registerExtension(new AustralAdminExtension());
    new AustralSeoExtension()->prepend($container);

    $roles = [];
    foreach ($container->getExtensionConfig('austral_admin') as $config)
    {
      $roles += $config['modules']['seo']['roles'] ?? [];
    }
    self::assertSame($expected, array_keys($roles));
  }

  /**
   * testNothingIsDeclaredWithoutTheAdmin
   *
   * @return void
   */
  public function testNothingIsDeclaredWithoutTheAdmin(): void
  {
    $container = $this->container([]);
    new AustralSeoExtension()->prepend($container);

    self::assertSame([], $container->getExtensionConfig('austral_admin'));
  }

  /**
   * container
   *
   * @param list<array<string, mixed>> $configs
   *
   * @return ContainerBuilder
   */
  private function container(array $configs): ContainerBuilder
  {
    $container = new ContainerBuilder();
    $container->setParameter('app.press_role', 'ROLE_FROM_PARAMETER');
    $container->registerExtension(new AustralSeoExtension());
    foreach ($configs as $config)
    {
      $container->loadFromExtension('austral_seo', $config);
    }

    return $container;
  }
}

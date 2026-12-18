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

namespace Austral\SeoBundle\DependencyInjection;

use Austral\AdminBundle\DependencyInjection\AdminModulesPrepender;
use Austral\SeoBundle\Controller\ProtectionController;
use Austral\SeoBundle\JsonLd\JsonLdProviderInterface;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;

/**
 * Austral Seo Extension.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @final
 */
class AustralSeoExtension extends Extension implements PrependExtensionInterface
{
  /**
   * Bridge: the modules of seo-bundle in admin-bundle, when it is enabled. The rate limiters of the form of the
   * protected URLs (by IP and by URL).
   *
   * @param ContainerBuilder $container
   *
   * @return void
   */
  public function prepend(ContainerBuilder $container): void
  {
    if (class_exists(AdminModulesPrepender::class))
    {
      AdminModulesPrepender::prepend($container, __DIR__.'/../Bridge/Admin/austral_admin.yaml');
    }
    // The application changes them in framework.rate_limiter.austral_seo_unlock and austral_seo_unlock_url
    if ($container->hasExtension('framework'))
    {
      $container->prependExtensionConfig('framework', ['rate_limiter' => [
        ProtectionController::RATE_LIMITER => [
          'policy' => 'sliding_window',
          'limit' => 5,
          'interval' => '1 minute',
        ],
        ProtectionController::RATE_LIMITER_URL => [
          'policy' => 'sliding_window',
          'limit' => 20,
          'interval' => '1 minute',
        ],
      ]]);
    }
  }

  /**
   * {@inheritDoc}
   *
   * @throws \Exception
   */
  public function load(array $configs, ContainerBuilder $container): void
  {
    $config = $this->processConfiguration(new Configuration(), $configs);
    if ([] === $config['languages'])
    {
      $config['languages'] = ['%kernel.default_locale%'];
    }
    $container->setParameter('austral_seo', $config);

    $loader = new YamlFileLoader($container, new FileLocator(\dirname(__DIR__, 2).'/config'));
    $loader->load('parameters.yaml');
    $loader->load('services.yaml');
    $loader->load('command.yaml');
    // Rule of the uploads of the social images, merged by entity-file-bundle (EntityFileCompiler)
    $loader->load('austral_entity_file.yaml');
    $this->loadBridges($container, $loader);

    // The JSON-LD providers of the application (JsonLdProviderInterface): nodes of the JSON-LD of the pages
    $container->registerForAutoconfiguration(JsonLdProviderInterface::class)
      ->addTag(JsonLdProviderInterface::TAG);
  }

  /**
   * loadBridges
   *
   * @param ContainerBuilder $container
   * @param YamlFileLoader   $loader
   *
   * @return void
   *
   * @throws \Exception
   */
  protected function loadBridges(ContainerBuilder $container, YamlFileLoader $loader): void
  {
    $bundles = $container->hasParameter('kernel.bundles') ? $container->getParameter('kernel.bundles') : [];
    $bundles = is_array($bundles) ? $bundles : [];

    if (in_array('Austral\\AdminBundle\\AustralAdminBundle', $bundles, true))
    {
      $loader->load('bridge/admin.yaml');
    }
    if (in_array('Austral\\ElasticSearchBundle\\AustralElasticSearchBundle', $bundles, true))
    {
      $loader->load('bridge/elastic_search.yaml');
    }
    if (in_array('Austral\\EntityFileBundle\\AustralEntityFileBundle', $bundles, true))
    {
      $loader->load('bridge/entity_file.yaml');
    }
  }

  /**
   * {@inheritDoc}
   */
  public function getNamespace(): string
  {
    return 'https://austral.dev/schema/dic/austral_seo';
  }
}

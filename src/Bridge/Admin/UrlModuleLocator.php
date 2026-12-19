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

namespace Austral\SeoBundle\Bridge\Admin;

use Austral\AdminBundle\Module\Module;
use Austral\AdminBundle\Module\ModuleFactory;
use Austral\AdminBundle\Module\ModuleRegistry;

/**
 * Austral Url Module Locator.
 *
 * The admin module of the URLs, whatever its path: the first module of the entity of the URLs whose Admin is
 * UrlParameterAdmin (lists of the objects with a URL, page "SEO optimization").
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class UrlModuleLocator
{
  /**
   * UrlModuleLocator constructor
   *
   * @param ModuleFactory  $moduleFactory
   * @param ModuleRegistry $moduleRegistry
   * @param class-string   $urlParameterClass Entity of the URLs of the application
   */
  public function __construct(
    private readonly ModuleFactory $moduleFactory,
    private readonly ModuleRegistry $moduleRegistry,
    private readonly string $urlParameterClass,
  ) {
  }

  /**
   * find
   * The admin module of the URLs, null when there is none (disabled).
   *
   * @return Module|null
   */
  public function find(): ?Module
  {
    foreach ($this->moduleRegistry->findByEntity($this->urlParameterClass) as $definition)
    {
      $adminId = $definition->getAdminId();
      if (null !== $adminId && is_a($adminId, UrlParameterAdmin::class, true))
      {
        return $this->moduleFactory->create($definition);
      }
    }

    return null;
  }
}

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
 * Austral Json Ld Module Locator.
 *
 * The admin module of the mappings of the JSON-LD, whatever its path: the first module of the entity of the mappings
 * whose Admin is JsonLdMappingAdmin (action "customize" of the defaults, link of the forms of the objects to their
 * structured data: JsonLdObjectLink), and its child page module whose Admin is JsonLdCustomizeAdmin (the action
 * "customize" of the defaults of its list).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class JsonLdModuleLocator
{
  /**
   * JsonLdModuleLocator constructor
   *
   * @param ModuleFactory  $moduleFactory
   * @param ModuleRegistry $moduleRegistry
   * @param class-string   $jsonLdMappingClass Entity of the mappings of the application
   */
  public function __construct(
    private readonly ModuleFactory $moduleFactory,
    private readonly ModuleRegistry $moduleRegistry,
    private readonly string $jsonLdMappingClass,
  ) {
  }

  /**
   * find
   * The admin module of the mappings, null when there is none (disabled).
   *
   * @return Module|null
   */
  public function find(): ?Module
  {
    foreach ($this->moduleRegistry->findByEntity($this->jsonLdMappingClass) as $definition)
    {
      $adminId = $definition->getAdminId();
      if (null !== $adminId && is_a($adminId, JsonLdMappingAdmin::class, true))
      {
        return $this->moduleFactory->create($definition);
      }
    }

    return null;
  }

  /**
   * findCustomize
   * The page module of the action "customize" of the defaults (child of the module of the mappings), null when there is
   * none (disabled).
   *
   * @param Module|null $module The module of the mappings (find() otherwise)
   *
   * @return Module|null
   */
  public function findCustomize(?Module $module = null): ?Module
  {
    $module ??= $this->find();
    if (null === $module)
    {
      return null;
    }
    foreach ($this->moduleRegistry->children($module->getDefinition()) as $definition)
    {
      $adminId = $definition->getAdminId();
      if (null !== $adminId && is_a($adminId, JsonLdCustomizeAdmin::class, true))
      {
        return $this->moduleFactory->create($definition);
      }
    }

    return null;
  }
}

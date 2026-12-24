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

namespace Austral\SeoBundle\Bridge\Admin\Listener;

use Austral\AdminBundle\Event\PageRenderEvent;
use Austral\SeoBundle\Bridge\Admin\JsonLdMappingAdmin;

/**
 * Austral Json Ld List Listener.
 *
 * Listener of austral.admin.page.render: the list of the module "Structured data" (an entity module whose Admin is
 * JsonLdMappingAdmin) shows, with the mappings saved, the structured data by default of the developers not customized
 * yet (JsonLdMappingAdmin::withDefaults()): a single list, no other module.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class JsonLdListListener
{
  /**
   * Kind of the page of a list (AdminView of ListPage).
   */
  public const string PAGE_LIST = 'list';

  /**
   * pageRender
   * Listener of austral.admin.page.render.
   *
   * @param PageRenderEvent $event
   *
   * @return void
   */
  public function pageRender(PageRenderEvent $event): void
  {
    $module = $event->getModule();
    $sections = $event->getVars()['sections'] ?? null;
    if (self::PAGE_LIST !== $event->getPage() || null === $module || !$module->hasAdmin() || !\is_array($sections))
    {
      return;
    }
    $admin = $module->getAdmin();
    if ($admin instanceof JsonLdMappingAdmin)
    {
      $event->addVars(['sections' => $admin->withDefaults($sections, $module, $event->getRequest())]);
    }
  }
}

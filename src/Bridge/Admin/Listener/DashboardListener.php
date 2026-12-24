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

use Austral\AdminBundle\Dashboard\Status;
use Austral\AdminBundle\Dashboard\Tile;
use Austral\AdminBundle\Event\DashboardEvent;
use Austral\AdminBundle\Module\ModuleAction;
use Austral\AdminBundle\Routing\AdminUrlGenerator;
use Austral\Contracts\Enum\PublicationStatus;
use Austral\SeoBundle\Bridge\Admin\UrlModuleLocator;
use Austral\SeoBundle\Context\UrlContextProviderInterface;
use Austral\SeoBundle\EntityManager\UrlParameterEntityManager;

/**
 * Austral Dashboard Listener.
 *
 * Values of the dashboard, as in 3.1: the tiles of the number of published URLs and of the number of the other ones
 * (drafts and unpublished), links to the module of the URLs for a user who can list it, tiles of information
 * otherwise; the statuses index and follow of the current context and sitemap.
 *
 * @template T of object
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class DashboardListener
{
  /**
   * DashboardListener constructor
   *
   * @param UrlParameterEntityManager<T> $urlParameterEntityManager
   * @param UrlModuleLocator             $urlModuleLocator
   * @param AdminUrlGenerator            $adminUrls
   * @param UrlContextProviderInterface  $urlContextProvider
   */
  public function __construct(
    private readonly UrlParameterEntityManager $urlParameterEntityManager,
    private readonly UrlModuleLocator $urlModuleLocator,
    private readonly AdminUrlGenerator $adminUrls,
    private readonly UrlContextProviderInterface $urlContextProvider,
  ) {
  }

  /**
   * dashboard
   * Listener of austral.admin.dashboard.
   *
   * @param DashboardEvent $event
   *
   * @return void
   */
  public function dashboard(DashboardEvent $event): void
  {
    $counts = $this->urlParameterEntityManager->getRepository()?->countByStatus() ?? [];
    $published = $counts[PublicationStatus::Published->value] ?? 0;
    $draft = array_sum($counts) - $published;
    $module = $this->urlModuleLocator->find();
    $url = null !== $module && $module->isGranted(ModuleAction::LIST) ? $this->adminUrls->definition($module->getDefinition()) : null;
    $event->addTile(new Tile('urls-published', 'dashboard.tiles.urls.published.entitled', $published, $url, 'link', 4, ['count' => $published], 20))
      ->addTile(new Tile('urls-draft', 'dashboard.tiles.urls.draft.entitled', $draft, $url, 'link', 5, ['count' => $draft], 21));

    $settings = $this->urlContextProvider->getSettings($this->urlContextProvider->getCurrentContext());
    $event->addStatus(new Status('index', 'fields.isIndex.entitled', $settings->isIndex, 'fields.isIndex.information', 10))
      ->addStatus(new Status('follow', 'fields.isFollow.entitled', $settings->isFollow, 'fields.isFollow.information', 20))
      ->addStatus(new Status('sitemap', 'fields.inSitemap.entitled', true, 'fields.inSitemap.information', 30));
  }
}

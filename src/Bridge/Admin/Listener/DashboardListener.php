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

use Austral\AdminBundle\Event\DashboardEvent;
use Austral\Contracts\Enum\PublicationStatus;
use Austral\SeoBundle\EntityManager\UrlParameterEntityManager;

/**
 * Austral Dashboard Listener.
 *
 * Block "urls" of the dashboard, as the tiles of 3.1: the number of published URLs and the number of the other ones
 * (drafts and unpublished).
 *
 * @template T of object
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class DashboardListener
{
  public const string BLOCK = 'urls';
  public const string TEMPLATE = '@AustralSeo/admin/dashboard/dashboard.html.twig';

  /**
   * DashboardListener constructor
   *
   * @param UrlParameterEntityManager<T> $urlParameterEntityManager
   */
  public function __construct(private readonly UrlParameterEntityManager $urlParameterEntityManager)
  {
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
    $event->addBlock(self::BLOCK, self::TEMPLATE, [
      'published' => $published,
      'draft' => array_sum($counts) - $published,
    ], 20);
  }
}

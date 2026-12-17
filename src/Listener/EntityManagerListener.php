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

namespace Austral\SeoBundle\Listener;

use Austral\EntityBundle\Event\EntityManagerEvent;
use Austral\SeoBundle\Generator\UrlParameterGenerator;

/**
 * Austral EntityManager Listener.
 *
 * The copy of an object (austral.entity_manager.duplicate) gets the URLs of its source when it is saved:
 * "<pathLast>-copy", unpublished (UrlParameterGenerator).
 *
 * @template T of object
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class EntityManagerListener
{
  /**
   * EntityManagerListener constructor
   *
   * @param UrlParameterGenerator<T> $urlParameterGenerator
   */
  public function __construct(private readonly UrlParameterGenerator $urlParameterGenerator)
  {
  }

  /**
   * duplicate
   * Listener of austral.entity_manager.duplicate.
   *
   * @param EntityManagerEvent<T> $event
   *
   * @return void
   */
  public function duplicate(EntityManagerEvent $event): void
  {
    $source = $event->getSourceObject();
    if (null !== $source)
    {
      $this->urlParameterGenerator->markDuplicate($event->getObject(), $source);
    }
  }
}

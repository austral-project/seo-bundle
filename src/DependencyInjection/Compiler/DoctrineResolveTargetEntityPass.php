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

namespace Austral\SeoBundle\DependencyInjection\Compiler;

use Doctrine\ORM\Events;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Austral Seo Doctrine Resolve Target Entity Pass.
 *
 * The interfaces of the entities of the bundle resolved to the entities of the application
 * (parameter austral.resolve_target_entities.seo).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @final
 */
class DoctrineResolveTargetEntityPass implements CompilerPassInterface
{
  /**
   * {@inheritDoc}
   */
  public function process(ContainerBuilder $container): void
  {
    if (!$container->hasParameter('austral.resolve_target_entities.seo') || !$container->hasDefinition('doctrine.orm.listeners.resolve_target_entity'))
    {
      return;
    }
    $resolveTargetEntities = $container->getParameter('austral.resolve_target_entities.seo');
    if (is_iterable($resolveTargetEntities))
    {
      $definition = $container->findDefinition('doctrine.orm.listeners.resolve_target_entity');
      foreach ($resolveTargetEntities as $from => $to)
      {
        $definition->addMethodCall('addResolveTargetEntity', [$from, $to, []]);
      }
      // DoctrineBundle only registers this listener when "doctrine.orm.resolve_target_entities" is configured.
      $events = array_column($definition->getTag('doctrine.event_listener'), 'event');
      foreach ([Events::loadClassMetadata, Events::onClassMetadataNotFound] as $event)
      {
        if (!in_array($event, $events, true))
        {
          $definition->addTag('doctrine.event_listener', ['event' => $event]);
        }
      }
    }
  }
}

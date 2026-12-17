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

use Austral\EntityBundle\EntityAttributes\EntityAttributes;
use Austral\EntityBundle\Event\EntityMappingEvent;
use Austral\EntityBundle\Mapping\EntityMapping;
use Austral\SeoBundle\Attribute\UrlParameterObject;
use Austral\SeoBundle\Mapping\UrlParameterMapping;

/**
 * Austral EntityMapping Listener.
 *
 * Adds the UrlParameterMapping of the entities with the attribute #[UrlParameterObject].
 *
 * @template T of object
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class EntityMappingListener
{
  /**
   * mapping
   * Listener of austral.event.entity.initialise.mapping.
   *
   * @param EntityMappingEvent<T> $entityMappingEvent
   *
   * @return void
   */
  public function mapping(EntityMappingEvent $entityMappingEvent): void
  {
    /** @var EntityAttributes<T> $entityAttribute */
    foreach ($entityMappingEvent->getEntitiesAttributes()->all() as $entityAttribute)
    {
      $classAttributes = $entityAttribute->getClassAttributes();
      if (!array_key_exists(UrlParameterObject::class, $classAttributes))
      {
        continue;
      }
      /** @var UrlParameterObject $attribute */
      $attribute = $classAttributes[UrlParameterObject::class];
      if (!$entityMapping = $entityMappingEvent->getMapping()->getEntityMapping($entityAttribute->getClassname()))
      {
        $entityMapping = new EntityMapping($entityAttribute->getClassname(), $entityAttribute->getSlugger());
      }
      /** @var UrlParameterMapping<T> $urlParameterMapping */
      $urlParameterMapping = new UrlParameterMapping();
      $urlParameterMapping->setMethodGenerateLastPath($attribute->methodGenerateLastPath)
        ->setMethodUrlName($attribute->methodUrlName)
        ->setKeyForObjectLink($attribute->keyForObjectLink ?? new \ReflectionClass($entityMapping->entityClass)->getShortName())
        ->setRoute($attribute->route);
      $entityMapping->addEntityClassMapping($urlParameterMapping);
      $entityMappingEvent->getMapping()->addEntityMapping($entityAttribute->getClassname(), $entityMapping);
    }
  }
}

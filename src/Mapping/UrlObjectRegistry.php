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

namespace Austral\SeoBundle\Mapping;

use Austral\EntityBundle\Mapping\Mapping;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\Mapping\MappingException;

/**
 * Austral Url Object Registry.
 *
 * The entities with a URL (#[UrlParameterObject]): their mapping, their real class (never a Doctrine proxy) and the
 * keys of the internal links (class or keyForObjectLink).
 *
 * @template T of object
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class UrlObjectRegistry
{
  /**
   * @var array<string, class-string>|null classes by key of link (class and keyForObjectLink), built at the first call
   */
  private ?array $classesByKey = null;

  /**
   * UrlObjectRegistry constructor
   *
   * @param Mapping<T>             $mapping
   * @param EntityManagerInterface $entityManager
   */
  public function __construct(
    private readonly Mapping $mapping,
    private readonly EntityManagerInterface $entityManager,
  ) {
  }

  /**
   * getObjectClass
   * The class of an entity as saved in the URLs: the class of its Doctrine metadata (a proxy gives its entity).
   *
   * @param object $object
   *
   * @return class-string
   */
  public function getObjectClass(object $object): string
  {
    try
    {
      return $this->entityManager->getClassMetadata($object::class)->getName();
    }
    catch (MappingException)
    {
      // Not an entity
      return $object::class;
    }
  }

  /**
   * getMapping
   * The URL mapping of a class or of an entity, null when it has no URL.
   *
   * @param string|object $classOrObject
   *
   * @return UrlParameterMapping<T>|null
   */
  public function getMapping(string|object $classOrObject): ?UrlParameterMapping
  {
    $class = \is_object($classOrObject) ? $this->getObjectClass($classOrObject) : $classOrObject;
    $mapping = $this->mapping->getEntityClassMapping($class, UrlParameterMapping::class);

    return $mapping instanceof UrlParameterMapping ? $mapping : null;
  }

  /**
   * isMapped
   * Whether a class or an entity has a URL.
   *
   * @param string|object $classOrObject
   *
   * @return bool
   */
  public function isMapped(string|object $classOrObject): bool
  {
    return null !== $this->getMapping($classOrObject);
  }

  /**
   * getClasses
   * The classes with a URL.
   *
   * @return list<class-string>
   */
  public function getClasses(): array
  {
    return array_values(array_unique($this->classesByKey()));
  }

  /**
   * resolveClass
   * The class of a key of internal link: the class itself or its keyForObjectLink (the short name of the class by default).
   *
   * @param string $classOrKey
   *
   * @return class-string|null
   */
  public function resolveClass(string $classOrKey): ?string
  {
    return $this->classesByKey()[ltrim($classOrKey, '\\')] ?? null;
  }

  /**
   * classesByKey
   *
   * @return array<string, class-string>
   */
  private function classesByKey(): array
  {
    if (null === $this->classesByKey)
    {
      $this->classesByKey = [];
      foreach ($this->mapping->getEntitiesMapping() as $entityMapping)
      {
        $urlParameterMapping = $entityMapping->getEntityClassMapping(UrlParameterMapping::class);
        if ($urlParameterMapping instanceof UrlParameterMapping)
        {
          /** @var class-string $class */
          $class = $entityMapping->entityClass;
          $this->classesByKey[$class] = $class;
          if (null !== $urlParameterMapping->getKeyForObjectLink())
          {
            $this->classesByKey[$urlParameterMapping->getKeyForObjectLink()] ??= $class;
          }
        }
      }
    }

    return $this->classesByKey;
  }
}

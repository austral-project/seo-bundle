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

namespace Austral\SeoBundle\EntityManager;

use Austral\EntityBundle\EntityManager\EntityManager;
use Austral\SeoBundle\Entity\Interfaces\JsonLdMappingInterface;
use Austral\SeoBundle\Entity\Interfaces\JsonLdMappingObjectInterface;
use Austral\SeoBundle\Repository\JsonLdMappingRepository;
use Doctrine\ORM\EntityManagerInterface as DoctrineEntityManagerInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Austral Json Ld Mapping Entity Manager.
 *
 * A mapping created by this manager has a translation in the current language: the language of the manager, else
 * the language of the current request, else the default language of the application. The pages chosen of a mapping
 * (setObjectIds()) are entities of the class of the pages chosen of the application.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends EntityManager<object>
 */
class JsonLdMappingEntityManager extends EntityManager
{
  /**
   * JsonLdMappingEntityManager constructor
   *
   * @param DoctrineEntityManagerInterface $doctrineEntityManager
   * @param EventDispatcherInterface       $eventDispatcher
   * @param class-string|null              $class
   * @param RequestStack|null              $requestStack
   * @param string|null                    $defaultLanguage       kernel.default_locale
   * @param class-string|null              $mappingObjectClass    Entity of the pages chosen of the application
   */
  public function __construct(
    DoctrineEntityManagerInterface $doctrineEntityManager,
    EventDispatcherInterface $eventDispatcher,
    ?string $class = null,
    private readonly ?RequestStack $requestStack = null,
    private readonly ?string $defaultLanguage = null,
    private readonly ?string $mappingObjectClass = null,
  ) {
    parent::__construct($doctrineEntityManager, $eventDispatcher, $class);
  }

  /**
   * {@inheritDoc}
   */
  public function getRepository(?string $entity = null): ?JsonLdMappingRepository
  {
    return $this->repository instanceof JsonLdMappingRepository ? $this->repository : null;
  }

  /**
   * create
   * A new mapping, with a translation in the current language: the language of the manager, else the language of
   * the current request, else the default language.
   *
   * @param array<string, mixed> $values
   *
   * @return JsonLdMappingInterface
   *
   * @throws \LogicException when the class of the manager is not a mapping
   */
  public function create(array $values = []): JsonLdMappingInterface
  {
    return $this->createByLanguage($this->currentLanguage ?? $this->requestStack?->getCurrentRequest()?->getLocale() ?? $this->defaultLanguage, $values);
  }

  /**
   * createByLanguage
   * A new mapping, with a translation in a language.
   *
   * @param string|null          $language
   * @param array<string, mixed> $values
   *
   * @return JsonLdMappingInterface
   *
   * @throws \LogicException when the class of the manager is not a mapping
   */
  public function createByLanguage(?string $language, array $values = []): JsonLdMappingInterface
  {
    $mapping = parent::create($values);
    if (!$mapping instanceof JsonLdMappingInterface)
    {
      throw new \LogicException(\sprintf('The class "%s" does not implement "%s".', $mapping::class, JsonLdMappingInterface::class));
    }
    $mapping->setCurrentLanguage($language);
    $mapping->createNewTranslateByLanguage();

    return $mapping;
  }

  /**
   * setObjectIds
   * The pages chosen of a mapping (identifiers of objects of its class): the pages no longer chosen are removed, the
   * new ones are created (entity of the pages chosen of the application), the others are kept.
   *
   * @param JsonLdMappingInterface $mapping
   * @param list<string>           $objectIds
   *
   * @return void
   *
   * @throws \LogicException when the class of the pages chosen is unknown or is not a page chosen
   */
  public function setObjectIds(JsonLdMappingInterface $mapping, array $objectIds): void
  {
    $objectIds = array_values(array_unique(array_filter($objectIds, static fn (string $objectId): bool => '' !== $objectId)));
    foreach ($mapping->getObjects()->toArray() as $object)
    {
      if (!\in_array($object->getObjectId(), $objectIds, true))
      {
        $mapping->removeObject($object);
      }
    }
    $existing = $mapping->getObjectIds();
    foreach ($objectIds as $objectId)
    {
      if (\in_array($objectId, $existing, true))
      {
        continue;
      }
      $class = $this->mappingObjectClass;
      $object = null !== $class && class_exists($class) ? new $class() : null;
      if (!$object instanceof JsonLdMappingObjectInterface)
      {
        throw new \LogicException(\sprintf('The class of the pages chosen "%s" does not implement "%s".', (string) $class, JsonLdMappingObjectInterface::class));
      }
      $mapping->addObject($object->setObjectId($objectId));
    }
  }

  /**
   * selectByObjectClass
   *
   * @param string $objectClass
   *
   * @return list<JsonLdMappingInterface>
   */
  public function selectByObjectClass(string $objectClass): array
  {
    return $this->getRepository()?->selectByObjectClass($objectClass) ?? [];
  }

  /**
   * selectAllByObjectClass
   *
   * @param string $objectClass
   *
   * @return list<JsonLdMappingInterface>
   */
  public function selectAllByObjectClass(string $objectClass): array
  {
    return $this->getRepository()?->selectAllByObjectClass($objectClass) ?? [];
  }

  /**
   * selectForPage
   *
   * @param string|null $objectClass
   * @param string|null $objectId
   *
   * @return array{mappings: list<JsonLdMappingInterface>, chosen: array<string, true>}
   */
  public function selectForPage(?string $objectClass, ?string $objectId): array
  {
    return $this->getRepository()?->selectForPage($objectClass, $objectId) ?? ['mappings' => [], 'chosen' => []];
  }

  /**
   * countSameTarget
   * The number of the other mappings with the same target, the same domain and the same type.
   *
   * @param JsonLdMappingInterface $mapping
   *
   * @return int
   */
  public function countSameTarget(JsonLdMappingInterface $mapping): int
  {
    return $this->getRepository()?->countSameTarget($mapping) ?? 0;
  }

  /**
   * sameObjectIds
   * The pages chosen of a mapping that another mapping of the same class, domain and type chooses too.
   *
   * @param JsonLdMappingInterface $mapping
   *
   * @return list<string>
   */
  public function sameObjectIds(JsonLdMappingInterface $mapping): array
  {
    return $this->getRepository()?->sameObjectIds($mapping) ?? [];
  }

  /**
   * countByTargetKey
   *
   * @return array<string, int>
   */
  public function countByTargetKey(): array
  {
    return $this->getRepository()?->countByTargetKey() ?? [];
  }

  /**
   * targetKeys
   *
   * @param JsonLdMappingInterface $mapping
   *
   * @return list<string>
   */
  public function targetKeys(JsonLdMappingInterface $mapping): array
  {
    return $this->getRepository()?->targetKeys($mapping) ?? [];
  }
}

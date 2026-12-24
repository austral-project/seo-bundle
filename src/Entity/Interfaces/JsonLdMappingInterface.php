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

namespace Austral\SeoBundle\Entity\Interfaces;

use Austral\Contracts\Translate\TranslateMasterInterface;
use Austral\SeoBundle\Enum\JsonLdMappingTarget;
use Doctrine\Common\Collections\Collection;

/**
 * Austral Json Ld Mapping Interface.
 *
 * A mapping of the module "Structured data": a type of JSON-LD of the catalog (typeKey, its sub-type) for a target,
 * for every domain or for one domain (domainId), with the source of each property (variable, text, automatic, empty;
 * PropertyValue::toArray()) and the source of its list. Its target (getTarget(), JsonLdMappingTarget), saved, set when
 * the mapping is created and then fixed (with its type of page and, for a URL, its page):
 * - Site: every page of the site (no class, no URL);
 * - ObjectClass: a type of page (objectClass), every page of the class, or only the pages chosen (its objects,
 *   JsonLdMappingObjectInterface: all their languages and URLs; one Organization for the homepage in every language);
 * - Url: one URL (urlParameter, one language) of its page (its class and its only object); a mapping of a URL without
 *   URL yet (created, its URL not chosen) applies to no page.
 * Its free texts are in its translations (JsonLdMappingTranslateInterface), one by language; the other fixed values
 * (URL, date, number, a type chosen in a closed list) and the sub-type are in its values, the same in every language.
 * A disabled mapping removes its type from its target.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends TranslateMasterInterface<object>
 */
interface JsonLdMappingInterface extends TranslateMasterInterface
{
  /**
   * Key of the sub-type in the values.
   */
  public const string SUB_TYPE_KEY = '@type';

  /**
   * getObjectClass
   *
   * @return string|null class of the type of page (of the object of the URL), null for a mapping of the site
   */
  public function getObjectClass(): ?string;

  /**
   * setObjectClass
   *
   * @param string|null $objectClass
   *
   * @return $this
   */
  public function setObjectClass(?string $objectClass): static;

  /**
   * getObjects
   * The pages chosen (objects of the class): none for every page of the class or for a mapping of the site, one for a
   * mapping of a URL (the object of its URL).
   *
   * @return Collection<int, JsonLdMappingObjectInterface>
   */
  public function getObjects(): Collection;

  /**
   * addObject
   *
   * @param JsonLdMappingObjectInterface $object
   *
   * @return $this
   */
  public function addObject(JsonLdMappingObjectInterface $object): static;

  /**
   * removeObject
   *
   * @param JsonLdMappingObjectInterface $object
   *
   * @return $this
   */
  public function removeObject(JsonLdMappingObjectInterface $object): static;

  /**
   * getObjectIds
   * The identifiers of the pages chosen (getObjects()), each one once.
   *
   * @return list<string>
   */
  public function getObjectIds(): array;

  /**
   * getUrlParameter
   *
   * @return UrlParameterInterface<object>|null the URL of the mapping, null for a mapping of the site or of a class
   */
  public function getUrlParameter(): ?UrlParameterInterface;

  /**
   * setUrlParameter
   * The URL of the mapping; a URL also sets the class of the mapping to the one of its object (its page, the object
   * of the URL, is set by JsonLdMappingEntityManager::setObjectIds()).
   *
   * @param UrlParameterInterface<object>|null $urlParameter
   *
   * @return $this
   */
  public function setUrlParameter(?UrlParameterInterface $urlParameter): static;

  /**
   * getTarget
   * The target of the mapping (a type of page by default).
   *
   * @return JsonLdMappingTarget
   */
  public function getTarget(): JsonLdMappingTarget;

  /**
   * setTarget
   *
   * @param JsonLdMappingTarget $target
   *
   * @return $this
   */
  public function setTarget(JsonLdMappingTarget $target): static;

  /**
   * getDomainId
   *
   * @return string|null the domain of the mapping, null for every domain
   */
  public function getDomainId(): ?string;

  /**
   * setDomainId
   *
   * @param string|null $domainId
   *
   * @return $this
   */
  public function setDomainId(?string $domainId): static;

  /**
   * getTypeKey
   *
   * @return string|null key of the type of the catalog (JsonLdTypeInterface::getKey())
   */
  public function getTypeKey(): ?string;

  /**
   * setTypeKey
   *
   * @param string|null $typeKey
   *
   * @return $this
   */
  public function setTypeKey(?string $typeKey): static;

  /**
   * getSubType
   *
   * @return string|null the schema.org sub-type chosen ("NewsArticle"), null for the type itself
   */
  public function getSubType(): ?string;

  /**
   * setSubType
   *
   * @param string|null $subType
   *
   * @return $this
   */
  public function setSubType(?string $subType): static;

  /**
   * getPropertyValues
   * The values of the properties (PropertyValue::toArray()), by property.
   *
   * @return array<string, array<array-key, mixed>>
   */
  public function getPropertyValues(): array;

  /**
   * setPropertyValues
   *
   * @param array<string, array<array-key, mixed>> $propertyValues
   *
   * @return $this
   */
  public function setPropertyValues(array $propertyValues): static;

  /**
   * getPropertyValue
   *
   * @param string $name
   *
   * @return array<array-key, mixed>|null
   */
  public function getPropertyValue(string $name): ?array;

  /**
   * setPropertyValue
   * The value of a property, null to remove it (the property keeps the default of the type).
   *
   * @param string                       $name
   * @param array<array-key, mixed>|null $value
   *
   * @return $this
   */
  public function setPropertyValue(string $name, ?array $value): static;

  /**
   * getListSource
   *
   * @return array<array-key, mixed>|null the source of list (ListSource::toArray()), null without one
   */
  public function getListSource(): ?array;

  /**
   * setListSource
   *
   * @param array<array-key, mixed>|null $listSource
   *
   * @return $this
   */
  public function setListSource(?array $listSource): static;

  /**
   * getIsEnabled
   *
   * @return bool
   */
  public function getIsEnabled(): bool;

  /**
   * setIsEnabled
   *
   * @param bool $isEnabled
   *
   * @return $this
   */
  public function setIsEnabled(bool $isEnabled): static;

  /**
   * getPosition
   *
   * @return int
   */
  public function getPosition(): int;

  /**
   * setPosition
   *
   * @param int $position
   *
   * @return $this
   */
  public function setPosition(int $position): static;

  /**
   * getText
   * A fixed text of the current translation ("description", "mainEntity.name"), null without one.
   *
   * @param string $path
   *
   * @return string|null
   */
  public function getText(string $path): ?string;

  /**
   * setText
   * A fixed text of the current translation, created when needed; null or "" removes it.
   *
   * @param string      $path
   * @param string|null $text
   *
   * @return $this
   */
  public function setText(string $path, ?string $text): static;
}

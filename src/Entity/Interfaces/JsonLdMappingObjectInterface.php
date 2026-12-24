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

use Austral\Contracts\Entity\EntityInterface;

/**
 * Austral Json Ld Mapping Object Interface.
 *
 * A page chosen for a mapping of the module "Structured data": the identifier of an object of the class of the
 * mapping (all its languages and URLs). A mapping of a type of page without page chosen targets every page of the
 * class; a mapping of a URL has one, the object of its URL.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends EntityInterface<object>
 */
interface JsonLdMappingObjectInterface extends EntityInterface
{
  /**
   * getMapping
   *
   * @return JsonLdMappingInterface|null
   */
  public function getMapping(): ?JsonLdMappingInterface;

  /**
   * setMapping
   *
   * @param JsonLdMappingInterface|null $mapping
   *
   * @return $this
   */
  public function setMapping(?JsonLdMappingInterface $mapping): static;

  /**
   * getObjectId
   *
   * @return string identifier of the object, of the class of the mapping
   */
  public function getObjectId(): string;

  /**
   * setObjectId
   *
   * @param string $objectId
   *
   * @return $this
   */
  public function setObjectId(string $objectId): static;
}

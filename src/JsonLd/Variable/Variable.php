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

namespace Austral\SeoBundle\JsonLd\Variable;

/**
 * Austral Variable.
 *
 * A variable of the closed list of the JSON-LD (VariableCatalog), written "%<name>%" in a template:
 * - name: "<group>.<path>" ("object.author.name");
 * - type: the type of its value (VariableType), the properties only propose the variables of a type they accept;
 * - label: translation key (domain austral), parentLabel: the one of the relation for a field of a relation;
 * - path: the property path read on the object (object, item), null for the page and the site;
 * - file: the last segment of the path is a field of entity-file, read as its absolute URL;
 * - itemClass: the class of the objects of a collection (type Collection), whose fields are the variables "%item.…%".
 * Only the variables of the list are read: a template cannot read another field of an object.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class Variable
{
  /**
   * Variable constructor
   *
   * @param string            $name
   * @param VariableType      $type
   * @param VariableGroup     $group
   * @param string            $label       Translation key (domain austral)
   * @param string|null       $parentLabel Translation key of the relation of the field
   * @param string|null       $path        Property path on the object or the item
   * @param bool              $file        The last segment of the path is a field of entity-file
   * @param class-string|null $itemClass   Class of the objects of a collection
   */
  public function __construct(
    public string $name,
    public VariableType $type,
    public VariableGroup $group,
    public string $label,
    public ?string $parentLabel = null,
    public ?string $path = null,
    public bool $file = false,
    public ?string $itemClass = null,
  ) {
  }

  /**
   * getTemplate
   * The variable as written in a template: "%name%".
   *
   * @return string
   */
  public function getTemplate(): string
  {
    return "%{$this->name}%";
  }
}

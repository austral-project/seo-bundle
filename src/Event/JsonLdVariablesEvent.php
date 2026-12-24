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

namespace Austral\SeoBundle\Event;

use Austral\SeoBundle\JsonLd\Variable\Variable;
use Austral\SeoBundle\JsonLd\Variable\VariableGroup;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Austral Json Ld Variables Event.
 *
 * "Which variables does this class give to the JSON-LD?": dispatched (NAME) by ObjectVariableDiscoverer once by class
 * and group (object of the page, item of a list), with the variables found in the Doctrine metadata. A listener adds a
 * variable (a getter of the entity: new Variable('object.authorName', VariableType::Text, VariableGroup::Object,
 * 'fields.authorName.entitled', path: 'authorName')), adds back a field left out by default (a personal data such as
 * the email or the telephone of a shop, a field of a user: new Variable('object.email', VariableType::Text,
 * VariableGroup::Object, 'fields.email.entitled', path: 'email')) or removes one (a field that must never be
 * published). The list is the closed list of the variables of the class: a template cannot read any other field.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class JsonLdVariablesEvent extends Event
{
  /**
   * Name of the event.
   */
  public const string NAME = 'austral.seo.json_ld_variables';

  /**
   * JsonLdVariablesEvent constructor
   *
   * @param class-string            $class     Class whose variables are discovered
   * @param VariableGroup           $group     Object (object of the page) or Item (object of a list)
   * @param array<string, Variable> $variables The variables found, by name
   */
  public function __construct(
    private readonly string $class,
    private readonly VariableGroup $group,
    private array $variables,
  ) {
  }

  /**
   * getClass
   *
   * @return class-string
   */
  public function getClass(): string
  {
    return $this->class;
  }

  /**
   * getGroup
   *
   * @return VariableGroup
   */
  public function getGroup(): VariableGroup
  {
    return $this->group;
  }

  /**
   * getVariables
   *
   * @return array<string, Variable> by name
   */
  public function getVariables(): array
  {
    return $this->variables;
  }

  /**
   * add
   * Adds or replaces a variable; its name must start with the group ("object." or "item.").
   *
   * @param Variable $variable
   *
   * @return $this
   *
   * @throws \InvalidArgumentException when the name of the variable is not in the group of the event
   */
  public function add(Variable $variable): self
  {
    if (!str_starts_with($variable->name, $this->group->value.'.') || $variable->group !== $this->group)
    {
      throw new \InvalidArgumentException(\sprintf('The variable "%s" is not in the group "%s".', $variable->name, $this->group->value));
    }
    $this->variables[$variable->name] = $variable;

    return $this;
  }

  /**
   * remove
   * Removes a variable (its full name, "object.secret").
   *
   * @param string $name
   *
   * @return $this
   */
  public function remove(string $name): self
  {
    unset($this->variables[$name]);

    return $this;
  }
}

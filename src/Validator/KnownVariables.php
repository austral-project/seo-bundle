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

namespace Austral\SeoBundle\Validator;

use Symfony\Component\Validator\Constraint;

/**
 * Austral Known Variables.
 *
 * A template of the JSON-LD only holds variables "%…%" of the closed list of its type of page (VariableCatalog): an
 * unknown variable is refused ("Unknown variable: %object.titre%"). The classes are given as they are or as closures
 * (read when the value is validated: the class chosen in the same form). The message is a translation key of the
 * domain "validators", with the parameter {{ variable }}.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
final class KnownVariables extends Constraint
{
  /**
   * @var string Message of an unknown variable, with the parameter {{ variable }}
   */
  public string $message = 'austral_seo.json_ld.unknown_variable';

  /**
   * KnownVariables constructor
   *
   * @param string|\Closure(): ?string|null $objectClass Class of the type of page (the variables "%object.…%")
   * @param string|\Closure(): ?string|null $itemClass   Class of the items of a list (the variables "%item.…%")
   * @param string|null                     $message
   * @param list<string>|null               $groups
   * @param mixed                           $payload
   */
  public function __construct(
    public string|\Closure|null $objectClass = null,
    public string|\Closure|null $itemClass = null,
    ?string $message = null,
    ?array $groups = null,
    mixed $payload = null,
  ) {
    parent::__construct(null, $groups, $payload);
    $this->message = $message ?? $this->message;
  }
}

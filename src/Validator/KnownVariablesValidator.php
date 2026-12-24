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

use Austral\SeoBundle\JsonLd\Variable\TemplateParser;
use Austral\SeoBundle\JsonLd\Variable\VariableCatalog;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

/**
 * Austral Known Variables Validator.
 *
 * A violation by variable of the template that is not in the list of its type of page (VariableCatalog).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class KnownVariablesValidator extends ConstraintValidator
{
  /**
   * KnownVariablesValidator constructor
   *
   * @param VariableCatalog $variableCatalog
   * @param TemplateParser  $templateParser
   */
  public function __construct(
    private readonly VariableCatalog $variableCatalog,
    private readonly TemplateParser $templateParser,
  ) {
  }

  /**
   * {@inheritDoc}
   *
   * @throws UnexpectedTypeException  when the constraint is not KnownVariables
   * @throws UnexpectedValueException when the value is not a string
   */
  public function validate(mixed $value, Constraint $constraint): void
  {
    if (!$constraint instanceof KnownVariables)
    {
      throw new UnexpectedTypeException($constraint, KnownVariables::class);
    }
    if (null === $value || '' === $value)
    {
      return;
    }
    if (!\is_string($value))
    {
      throw new UnexpectedValueException($value, 'string');
    }
    $known = array_keys($this->variableCatalog->getVariables($this->classOf($constraint->objectClass), $this->classOf($constraint->itemClass)));
    foreach ($this->templateParser->unknownVariables($value, $known) as $name)
    {
      $this->context->buildViolation($constraint->message)
        ->setParameter('{{ variable }}', "%{$name}%")
        ->setInvalidValue($value)
        ->addViolation();
    }
  }

  /**
   * classOf
   * A class given as it is or by a closure, null when it is not a class.
   *
   * @param string|\Closure|null $class
   *
   * @return class-string|null
   */
  private function classOf(string|\Closure|null $class): ?string
  {
    $class = $class instanceof \Closure ? $class() : $class;

    return \is_string($class) && class_exists($class) ? $class : null;
  }
}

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

use Austral\SeoBundle\Configuration\SeoConfiguration;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

/**
 * Austral Allowed Domain Validator.
 *
 * A destination is an internal path, or an absolute http / https URL whose host is allowed (UrlDestinationRules):
 * another scheme, "//" at the start, "\", a control character or "@" in the authority are refused.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class AllowedDomainValidator extends ConstraintValidator
{
  /**
   * AllowedDomainValidator constructor
   *
   * @param SeoConfiguration $seoConfiguration
   */
  public function __construct(private readonly SeoConfiguration $seoConfiguration)
  {
  }

  /**
   * {@inheritDoc}
   *
   * @throws UnexpectedTypeException  when the constraint is not AllowedDomain
   * @throws UnexpectedValueException when the value is not a string
   */
  public function validate(mixed $value, Constraint $constraint): void
  {
    if (!$constraint instanceof AllowedDomain)
    {
      throw new UnexpectedTypeException($constraint, AllowedDomain::class);
    }
    if (null === $value || '' === $value)
    {
      return;
    }
    if (!\is_string($value))
    {
      throw new UnexpectedValueException($value, 'string');
    }
    if (!UrlDestinationRules::hasScheme($value))
    {
      if (!UrlDestinationRules::isInternalPath($value))
      {
        $this->context->buildViolation($constraint->invalidMessage)->addViolation();
      }

      return;
    }
    $host = UrlDestinationRules::externalHost($value);
    if (null === $host)
    {
      $this->context->buildViolation($constraint->invalidMessage)->addViolation();

      return;
    }
    $allowedDomains = $this->seoConfiguration->get('redirection.allowed_domains', []);
    $allowedDomains = array_map(static fn (mixed $domain): string => strtolower(\is_scalar($domain) ? (string) $domain : ''), \is_array($allowedDomains) ? $allowedDomains : []);
    if (!\in_array($host, $allowedDomains, true))
    {
      $this->context->buildViolation($constraint->message)
        ->setParameter('{{ domain }}', $host)
        ->addViolation();
    }
  }
}

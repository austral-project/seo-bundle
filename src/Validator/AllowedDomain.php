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
 * Austral Allowed Domain.
 *
 * A destination of redirection: an internal path, or an absolute http / https URL with a host of
 * austral_seo.redirection.allowed_domains (no open redirection, rules of UrlDestinationRules). The messages are
 * translation keys of the domain "validators".
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
final class AllowedDomain extends Constraint
{
  /**
   * @var string Message of a host not allowed, with the parameter {{ domain }}
   */
  public string $message = 'austral_seo.allowed_domain.not_allowed';

  /**
   * @var string Message of a destination that is neither a valid path nor a valid http / https URL
   */
  public string $invalidMessage = 'austral_seo.allowed_domain.invalid';

  /**
   * AllowedDomain constructor
   *
   * @param string|null       $message
   * @param string|null       $invalidMessage
   * @param list<string>|null $groups
   * @param mixed             $payload
   */
  public function __construct(
    ?string $message = null,
    ?string $invalidMessage = null,
    ?array $groups = null,
    mixed $payload = null,
  ) {
    parent::__construct(null, $groups, $payload);
    $this->message = $message ?? $this->message;
    $this->invalidMessage = $invalidMessage ?? $this->invalidMessage;
  }
}

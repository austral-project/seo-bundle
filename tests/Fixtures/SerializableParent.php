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

namespace Austral\SeoBundle\Tests\Fixtures;

/**
 * Parent class with a private and a readonly property (an entity of a bundle extended by the application).
 */
abstract class SerializableParent
{
  /**
   * SerializableParent constructor
   *
   * @param string $secret
   * @param string $code
   */
  public function __construct(
    private string $secret,
    protected readonly string $code,
  ) {
  }

  /**
   * @return string
   */
  public function getSecret(): string
  {
    return $this->secret;
  }

  /**
   * @return string
   */
  public function getCode(): string
  {
    return $this->code;
  }
}

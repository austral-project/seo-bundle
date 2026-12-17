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

use Austral\SeoBundle\Entity\Traits\UrlParameterTrait;

/**
 * Object with the loader of its URLs whose parent has private and readonly properties.
 */
final class SerializableObject extends SerializableParent
{
  use UrlParameterTrait;

  /**
   * @var string
   */
  public string $name = '';

  /**
   * @var string
   */
  private string $own = 'own';

  /**
   * @return string
   */
  public function getOwn(): string
  {
    return $this->own;
  }
}

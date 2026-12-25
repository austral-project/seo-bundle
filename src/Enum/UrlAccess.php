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

namespace Austral\SeoBundle\Enum;

/**
 * Austral Url Access.
 *
 * Access of a URL: public, or protected (the users with the role of the protection, and the visitors who gave a
 * password of one of its lists; without password list, the users with the role only). The sub-pages inherit the
 * protection.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
enum UrlAccess: string
{
  case Public = 'public';
  case Protected = 'protected';

  /**
   * isProtected
   *
   * @return bool
   */
  public function isProtected(): bool
  {
    return self::Protected === $this;
  }
}

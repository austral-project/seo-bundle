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

namespace Austral\SeoBundle\JsonLd\Mapping;

/**
 * Austral Order Direction.
 *
 * The direction of the order of the source of a list (ListSource), its value written in DQL and saved in the JSON of
 * the mapping.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
enum OrderDirection: string
{
  case Asc = 'ASC';
  case Desc = 'DESC';

  /**
   * label
   * Translation key of the direction (domain austral).
   *
   * @return string
   */
  public function label(): string
  {
    return 'choices.jsonLd.orderDirection.'.strtolower($this->value);
  }
}

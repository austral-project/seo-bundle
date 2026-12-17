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

use Austral\EntityBundle\Entity\Entity;
use Austral\SeoBundle\Entity\Interfaces\TreePageInterface;
use Austral\SeoBundle\Entity\Traits\TreePageParentTrait;

/**
 * Object using TreePageParentTrait (the bundle itself does not use it): a parent page by domain.
 *
 * @extends Entity<object>
 *
 * @implements TreePageInterface<object>
 */
final class TreePageObject extends Entity implements TreePageInterface
{
  /** @use TreePageParentTrait<object> */
  use TreePageParentTrait;
}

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

namespace Austral\SeoBundle\Entity\Interfaces;

use Austral\Contracts\Entity\EntityInterface;

/**
 * Austral Tree Page Interface.
 *
 * An object whose URL is under the URL of a parent page: its path is "<path of the parent>/<last segment>". The
 * parent can change with the domain (TreePageParentTrait keeps a parent by domain).
 *
 * @template T of object
 *
 * @extends EntityInterface<T>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @interface
 */
interface TreePageInterface extends EntityInterface
{
  /**
   * The parent page in a domain (null on a single domain).
   *
   * @param string|null $domainId
   *
   * @return TreePageInterface<T>|null
   */
  public function getTreePageParent(?string $domainId = null): ?TreePageInterface;
}

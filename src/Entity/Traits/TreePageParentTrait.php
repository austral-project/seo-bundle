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

namespace Austral\SeoBundle\Entity\Traits;

use Austral\SeoBundle\Entity\Interfaces\TreePageInterface;

/**
 * Austral Tree Page Parent Trait.
 *
 * Implementation of TreePageInterface for an object whose parent is given by another bundle (the page listing the
 * object in a domain, for example): a parent by domain, the parent without domain for the others.
 *
 * @template T of object
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
trait TreePageParentTrait
{
  /**
   * @var array<string, TreePageInterface<T>> parents by domain, "" for the parent without domain
   */
  protected array $treePageParents = [];

  /**
   * addTreePageParent
   *
   * @param TreePageInterface<T> $treePageParent
   * @param string|null          $domainId       null: the parent in every domain without a parent of its own
   *
   * @return $this
   */
  public function addTreePageParent(TreePageInterface $treePageParent, ?string $domainId = null): static
  {
    $this->treePageParents[$domainId ?? ''] = $treePageParent;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getTreePageParent(?string $domainId = null): ?TreePageInterface
  {
    return $this->treePageParents[$domainId ?? ''] ?? $this->treePageParents[''] ?? null;
  }
}

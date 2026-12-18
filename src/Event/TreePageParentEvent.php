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

namespace Austral\SeoBundle\Event;

use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Entity\Interfaces\TreePageInterface;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Austral Tree Page Parent Event.
 *
 * "Which page is the parent of this object in this context?": dispatched (NAME) by the generator of the URLs when an
 * object (TreePageInterface) has no parent in memory for the domain of the context. The bundles that know it answer
 * with setParent() (website-bundle: the page listing the class of the object in this domain). The parent given is
 * checked by the provider of the contexts as any other parent, and kept on the object when it uses
 * TreePageParentTrait (it is not asked again). Without answer, the object has no parent.
 *
 * @template T of object
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class TreePageParentEvent extends Event
{
  /**
   * Name of the event.
   */
  public const string NAME = 'austral.seo.tree_page_parent';

  /**
   * @var TreePageInterface<T>|null parent page given by a listener
   */
  private ?TreePageInterface $parent = null;

  /**
   * TreePageParentEvent constructor
   *
   * @param TreePageInterface<T> $object  The object whose parent is asked
   * @param UrlContext           $context The context of the URL generated
   */
  public function __construct(
    private readonly TreePageInterface $object,
    private readonly UrlContext $context,
  ) {
  }

  /**
   * getObject
   * The object whose parent is asked.
   *
   * @return TreePageInterface<T>
   */
  public function getObject(): TreePageInterface
  {
    return $this->object;
  }

  /**
   * getContext
   * The context of the URL generated: its domain (null on a single domain) and its language.
   *
   * @return UrlContext
   */
  public function getContext(): UrlContext
  {
    return $this->context;
  }

  /**
   * setParent
   * Gives the parent page of the object in the domain of the context (null: no parent).
   *
   * @param TreePageInterface<T>|null $parent
   *
   * @return $this
   */
  public function setParent(?TreePageInterface $parent): self
  {
    $this->parent = $parent;

    return $this;
  }

  /**
   * getParent
   * The parent page given, null when no listener gave one.
   *
   * @return TreePageInterface<T>|null
   */
  public function getParent(): ?TreePageInterface
  {
    return $this->parent;
  }
}

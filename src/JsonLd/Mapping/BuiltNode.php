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
 * Austral Built Node.
 *
 * A node built by JsonLdNodeBuilder: the node (null when no property has a value) and the required properties whose
 * value is empty ("mainEntity.name" for a sub-property of a list), shown by the preview and counted by the module.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class BuiltNode
{
  /**
   * BuiltNode constructor
   *
   * @param array<string, mixed>|null $node
   * @param list<string>              $missing Required properties without value
   */
  public function __construct(
    public ?array $node,
    public array $missing = [],
  ) {
  }

  /**
   * isComplete
   * Whether every required property has a value.
   *
   * @return bool
   */
  public function isComplete(): bool
  {
    return [] === $this->missing;
  }
}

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

namespace Austral\SeoBundle\JsonLd\Catalog;

use Austral\SeoBundle\Configuration\SeoConfiguration;

/**
 * Austral Json Ld Type Registry.
 *
 * The catalog of the JSON-LD types: the services with the tag austral_seo.json_ld_type, without the types disabled in
 * the configuration (austral_seo.json_ld.types: { <key>: false }). A disabled type is unknown here: it disappears from
 * the selects of the admin and the mappings saved with it are ignored (kept in the database). The catalog is built at
 * the first call, not with the service.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class JsonLdTypeRegistry
{
  /**
   * @var array<string, JsonLdTypeInterface>|null enabled types by key, built at the first call
   */
  private ?array $enabledTypes = null;

  /**
   * JsonLdTypeRegistry constructor
   *
   * @param iterable<JsonLdTypeInterface> $types            Tag austral_seo.json_ld_type
   * @param SeoConfiguration              $seoConfiguration json_ld.types.<key>: the type enabled (true) or disabled (false)
   */
  public function __construct(
    private readonly iterable $types,
    private readonly SeoConfiguration $seoConfiguration,
  ) {
  }

  /**
   * all
   * The enabled types by key, by group (JsonLdTypeGroup::position()) then in the order of their services.
   *
   * @return array<string, JsonLdTypeInterface>
   *
   * @throws \LogicException when two types have the same key
   */
  public function all(): array
  {
    return $this->enabledTypes ??= $this->build();
  }

  /**
   * get
   * An enabled type by its key, null when it is unknown or disabled.
   *
   * @param string $key
   *
   * @return JsonLdTypeInterface|null
   *
   * @throws \LogicException when two types have the same key
   */
  public function get(string $key): ?JsonLdTypeInterface
  {
    return $this->all()[$key] ?? null;
  }

  /**
   * has
   * Whether a type is known and enabled.
   *
   * @param string $key
   *
   * @return bool
   *
   * @throws \LogicException when two types have the same key
   */
  public function has(string $key): bool
  {
    return isset($this->all()[$key]);
  }

  /**
   * resolve
   * An enabled type from a key ("article"), a schema.org type ("Article") or one of its sub-types ("NewsArticle",
   * given back as the sub-type); null when none matches (#[JsonLd] of the entities).
   *
   * @param string $name
   *
   * @return array{0: JsonLdTypeInterface, 1: string|null}|null
   *
   * @throws \LogicException when two types have the same key
   */
  public function resolve(string $name): ?array
  {
    $type = $this->get($name);
    if (null !== $type)
    {
      return [$type, null];
    }
    foreach ($this->all() as $one)
    {
      if ($one->getSchemaType() === $name)
      {
        return [$one, null];
      }
    }
    foreach ($this->all() as $one)
    {
      if (\in_array($name, $one->getSubTypes(), true))
      {
        return [$one, $name];
      }
    }

    return null;
  }

  /**
   * byGroup
   * The enabled types by group, the groups in their order.
   *
   * @return array<string, list<JsonLdTypeInterface>> by value of JsonLdTypeGroup
   *
   * @throws \LogicException when two types have the same key
   */
  public function byGroup(): array
  {
    $groups = [];
    foreach ($this->all() as $type)
    {
      $groups[$type->getGroup()->value][] = $type;
    }

    return $groups;
  }

  /**
   * build
   *
   * @return array<string, JsonLdTypeInterface>
   *
   * @throws \LogicException when two types have the same key
   */
  private function build(): array
  {
    $types = [];
    $positions = [];
    foreach ($this->types as $type)
    {
      $key = $type->getKey();
      if (isset($positions[$key]))
      {
        throw new \LogicException(\sprintf('Two JSON-LD types have the key "%s": "%s" and "%s".', $key, $types[$key]::class, $type::class));
      }
      $positions[$key] = \count($positions);
      $types[$key] = $type;
    }
    uasort($types, static fn (JsonLdTypeInterface $a, JsonLdTypeInterface $b): int => [$a->getGroup()->position(), $positions[$a->getKey()]] <=> [$b->getGroup()->position(), $positions[$b->getKey()]]);

    // The configuration is read by key (SeoConfiguration flattens the maps)
    return array_filter($types, fn (JsonLdTypeInterface $type): bool => false !== $this->seoConfiguration->get('json_ld.types.'.$type->getKey(), true));
  }
}

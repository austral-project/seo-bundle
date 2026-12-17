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

use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Index\IndexedUrl;

/**
 * Austral Url Parameter Trait.
 *
 * Implementation of UrlParameterAwareInterface: object.urlParameter in the templates, read from the compact index
 * (UrlIndex) when it is asked, never from a query of its own and never created. The loader is not serialized
 * (__serialize(), __unserialize()): a class using this trait and serializing its own values merges them.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
trait UrlParameterTrait
{
  /**
   * @var (\Closure(object, UrlContext|null): (IndexedUrl|null))|null not mapped, given when the object is loaded
   */
  protected ?\Closure $urlParameterLoader = null;

  /**
   * {@inheritDoc}
   */
  public function setUrlParameterLoader(\Closure $loader): static
  {
    $this->urlParameterLoader = $loader;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getUrlParameter(?UrlContext $context = null): ?IndexedUrl
  {
    return null !== $this->urlParameterLoader ? ($this->urlParameterLoader)($this, $context) : null;
  }

  /**
   * __serialize
   * The values of the object without the loader of its URLs (a closure is not serializable): it is given again when
   * the object is loaded by Doctrine. Every property is kept, the private ones of the parent classes included, with
   * the keys of an array cast ("\0<class>\0<name>" private, "\0*\0<name>" protected, "<name>" public).
   *
   * @return array<string, mixed>
   */
  public function __serialize(): array
  {
    $values = (array) $this;
    unset($values["\0*\0urlParameterLoader"]);

    return $values;
  }

  /**
   * __unserialize
   * The values of __serialize(), set by reflection (private properties of the parent classes and readonly
   * properties included); a property that no longer exists is ignored.
   *
   * @param array<string, mixed> $data
   *
   * @return void
   */
  public function __unserialize(array $data): void
  {
    foreach ($data as $key => $value)
    {
      $parts = explode("\0", (string) $key);
      $class = 3 === \count($parts) && '*' !== $parts[1] ? $parts[1] : static::class;
      $property = 3 === \count($parts) ? $parts[2] : (string) $key;
      if (is_a($this, $class) && property_exists($class, $property))
      {
        new \ReflectionProperty($class, $property)->setValue($this, $value);
      }
    }
    $this->urlParameterLoader = null;
  }
}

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

namespace Austral\SeoBundle\JsonLd\Type;

use Austral\SeoBundle\Index\UrlIndex;
use Austral\SeoBundle\JsonLd\Catalog\AbstractJsonLdType;
use Austral\SeoBundle\JsonLd\Catalog\JsonLdProperty;
use Austral\SeoBundle\JsonLd\Catalog\JsonLdTypeGroup;
use Austral\SeoBundle\JsonLd\Catalog\PropertyType;
use Austral\SeoBundle\JsonLd\Mapping\BuildContext;
use Austral\SeoBundle\Routing\UrlGenerator;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Austral Breadcrumb List Type.
 *
 * BreadcrumbList (schema.org, rich result "Breadcrumb" of Google), built from the tree of the URLs: the homepage,
 * then the URL of each prefix of the path of the page ("a", "a/b" for "a/b/c", the missing ones skipped), then the
 * page; the URLs that are not published or are protected are left out. Read in the index of the URLs, without query.
 * Nothing on the homepage or with less than two items.
 *
 * @template T of object
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class BreadcrumbListType extends AbstractJsonLdType
{
  /**
   * BreadcrumbListType constructor
   *
   * @param UrlIndex<T>     $urlIndex
   * @param UrlGenerator<T> $urlGenerator
   */
  public function __construct(
    private readonly UrlIndex $urlIndex,
    private readonly UrlGenerator $urlGenerator,
  ) {
  }

  /**
   * {@inheritDoc}
   */
  public function getKey(): string
  {
    return 'breadcrumb_list';
  }

  /**
   * {@inheritDoc}
   */
  public function getSchemaType(): string
  {
    return 'BreadcrumbList';
  }

  /**
   * {@inheritDoc}
   */
  public function getGroup(): JsonLdTypeGroup
  {
    return JsonLdTypeGroup::Google;
  }

  /**
   * {@inheritDoc}
   */
  public function getIdFragment(): string
  {
    return '#breadcrumb';
  }

  /**
   * {@inheritDoc}
   */
  public function automaticValue(JsonLdProperty $property, BuildContext $context): mixed
  {
    $page = $context->getPage();
    $urlParameter = $page->urlParameter;
    if ('itemListElement' !== $property->name || null === $urlParameter || '' === $urlParameter->getPath())
    {
      return null;
    }
    $path = $urlParameter->getPath();
    $paths = [''];
    $prefix = '';
    foreach (explode('/', $path) as $segment)
    {
      $prefix = '' === $prefix ? $segment : "{$prefix}/{$segment}";
      $paths[] = $prefix;
    }
    $items = [];
    foreach ($paths as $one)
    {
      if ($one === $path)
      {
        $name = $urlParameter->getName();
        $url = $page->url;
      }
      else
      {
        $indexedUrl = $this->urlIndex->findByPath($page->urlContext, $one);
        if (null === $indexedUrl || !$indexedUrl->isPublished() || $indexedUrl->isProtected())
        {
          continue;
        }
        $name = $indexedUrl->getName();
        $url = $this->urlGenerator->generate($indexedUrl, [], null, UrlGeneratorInterface::ABSOLUTE_URL);
      }
      if (null !== $name && '' !== trim($name) && null !== $url)
      {
        $items[] = ['@type' => 'ListItem', 'position' => \count($items) + 1, 'name' => trim($name), 'item' => $url];
      }
    }

    return \count($items) >= 2 ? $items : null;
  }

  /**
   * {@inheritDoc}
   */
  protected function properties(): array
  {
    return [
      JsonLdProperty::automatic('itemListElement', PropertyType::List, required: true),
    ];
  }
}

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
use Austral\SeoBundle\JsonLd\Mapping\ListSource;
use Austral\SeoBundle\Routing\UrlGenerator;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Austral Item List Type.
 *
 * ItemList (schema.org, rich result "Carousel" of Google), on a page listing objects (with a WebPage
 * "CollectionPage"): a ListItem by object of the list of the page (the list given by the page, JsonLdItemList, else
 * the source of list of the mapping), with its position and the absolute URL of the object in the context of the page;
 * only the objects with a published and public URL in that context (index of the URLs) are listed, so a list given by
 * a controller with drafts or protected pages never publishes them; ListSource::MAX_LIMIT items at most.
 *
 * @template T of object
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ItemListType extends AbstractJsonLdType
{
  /**
   * ItemListType constructor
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
    return 'item_list';
  }

  /**
   * {@inheritDoc}
   */
  public function getSchemaType(): string
  {
    return 'ItemList';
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
  public function usesListSource(): bool
  {
    return true;
  }

  /**
   * {@inheritDoc}
   */
  public function automaticValue(JsonLdProperty $property, BuildContext $context): mixed
  {
    if ('itemListElement' !== $property->name)
    {
      return null;
    }
    $items = [];
    $urlContext = $context->getPage()->urlContext;
    foreach ($context->getItems() as $object)
    {
      $indexedUrl = $this->urlIndex->findByObject($object, $urlContext);
      if (null === $indexedUrl || !$indexedUrl->isPublished() || $indexedUrl->isProtected())
      {
        continue;
      }
      $url = $this->urlGenerator->generate($indexedUrl, [], null, UrlGeneratorInterface::ABSOLUTE_URL);
      if (null !== $url)
      {
        $items[] = ['@type' => 'ListItem', 'position' => \count($items) + 1, 'url' => $url];
      }
      if (\count($items) >= ListSource::MAX_LIMIT)
      {
        break;
      }
    }

    return [] !== $items ? $items : null;
  }

  /**
   * {@inheritDoc}
   */
  protected function properties(): array
  {
    return [
      JsonLdProperty::text('name', default: '%page.title%'),
      JsonLdProperty::automatic('itemListElement', PropertyType::List, required: true),
    ];
  }
}

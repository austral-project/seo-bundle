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

namespace Austral\SeoBundle\JsonLd\Provider;

use Austral\SeoBundle\JsonLd\Catalog\JsonLdTypeRegistry;
use Austral\SeoBundle\JsonLd\JsonLdContext;
use Austral\SeoBundle\JsonLd\JsonLdProviderInterface;
use Austral\SeoBundle\JsonLd\Mapping\JsonLdNodeBuilder;
use Austral\SeoBundle\JsonLd\Mapping\MappingResolver;
use Austral\SeoBundle\JsonLd\Mapping\ValueSource;
use Austral\SeoBundle\JsonLd\Type\OrganizationType;
use Austral\SeoBundle\JsonLd\Type\WebSiteType;
use Austral\SeoBundle\JsonLd\Variable\VariableScope;
use Psr\Log\LoggerInterface;

/**
 * Austral Mapped Json Ld Provider.
 *
 * The JSON-LD set without code: a node by mapping of the page (MappingResolver: attributes #[JsonLd], module
 * "Structured data": mappings of the site, of the type of page, of the pages chosen and of the URL of the page), built
 * by JsonLdNodeBuilder on the page and its object (loaded only for a mapping that is not of the site). A mapping of the
 * site is built on the variables of the page and of the site only, without the object of the page, on every page (a
 * variable of the object, written in a mapping of the site outside of its form, gives nothing; the same for the values
 * of a mapping of the site overridden by a more precise one, MappingRow::$siteValues). A page without object (a page of
 * search, a controller of the application that renders the SEO of the <head>) gets the mappings of the site. A mapping
 * that cannot be built is left out (logged), the other ones are still given. A protected page is never asked for:
 * JsonLdCollector calls no provider on it. When the page has an Organization, the publisher of its WebSite is a
 * reference to it ({"@id": <its @id>}) instead of a node of its own, unless the publisher is set empty.
 * Priority -100: a provider of the application giving a node with the same "@id" replaces it.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class MappedJsonLdProvider implements JsonLdProviderInterface
{
  /**
   * MappedJsonLdProvider constructor
   *
   * @param MappingResolver      $mappingResolver
   * @param JsonLdTypeRegistry   $typeRegistry
   * @param JsonLdNodeBuilder    $nodeBuilder
   * @param LoggerInterface|null $logger
   */
  public function __construct(
    private readonly MappingResolver $mappingResolver,
    private readonly JsonLdTypeRegistry $typeRegistry,
    private readonly JsonLdNodeBuilder $nodeBuilder,
    private readonly ?LoggerInterface $logger = null,
  ) {
  }

  /**
   * {@inheritDoc}
   */
  public function nodes(JsonLdContext $context): iterable
  {
    $mappings = $this->mappingResolver->resolve($context);
    if ([] === $mappings)
    {
      return [];
    }
    $objectClass = $context->urlParameter?->getObjectClass();
    // The scope with the object built at the first mapping that is not a mapping of the site: a page with mappings of
    // the site only never loads its object
    $scope = null;
    $siteScope = new VariableScope($context);
    $nodes = [];
    $organizationId = null;
    $webSite = null;
    foreach ($mappings as $mapping)
    {
      $type = $this->typeRegistry->get($mapping->typeKey);
      if (null === $type)
      {
        continue;
      }
      try
      {
        $node = $this->nodeBuilder->build($type, $mapping, $mapping->isOfSite()
          ? $siteScope
          : $scope ??= new VariableScope($context, $context->getObject(), null !== $objectClass && class_exists($objectClass) ? $objectClass : null))->node;
      }
      catch (\Throwable $exception)
      {
        $this->logger?->error('The JSON-LD {type} of the page {url} cannot be built: {message}', [
          'type' => $mapping->typeKey,
          'url' => $context->url,
          'message' => $exception->getMessage(),
          'exception' => $exception,
        ]);
        continue;
      }
      if (null === $node)
      {
        continue;
      }
      if ($type instanceof OrganizationType && \is_string($node['@id'] ?? null))
      {
        $organizationId = $node['@id'];
      }
      if ($type instanceof WebSiteType && ValueSource::Empty !== $mapping->getValue('publisher')?->source)
      {
        $webSite = \count($nodes);
      }
      $nodes[] = $node;
    }
    if (null !== $organizationId && null !== $webSite)
    {
      $nodes[$webSite]['publisher'] = ['@id' => $organizationId];
    }

    return $nodes;
  }
}

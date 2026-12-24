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

namespace Austral\SeoBundle\JsonLd;

use Psr\Log\LoggerInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Austral Json Ld Collector.
 *
 * The JSON-LD of a page: the nodes of every JsonLdProviderInterface (tag austral_seo.json_ld_provider, by priority) in
 * a single graph, {"@context": "https://schema.org", "@graph": [...]}. A node without "@type" is ignored; for two
 * nodes with the same "@id", the first one (the provider with the highest priority) is kept. Built once by page and
 * request, forgotten by kernel.reset. Rendered by Austral:SeoHead (SeoMetadata::getJsonLd()).
 *
 * A protected page (its URL in the index, or its access, as the robots of SeoMetadata) has no JSON-LD at all: no
 * provider is called. The form of its password (ProtectionListener) can be rendered with the layout of the site, and a
 * node would show the content of the page.
 *
 * The JSON-LD never breaks the page: the nodes of a provider that throws are ignored, and a graph that cannot be
 * encoded is not rendered; both are logged.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class JsonLdCollector implements ResetInterface
{
  /**
   * Flags of json_encode(): the JSON can be written as it is in a <script>, <, >, &, ' and " being escaped as
   * \u003C...; an invalid UTF-8 sequence is replaced by U+FFFD.
   */
  public const int JSON_FLAGS = \JSON_HEX_TAG | \JSON_HEX_AMP | \JSON_HEX_APOS | \JSON_HEX_QUOT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_INVALID_UTF8_SUBSTITUTE | \JSON_THROW_ON_ERROR;

  /**
   * @var array<string, array{'@context': string, '@graph': list<array<string, mixed>>}|null> graphs by key of page
   */
  private array $graphs = [];

  /**
   * JsonLdCollector constructor
   *
   * @param iterable<JsonLdProviderInterface> $providers By priority
   * @param LoggerInterface|null              $logger
   */
  public function __construct(
    private readonly iterable $providers,
    private readonly ?LoggerInterface $logger = null,
  ) {
  }

  /**
   * graph
   * The JSON-LD graph of a page, null when no provider gives a node.
   *
   * @param JsonLdContext $context
   *
   * @return array{'@context': string, '@graph': list<array<string, mixed>>}|null
   */
  public function graph(JsonLdContext $context): ?array
  {
    $key = $context->getKey();
    if (!\array_key_exists($key, $this->graphs))
    {
      $this->graphs[$key] = $this->build($context);
    }

    return $this->graphs[$key];
  }

  /**
   * render
   * The JSON-LD graph of a page, encoded to be written as it is in a <script type="application/ld+json">; null when
   * the graph is empty or cannot be encoded (logged).
   *
   * @param JsonLdContext $context
   *
   * @return string|null
   */
  public function render(JsonLdContext $context): ?string
  {
    $graph = $this->graph($context);
    if (null === $graph)
    {
      return null;
    }
    try
    {
      return json_encode($graph, self::JSON_FLAGS);
    }
    catch (\JsonException $exception)
    {
      $this->logger?->error('The JSON-LD of the page {url} cannot be encoded: {message}', [
        'url' => $context->url,
        'message' => $exception->getMessage(),
        'exception' => $exception,
      ]);

      return null;
    }
  }

  /**
   * {@inheritDoc}
   */
  public function reset(): void
  {
    $this->graphs = [];
  }

  /**
   * build
   *
   * @param JsonLdContext $context
   *
   * @return array{'@context': string, '@graph': list<array<string, mixed>>}|null
   */
  private function build(JsonLdContext $context): ?array
  {
    if ($this->isProtected($context))
    {
      return null;
    }
    $nodes = [];
    $ids = [];
    foreach ($this->providers as $provider)
    {
      foreach ($this->providerNodes($provider, $context) as $node)
      {
        unset($node['@context']);
        if (!isset($node['@type']))
        {
          continue;
        }
        $id = $node['@id'] ?? null;
        if (\is_string($id))
        {
          if (isset($ids[$id]))
          {
            continue;
          }
          $ids[$id] = true;
        }
        $nodes[] = $node;
      }
    }

    return [] !== $nodes ? ['@context' => 'https://schema.org', '@graph' => $nodes] : null;
  }

  /**
   * isProtected
   * The page is protected: its URL in the index (protected by itself or by a parent), or its access.
   *
   * @param JsonLdContext $context
   *
   * @return bool
   */
  private function isProtected(JsonLdContext $context): bool
  {
    return true === $context->indexedUrl?->isProtected() || true === $context->urlParameter?->getAccess()->isProtected();
  }

  /**
   * providerNodes
   * The nodes of a provider, none when it throws (logged): a provider never breaks the <head> of the page.
   *
   * @param JsonLdProviderInterface $provider
   * @param JsonLdContext           $context
   *
   * @return list<array<string, mixed>>
   */
  private function providerNodes(JsonLdProviderInterface $provider, JsonLdContext $context): array
  {
    try
    {
      $nodes = [];
      foreach ($provider->nodes($context) as $node)
      {
        $nodes[] = $node;
      }

      return $nodes;
    }
    catch (\Throwable $exception)
    {
      $this->logger?->error('The JSON-LD provider {provider} failed on the page {url}: {message}', [
        'provider' => $provider::class,
        'url' => $context->url,
        'message' => $exception->getMessage(),
        'exception' => $exception,
      ]);

      return [];
    }
  }
}

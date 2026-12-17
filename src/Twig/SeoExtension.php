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

namespace Austral\SeoBundle\Twig;

use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Routing\UrlGenerator;
use Twig\Extension\AbstractExtension;
use Twig\Node\Expression\ArrayExpression;
use Twig\Node\Expression\ConstantExpression;
use Twig\Node\Node;
use Twig\TwigFunction;

/**
 * Austral Seo Twig Extension.
 *
 * The URLs of the objects in the templates (UrlGenerator), in the current context or in the one given:
 *
 *   {{ austral_path(page) }}            {{ austral_url(page, {page: 2}) }}
 *   {{ austral_path(indexedUrl) }}      {{ austral_url(urlParameter) }}
 *
 * The route is never given: it is the route of the entity or austral_seo.routes.page (austral_seo.routes.homepage
 * for an empty path).
 *
 * @template T of object
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class SeoExtension extends AbstractExtension
{
  /**
   * SeoExtension constructor
   *
   * @param UrlGenerator<T> $urlGenerator
   */
  public function __construct(private readonly UrlGenerator $urlGenerator)
  {
  }

  /**
   * {@inheritDoc}
   */
  public function getFunctions(): array
  {
    return [
      new TwigFunction('austral_path', $this->path(...), ['is_safe_callback' => $this->isUrlGenerationSafe(...)]),
      new TwigFunction('austral_url', $this->url(...), ['is_safe_callback' => $this->isUrlGenerationSafe(...)]),
    ];
  }

  /**
   * path
   * The absolute path of an object, a UrlParameter or an IndexedUrl ("" when it has no URL).
   *
   * @param object|null          $target
   * @param array<string, mixed> $parameters
   * @param UrlContext|null      $context
   *
   * @return string
   */
  public function path(?object $target, array $parameters = [], ?UrlContext $context = null): string
  {
    return null !== $target ? ($this->urlGenerator->path($target, $parameters, $context) ?? '') : '';
  }

  /**
   * url
   * The absolute URL of an object, a UrlParameter or an IndexedUrl ("" when it has no URL).
   *
   * @param object|null          $target
   * @param array<string, mixed> $parameters
   * @param UrlContext|null      $context
   *
   * @return string
   */
  public function url(?object $target, array $parameters = [], ?UrlContext $context = null): string
  {
    return null !== $target ? ($this->urlGenerator->url($target, $parameters, $context) ?? '') : '';
  }

  /**
   * isUrlGenerationSafe
   * As the functions path() and url() of Symfony: the URL is safe in HTML when its parameters are constants.
   *
   * @param Node $argsNode
   *
   * @return list<string>
   */
  public function isUrlGenerationSafe(Node $argsNode): array
  {
    $paramsNode = $argsNode->hasNode('parameters') ? $argsNode->getNode('parameters') : ($argsNode->hasNode('1') ? $argsNode->getNode('1') : null);
    if (null === $paramsNode || ($paramsNode instanceof ArrayExpression && \count($paramsNode) <= 2 && (!$paramsNode->hasNode('1') || $paramsNode->getNode('1') instanceof ConstantExpression)))
    {
      return ['html'];
    }

    return [];
  }
}

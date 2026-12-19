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

namespace Austral\SeoBundle\Bridge\Admin\Twig;

use Austral\SeoBundle\Entity\Interfaces\UrlParameterInterface;
use Austral\SeoBundle\Routing\UrlGenerator;
use Symfony\Component\Routing\Exception\ExceptionInterface as RoutingException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Austral Seo Google Preview Twig Extension.
 *
 * The breadcrumb shown by Google before the last part of the path of a URL, in the Google preview of the admin
 * (google-preview.html.twig): the host of the context of the URL (the domain with domain-bundle, the host of the
 * request on a single site), then the parts of the path of its absolute URL (route prefix included, "en" for
 * "/en/services/contact"), without the last part, refreshed while it is typed:
 *
 *   {{ austral_seo_google_breadcrumb(urlParameter)|join(' › ') }}   www.site.fr › en › services
 *
 * @template T of object
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class GooglePreviewExtension extends AbstractExtension
{
  /**
   * GooglePreviewExtension constructor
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
      new TwigFunction('austral_seo_google_breadcrumb', $this->breadcrumb(...)),
    ];
  }

  /**
   * breadcrumb
   * The host then the parts of the path of the absolute URL of a URL, without the last part when the URL has a path
   * (the last part is the one of the field "pathLast"). Empty when the URL cannot be generated (missing route): the
   * preview then shows the path alone.
   *
   * @param UrlParameterInterface<T> $urlParameter
   *
   * @return list<string>
   */
  public function breadcrumb(UrlParameterInterface $urlParameter): array
  {
    try
    {
      $url = $this->urlGenerator->generate($urlParameter, [], null, UrlGeneratorInterface::ABSOLUTE_URL);
    }
    catch (RoutingException)
    {
      return [];
    }
    $host = null !== $url ? parse_url($url, \PHP_URL_HOST) : null;
    if (!\is_string($host) || '' === $host)
    {
      return [];
    }
    $path = parse_url((string) $url, \PHP_URL_PATH);
    $parts = array_values(array_filter(
      explode('/', \is_string($path) ? $path : ''),
      static fn (string $part): bool => '' !== $part,
    ));
    if ('' !== $urlParameter->getPath())
    {
      array_pop($parts);
    }

    return [$host, ...array_map(rawurldecode(...), $parts)];
  }
}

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

namespace Austral\SeoBundle\Twig\Components\SeoHead;

use Austral\SeoBundle\Entity\Interfaces\UrlParameterInterface;
use Austral\SeoBundle\Seo\SeoMetadata;

/**
 * Austral:SeoHead.
 *
 * The SEO tags of the <head> of a page (SeoMetadata): title, description, robots, canonical, hreflang, Open Graph,
 * Twitter and the JSON-LD of the page (JsonLdCollector). The URL of the current request by default, or the one given:
 *
 *   <twig:Austral:SeoHead/>
 *   <twig:Austral:SeoHead urlParameter="{{ urlParameter }}"/>
 *
 * The template is overridden in templates/bundles/AustralSeoBundle/components/seo-head/seo-head.html.twig.
 *
 * @template T of object
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class SeoHead
{
  /**
   * @var UrlParameterInterface<T>|null URL of the page, the one of the current request by default
   */
  public ?UrlParameterInterface $urlParameter = null;

  /**
   * SeoHead constructor
   *
   * @param SeoMetadata<T> $seoMetadata
   */
  public function __construct(private readonly SeoMetadata $seoMetadata)
  {
  }

  /**
   * getMetadata
   * The SEO of the page (this.metadata in the template).
   *
   * @return SeoMetadata<T>
   */
  public function getMetadata(): SeoMetadata
  {
    if (null !== $this->urlParameter)
    {
      $this->seoMetadata->setUrlParameter($this->urlParameter);
    }

    return $this->seoMetadata;
  }
}

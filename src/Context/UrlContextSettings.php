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

namespace Austral\SeoBundle\Context;

/**
 * Austral Url Context Settings.
 *
 * SEO settings of a URL context: the suffixes of the titles and the global index / follow of the robots.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class UrlContextSettings
{
  /**
   * UrlContextSettings constructor
   *
   * @param bool        $isIndex             The pages can be indexed
   * @param bool        $isFollow            The links of the pages can be followed
   * @param string|null $titleSuffix         Added to the title of every page but the homepage
   * @param string|null $titleSuffixHomepage Added to the title of the homepage
   */
  public function __construct(
    public bool $isIndex = true,
    public bool $isFollow = true,
    public ?string $titleSuffix = null,
    public ?string $titleSuffixHomepage = null,
  ) {
  }
}

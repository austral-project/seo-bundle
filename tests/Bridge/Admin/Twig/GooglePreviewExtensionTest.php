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

namespace Austral\SeoBundle\Tests\Bridge\Admin\Twig;

use Austral\SeoBundle\Bridge\Admin\Twig\GooglePreviewExtension;
use Austral\SeoBundle\Routing\UrlGenerator;
use Austral\SeoBundle\Tests\Fixtures\Entity\UrlParameter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Exception\RouteNotFoundException;

/**
 * The breadcrumb of Google of the preview: host, then the parts of the path without the last one.
 */
#[CoversClass(GooglePreviewExtension::class)]
final class GooglePreviewExtensionTest extends TestCase
{
  /**
   * @return iterable<string, array{string, string|null, list<string>}>
   */
  public static function urls(): iterable
  {
    yield 'page of a domain' => ['services/contact', 'https://www.site.fr/services/contact', ['www.site.fr', 'services']];
    yield 'route with a prefix' => ['services/contact', 'https://www.site.fr/en/services/contact', ['www.site.fr', 'en', 'services']];
    yield 'first level' => ['services', 'http://localhost/services', ['localhost']];
    yield 'homepage' => ['', 'https://www.site.fr/', ['www.site.fr']];
    yield 'encoded part' => ['été/contact', 'https://www.site.fr/%C3%A9t%C3%A9/contact', ['www.site.fr', 'été']];
    yield 'no URL' => ['services', null, []];
    yield 'no host' => ['services', '/services', []];
  }

  /**
   * @param list<string> $expected
   */
  #[DataProvider('urls')]
  public function testTheBreadcrumb(string $path, ?string $url, array $expected): void
  {
    $urlParameter = new UrlParameter();
    $urlParameter->setPath($path);
    $urlGenerator = $this->createMock(UrlGenerator::class);
    $urlGenerator->method('generate')->willReturn($url);

    self::assertSame($expected, new GooglePreviewExtension($urlGenerator)->breadcrumb($urlParameter));
  }

  public function testAUrlWithoutRouteHasNoBreadcrumb(): void
  {
    $urlGenerator = $this->createMock(UrlGenerator::class);
    $urlGenerator->method('generate')->willThrowException(new RouteNotFoundException('No route.'));

    self::assertSame([], new GooglePreviewExtension($urlGenerator)->breadcrumb(new UrlParameter()));
  }

  public function testTheFunction(): void
  {
    $functions = new GooglePreviewExtension($this->createMock(UrlGenerator::class))->getFunctions();

    self::assertCount(1, $functions);
    self::assertSame('austral_seo_google_breadcrumb', $functions[0]->getName());
  }
}

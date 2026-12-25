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

namespace Austral\SeoBundle\Seo;

use Austral\Contracts\File\FileInterface;
use Austral\EntityFileBundle\File\Link\Generator as FileLinkGenerator;
use Austral\SeoBundle\Context\UrlContextProviderInterface;
use Austral\SeoBundle\Entity\Interfaces\UrlParameterInterface;
use Austral\SeoBundle\Index\IndexedUrl;
use Austral\SeoBundle\Index\UrlIndex;
use Austral\SeoBundle\JsonLd\JsonLdCollector;
use Austral\SeoBundle\JsonLd\JsonLdContext;
use Austral\SeoBundle\Routing\UrlGenerator;
use Austral\SeoBundle\Routing\UrlResolver;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Austral Seo Metadata.
 *
 * The SEO of the page of the current request, from its UrlParameter (UrlResolver::REQUEST_ATTRIBUTE, or given with
 * setUrlParameter()) and the settings of its context:
 * - the title (title of the URL or its name) with the suffix of the context (of the homepage for an empty path);
 * - the description, the absolute canonical URL;
 * - the robots: index and follow of the context × of the URL, noindex for a protected URL;
 * - Open Graph and Twitter, twitter:site being the X (Twitter) profile of the site (SocialProfiles, from the variable
 *   site.sameAs of SiteVariables);
 * - hreflang: the published and public URLs of the same object in the other languages of its domain, and x-default;
 * - the JSON-LD of the page (JsonLdCollector: the nodes of the JSON-LD providers, the structured data set in the
 *   admin among them).
 * Each value can be replaced by the application (setters). Rendered by the component Austral:SeoHead.
 *
 * @template T of object
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class SeoMetadata implements ResetInterface
{
  /**
   * @var UrlParameterInterface<T>|null
   */
  private ?UrlParameterInterface $urlParameter = null;

  /**
   * @var array<string, mixed> values given by the application
   */
  private array $overrides = [];

  /**
   * SeoMetadata constructor
   *
   * @param RequestStack                $requestStack
   * @param UrlResolver<T>              $urlResolver
   * @param UrlIndex<T>                 $urlIndex
   * @param UrlGenerator<T>             $urlGenerator
   * @param UrlContextProviderInterface $urlContextProvider
   * @param FileLinkGenerator<T>|null   $fileLinkGenerator  URL of the social image
   * @param SocialProfiles|null         $socialProfiles     Social profiles of the site (twitter:site)
   * @param JsonLdCollector|null        $jsonLdCollector    JSON-LD of the page
   * @param LoggerInterface|null        $logger             Logs an object of the page that cannot be loaded
   */
  public function __construct(
    private readonly RequestStack $requestStack,
    private readonly UrlResolver $urlResolver,
    private readonly UrlIndex $urlIndex,
    private readonly UrlGenerator $urlGenerator,
    private readonly UrlContextProviderInterface $urlContextProvider,
    private readonly ?FileLinkGenerator $fileLinkGenerator = null,
    private readonly ?SocialProfiles $socialProfiles = null,
    private readonly ?JsonLdCollector $jsonLdCollector = null,
    private readonly ?LoggerInterface $logger = null,
  ) {
  }

  /**
   * getUrlParameter
   * The URL of the page: the one given, or the one of the current request.
   *
   * @return UrlParameterInterface<T>|null
   */
  public function getUrlParameter(): ?UrlParameterInterface
  {
    return $this->urlParameter ?? $this->urlResolver->getRequestUrlParameter($this->requestStack->getMainRequest());
  }

  /**
   * setUrlParameter
   *
   * @param UrlParameterInterface<T>|null $urlParameter
   *
   * @return $this
   */
  public function setUrlParameter(?UrlParameterInterface $urlParameter): static
  {
    $this->urlParameter = $urlParameter;

    return $this;
  }

  /**
   * getTitle
   * The title of the page with the suffix of its context.
   *
   * @return string|null
   */
  public function getTitle(): ?string
  {
    if (\array_key_exists('title', $this->overrides))
    {
      return $this->stringOrNull($this->overrides['title']);
    }
    $urlParameter = $this->getUrlParameter();
    if (null === $urlParameter)
    {
      return null;
    }
    $title = $this->stringOrNull($urlParameter->getSeoTitle()) ?? $this->stringOrNull($urlParameter->getName());
    $settings = $this->urlContextProvider->getSettings($urlParameter->getContext());
    $suffix = '' === $urlParameter->getPath() ? $settings->titleSuffixHomepage : $settings->titleSuffix;

    return null !== $suffix && '' !== $suffix ? trim(($title ?? '').' '.$suffix) : $title;
  }

  /**
   * setTitle
   * The whole title of the page (the suffix is not added).
   *
   * @param string|null $title
   *
   * @return $this
   */
  public function setTitle(?string $title): static
  {
    $this->overrides['title'] = $title;

    return $this;
  }

  /**
   * getDescription
   *
   * @return string|null
   */
  public function getDescription(): ?string
  {
    if (\array_key_exists('description', $this->overrides))
    {
      return $this->stringOrNull($this->overrides['description']);
    }

    return $this->stringOrNull($this->getUrlParameter()?->getSeoDescription());
  }

  /**
   * setDescription
   *
   * @param string|null $description
   *
   * @return $this
   */
  public function setDescription(?string $description): static
  {
    $this->overrides['description'] = $description;

    return $this;
  }

  /**
   * getCanonical
   * The absolute canonical URL: the one of the URL, or the URL of the page.
   *
   * @return string|null
   */
  public function getCanonical(): ?string
  {
    if (\array_key_exists('canonical', $this->overrides))
    {
      return $this->stringOrNull($this->overrides['canonical']);
    }
    $urlParameter = $this->getUrlParameter();
    if (null === $urlParameter)
    {
      return null;
    }
    $canonical = $this->stringOrNull($urlParameter->getSeoCanonical());

    return null !== $canonical
      ? $this->urlGenerator->absolute($canonical, $urlParameter->getContext())
      : $this->urlGenerator->generate($urlParameter, [], null, UrlGeneratorInterface::ABSOLUTE_URL);
  }

  /**
   * setCanonical
   *
   * @param string|null $canonical
   *
   * @return $this
   */
  public function setCanonical(?string $canonical): static
  {
    $this->overrides['canonical'] = $canonical;

    return $this;
  }

  /**
   * isIndex
   * The page can be indexed: the context and the URL allow it, and the URL is not protected.
   *
   * @return bool
   */
  public function isIndex(): bool
  {
    $urlParameter = $this->getUrlParameter();
    $settings = $this->urlContextProvider->getSettings($urlParameter?->getContext() ?? $this->urlContextProvider->getCurrentContext());
    if (!$settings->isIndex || null === $urlParameter)
    {
      return $settings->isIndex;
    }

    return $urlParameter->getIsIndex() && !$this->indexedUrl($urlParameter)?->isProtected() && !$urlParameter->getAccess()->isProtected();
  }

  /**
   * isFollow
   * The links of the page can be followed: the context and the URL allow it.
   *
   * @return bool
   */
  public function isFollow(): bool
  {
    $urlParameter = $this->getUrlParameter();
    $settings = $this->urlContextProvider->getSettings($urlParameter?->getContext() ?? $this->urlContextProvider->getCurrentContext());

    return $settings->isFollow && (null === $urlParameter || $urlParameter->getIsFollow());
  }

  /**
   * getRobots
   * The value of the meta robots.
   *
   * @return string
   */
  public function getRobots(): string
  {
    return ($this->isIndex() ? 'index' : 'noindex').', '.($this->isFollow() ? 'follow' : 'nofollow');
  }

  /**
   * getImage
   * The absolute URL of the social image of the page.
   *
   * @return string|null
   */
  public function getImage(): ?string
  {
    if (\array_key_exists('image', $this->overrides))
    {
      return $this->stringOrNull($this->overrides['image']);
    }
    $urlParameter = $this->getUrlParameter();
    if (null === $urlParameter || null === $this->fileLinkGenerator || !$urlParameter instanceof FileInterface || null === $this->stringOrNull($urlParameter->getSocialImage()))
    {
      return null;
    }

    return $this->fileLinkGenerator->image($urlParameter, 'socialImage', 'original', 'resize', null, null, ['urlType' => UrlGeneratorInterface::ABSOLUTE_URL]);
  }

  /**
   * setImage
   *
   * @param string|null $image Absolute URL of the image
   *
   * @return $this
   */
  public function setImage(?string $image): static
  {
    $this->overrides['image'] = $image;

    return $this;
  }

  /**
   * getOpenGraph
   * The Open Graph properties of the page, without the empty ones.
   *
   * @return array<string, string>
   */
  public function getOpenGraph(): array
  {
    $urlParameter = $this->getUrlParameter();

    return array_filter([
      'og:type' => 'website',
      'og:title' => $this->stringOrNull($urlParameter?->getSocialTitle()) ?? $this->getTitle(),
      'og:description' => $this->stringOrNull($urlParameter?->getSocialDescription()) ?? $this->getDescription(),
      'og:url' => $this->getCanonical(),
      'og:image' => $this->getImage(),
      'og:locale' => $this->openGraphLocale($urlParameter?->getLanguage()),
    ], static fn (?string $value): bool => null !== $value && '' !== $value);
  }

  /**
   * getTwitter
   * The Twitter card of the page, without the empty values. twitter:site is the account of the X (Twitter) profile of
   * the site (SocialProfiles).
   *
   * @return array<string, string>
   */
  public function getTwitter(): array
  {
    $openGraph = $this->getOpenGraph();
    $context = $this->getUrlParameter()?->getContext() ?? $this->urlContextProvider->getCurrentContext();

    return array_filter([
      'twitter:card' => isset($openGraph['og:image']) ? 'summary_large_image' : 'summary',
      'twitter:site' => $this->socialProfiles?->twitterAccount($context),
      'twitter:title' => $openGraph['og:title'] ?? null,
      'twitter:description' => $openGraph['og:description'] ?? null,
      'twitter:image' => $openGraph['og:image'] ?? null,
    ], static fn (?string $value): bool => null !== $value && '' !== $value);
  }

  /**
   * getAlternates
   * The hreflang of the page: an alternative by language with a published and public URL of the same object, then
   * x-default (the first context). A language with a territory is written "fr-FR" (never "fr_FR"). Nothing when the
   * page has no other language.
   *
   * @return list<array{hreflang: string, url: string}>
   */
  public function getAlternates(): array
  {
    $urlParameter = $this->getUrlParameter();
    $indexedUrl = null !== $urlParameter ? $this->indexedUrl($urlParameter) : null;
    if (null === $indexedUrl)
    {
      return [];
    }
    $urls = array_filter(
      [$indexedUrl, ...$this->urlIndex->getAlternates($indexedUrl)],
      static fn (IndexedUrl $url): bool => $url->isPublished() && !$url->isProtected(),
    );
    if (\count($urls) < 2)
    {
      return [];
    }
    $alternates = [];
    $default = null;
    foreach ($this->urlContextProvider->getContexts() as $context)
    {
      foreach ($urls as $url)
      {
        if ($url->context->equals($context))
        {
          $href = $this->urlGenerator->generate($url, [], null, UrlGeneratorInterface::ABSOLUTE_URL);
          if (null !== $href)
          {
            $alternates[] = ['hreflang' => str_replace('_', '-', $url->getLanguage()), 'url' => $href];
            $default ??= $href;
          }
        }
      }
    }
    if (null !== $default)
    {
      $alternates[] = ['hreflang' => 'x-default', 'url' => $default];
    }

    return $alternates;
  }

  /**
   * getJsonLdContext
   * The page for the JSON-LD providers: its context, its URL, whether it is the homepage, its canonical URL, the URL
   * of the homepage of its context and its object (loaded on first use).
   *
   * @return JsonLdContext
   */
  public function getJsonLdContext(): JsonLdContext
  {
    $urlParameter = $this->getUrlParameter();
    $context = $urlParameter?->getContext() ?? $this->urlContextProvider->getCurrentContext();

    return new JsonLdContext(
      $context,
      $urlParameter,
      null !== $urlParameter ? $this->indexedUrl($urlParameter) : null,
      null !== $urlParameter && '' === $urlParameter->getPath(),
      $this->getCanonical(),
      $this->urlGenerator->generateByPath('', $context, null, [], UrlGeneratorInterface::ABSOLUTE_URL),
      null !== $urlParameter ? fn (): ?object => $this->urlResolver->resolveObject($urlParameter) : null,
      $this->logger,
    );
  }

  /**
   * getJsonLd
   * The JSON-LD graph of the page (JsonLdCollector), encoded to be written as it is in a
   * <script type="application/ld+json">; null when no provider gives a node or when it cannot be encoded (logged).
   *
   * @return string|null
   */
  public function getJsonLd(): ?string
  {
    return $this->jsonLdCollector?->render($this->getJsonLdContext());
  }

  /**
   * {@inheritDoc}
   */
  public function reset(): void
  {
    $this->urlParameter = null;
    $this->overrides = [];
  }

  /**
   * indexedUrl
   *
   * @param UrlParameterInterface<T> $urlParameter
   *
   * @return IndexedUrl|null
   */
  private function indexedUrl(UrlParameterInterface $urlParameter): ?IndexedUrl
  {
    return $this->urlIndex->findById($urlParameter->getId(), $urlParameter->getContext());
  }

  /**
   * openGraphLocale
   * The language as og:locale ("language_TERRITORY"), null when it is not in this format (no territory is guessed).
   *
   * @param string|null $language
   *
   * @return string|null
   */
  private function openGraphLocale(?string $language): ?string
  {
    return null !== $language && 1 === preg_match('/^[a-z]{2,3}_[A-Z]{2}$/', $language) ? $language : null;
  }

  /**
   * stringOrNull
   *
   * @param mixed $value
   *
   * @return string|null
   */
  private function stringOrNull(mixed $value): ?string
  {
    return \is_string($value) && '' !== trim($value) ? $value : null;
  }
}

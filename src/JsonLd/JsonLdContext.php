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

use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Entity\Interfaces\UrlParameterInterface;
use Austral\SeoBundle\Index\IndexedUrl;
use Doctrine\ORM\NonUniqueResultException;
use Psr\Log\LoggerInterface;

/**
 * Austral Json Ld Context.
 *
 * The page whose JSON-LD is built (JsonLdProviderInterface): its URL context, its UrlParameter and its IndexedUrl
 * when it has one, whether it is the homepage, its absolute canonical URL, the absolute URL of the homepage of its
 * context, and its object (getObject(), loaded on first use only: the providers that do not need it cost no query).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class JsonLdContext
{
  /**
   * @var bool the object was asked for
   */
  private bool $objectLoaded = false;

  /**
   * @var object|null
   */
  private ?object $object = null;

  /**
   * JsonLdContext constructor
   *
   * @param UrlContext                                   $urlContext   Context of the page
   * @param UrlParameterInterface<covariant object>|null $urlParameter URL of the page, null for a page without URL
   * @param IndexedUrl|null                              $indexedUrl   The same URL in the index of the URLs
   * @param bool                                         $isHomepage   The page is the homepage of its context
   * @param string|null                                  $url          Absolute canonical URL of the page
   * @param string|null                                  $homepageUrl  Absolute URL of the homepage of the context
   * @param (\Closure(): ?object)|null                   $objectLoader Loads the object of the page
   * @param LoggerInterface|null                         $logger       Logs an object that cannot be loaded
   */
  public function __construct(
    public readonly UrlContext $urlContext,
    public readonly ?UrlParameterInterface $urlParameter = null,
    public readonly ?IndexedUrl $indexedUrl = null,
    public readonly bool $isHomepage = false,
    public readonly ?string $url = null,
    public readonly ?string $homepageUrl = null,
    private readonly ?\Closure $objectLoader = null,
    private readonly ?LoggerInterface $logger = null,
  ) {
  }

  /**
   * getKey
   * Key of the page: its context and its URL.
   *
   * @return string
   */
  public function getKey(): string
  {
    return $this->urlContext->getKey().'|'.($this->urlParameter?->getId() ?? $this->url ?? '');
  }

  /**
   * getObject
   * The object of the page (an entity with #[UrlParameterObject]), loaded on first use; null when the page has no
   * object or when it cannot be loaded (several objects for the URL: logged).
   *
   * @return object|null
   */
  public function getObject(): ?object
  {
    if (!$this->objectLoaded)
    {
      $this->objectLoaded = true;
      try
      {
        $this->object = null !== $this->objectLoader ? ($this->objectLoader)() : null;
      }
      catch (NonUniqueResultException $exception)
      {
        $this->logger?->error('The object of the page {url} cannot be loaded for its JSON-LD: {message}', [
          'url' => $this->url,
          'message' => $exception->getMessage(),
          'exception' => $exception,
        ]);
      }
    }

    return $this->object;
  }
}

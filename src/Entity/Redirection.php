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

namespace Austral\SeoBundle\Entity;

use Austral\EntityBundle\Entity\Entity;
use Austral\EntityBundle\Entity\Traits\EntityTimestampableTrait;
use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Entity\Interfaces\RedirectionInterface;
use Austral\SeoBundle\Entity\Interfaces\UrlParameterInterface;
use Austral\SeoBundle\Validator\UrlDestinationRules;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\Uuid;

/**
 * Austral Redirection Entity.
 *
 * Always in a context (domain + language): a redirection of a path of a domain never redirects the same path of
 * another domain. The index (domain_id, language, url_source, is_active) is declared on the entity of the
 * application (skeleton).
 *
 * @template T of object
 *
 * @extends Entity<T>
 *
 * @implements RedirectionInterface<T>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @abstract
 */
#[ORM\MappedSuperclass]
abstract class Redirection extends Entity implements RedirectionInterface
{
  use EntityTimestampableTrait;

  /**
   * @var string
   */
  #[ORM\Column(name: 'id', type: Types::STRING, length: 40)]
  #[ORM\Id]
  protected string $id;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'url_source', type: Types::STRING, length: 255, nullable: true)]
  protected ?string $urlSource = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'url_destination', type: Types::STRING, length: 255, nullable: true)]
  protected ?string $urlDestination = null;

  /**
   * @var int
   */
  #[ORM\Column(name: 'status_code', type: Types::INTEGER, nullable: false, options: ['default' => 301])]
  protected int $statusCode = self::STATUS_CODE_MOVED_PERMANENTLY;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'domain_id', type: Types::STRING, length: 40, nullable: true)]
  protected ?string $domainId = null;

  /**
   * @var string
   */
  #[ORM\Column(name: 'language', type: Types::STRING, length: 255, nullable: false)]
  protected string $language = '';

  /**
   * @var bool
   */
  #[ORM\Column(name: 'is_active', type: Types::BOOLEAN, nullable: false, options: ['default' => false])]
  protected bool $isActive = false;

  /**
   * @var bool
   */
  #[ORM\Column(name: 'is_auto_generate', type: Types::BOOLEAN, nullable: false, options: ['default' => false])]
  protected bool $isAutoGenerate = false;

  /**
   * @var UrlParameterInterface<T>|null
   */
  #[ORM\ManyToOne(targetEntity: UrlParameterInterface::class)]
  #[ORM\JoinColumn(name: 'url_parameter_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
  protected ?UrlParameterInterface $urlParameter = null;

  /**
   * Redirection constructor
   */
  public function __construct()
  {
    parent::__construct();
    $this->id = Uuid::uuid4()->toString();
  }

  /**
   * {@inheritDoc}
   */
  public function __toString()
  {
    return (string) $this->urlSource;
  }

  /**
   * {@inheritDoc}
   */
  public function getUrlSource(): ?string
  {
    return $this->urlSource;
  }

  /**
   * {@inheritDoc}
   */
  public function setUrlSource(?string $urlSource): self
  {
    $this->urlSource = null !== $urlSource ? trim($urlSource, '/') : null;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getUrlDestination(): ?string
  {
    return $this->urlDestination;
  }

  /**
   * {@inheritDoc}
   */
  public function setUrlDestination(?string $urlDestination): self
  {
    if (null !== $urlDestination && !UrlDestinationRules::hasScheme($urlDestination))
    {
      // An internal path without its "/" around it, its query and its fragment kept as given ("/search?q=shoes")
      $pathLength = strcspn($urlDestination, '?#');
      $urlDestination = str_starts_with($urlDestination, '//') ? null : trim(substr($urlDestination, 0, $pathLength), '/').substr($urlDestination, $pathLength);
    }
    // Neither a path of the site nor an absolute http / https URL: refused (validator AllowedDomain in the forms)
    if (null !== $urlDestination && !UrlDestinationRules::isInternalPath($urlDestination) && null === UrlDestinationRules::externalHost($urlDestination))
    {
      $urlDestination = null;
    }
    $this->urlDestination = $urlDestination;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getStatusCode(): int
  {
    return $this->statusCode;
  }

  /**
   * {@inheritDoc}
   */
  public function setStatusCode(int $statusCode): self
  {
    $this->statusCode = $statusCode;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getDomainId(): ?string
  {
    return $this->domainId;
  }

  /**
   * {@inheritDoc}
   */
  public function setDomainId(?string $domainId): self
  {
    $this->domainId = $domainId;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getLanguage(): string
  {
    return $this->language;
  }

  /**
   * {@inheritDoc}
   */
  public function setLanguage(string $language): self
  {
    $this->language = $language;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getContext(): UrlContext
  {
    return new UrlContext($this->domainId, $this->language);
  }

  /**
   * {@inheritDoc}
   */
  public function getIsActive(): bool
  {
    return $this->isActive;
  }

  /**
   * {@inheritDoc}
   */
  public function setIsActive(bool $isActive): self
  {
    $this->isActive = $isActive;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getIsAutoGenerate(): bool
  {
    return $this->isAutoGenerate;
  }

  /**
   * {@inheritDoc}
   */
  public function setIsAutoGenerate(bool $isAutoGenerate): self
  {
    $this->isAutoGenerate = $isAutoGenerate;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getUrlParameter(): ?UrlParameterInterface
  {
    return $this->urlParameter;
  }

  /**
   * {@inheritDoc}
   */
  public function setUrlParameter(?UrlParameterInterface $urlParameter): self
  {
    $this->urlParameter = $urlParameter;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function isExternal(): bool
  {
    return null !== $this->urlDestination && null !== UrlDestinationRules::externalHost($this->urlDestination);
  }
}

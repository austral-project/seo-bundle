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

use Austral\Contracts\Translate\TranslateMasterInterface;
use Austral\EntityBundle\Entity\Entity;
use Austral\EntityBundle\Entity\Traits\EntityTimestampableTrait;
use Austral\EntityTranslateBundle\Entity\Traits\EntityTranslateChildTrait;
use Austral\SeoBundle\Entity\Interfaces\JsonLdMappingInterface;
use Austral\SeoBundle\Entity\Interfaces\JsonLdMappingTranslateInterface;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\Uuid;

/**
 * Austral Json Ld Mapping Translate.
 *
 * The fixed texts of a mapping in one language, kept as JSON by path of property.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends Entity<object>
 */
#[ORM\MappedSuperclass]
abstract class JsonLdMappingTranslate extends Entity implements JsonLdMappingTranslateInterface
{
  /** @use EntityTranslateChildTrait<object> */
  use EntityTranslateChildTrait;
  use EntityTimestampableTrait;

  /**
   * @var string
   */
  #[ORM\Column(name: 'id', type: Types::STRING, length: 40)]
  #[ORM\Id]
  protected string $id;

  /**
   * @var TranslateMasterInterface<object>
   */
  #[ORM\ManyToOne(targetEntity: JsonLdMappingInterface::class, inversedBy: 'translates', cascade: ['persist'])]
  #[ORM\JoinColumn(name: 'master_id', referencedColumnName: 'id')]
  protected TranslateMasterInterface $master;

  /**
   * @var array<array-key, mixed>
   */
  #[ORM\Column(name: 'texts', type: Types::JSON)]
  protected array $texts = [];

  /**
   * JsonLdMappingTranslate constructor
   */
  public function __construct()
  {
    parent::__construct();
    $this->id = Uuid::uuid4()->toString();
  }

  /**
   * {@inheritDoc}
   */
  public function __toString(): string
  {
    return $this->id;
  }

  /**
   * {@inheritDoc}
   */
  public function getTexts(): array
  {
    $texts = [];
    foreach ($this->texts as $path => $text)
    {
      if (\is_string($path) && \is_string($text) && '' !== $text)
      {
        $texts[$path] = $text;
      }
    }

    return $texts;
  }

  /**
   * {@inheritDoc}
   */
  public function setTexts(array $texts): static
  {
    $this->texts = [];
    foreach ($texts as $path => $text)
    {
      if (\is_string($path) && \is_string($text) && '' !== $text)
      {
        $this->texts[$path] = $text;
      }
    }

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getText(string $path): ?string
  {
    return $this->getTexts()[$path] ?? null;
  }

  /**
   * {@inheritDoc}
   */
  public function setText(string $path, ?string $text): static
  {
    $texts = $this->getTexts();
    if (null === $text || '' === $text)
    {
      unset($texts[$path]);
    }
    else
    {
      $texts[$path] = $text;
    }
    $this->texts = $texts;

    return $this;
  }
}

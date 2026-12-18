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

namespace Austral\SeoBundle\Tests\Fixtures\Entity;

use Austral\Contracts\Translate\TranslateChildInterface;
use Austral\Contracts\Translate\TranslateMasterInterface;
use Austral\EntityBundle\Entity\Entity;
use Austral\SeoBundle\Attribute\UrlParameterObject;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\Uuid;

/**
 * Translated product of the tests, its translations saved (relation "translates"): a URL by language of its
 * translations, its object loaded with its translations (UrlResolver::resolveObject()).
 *
 * @extends Entity<object>
 *
 * @implements TranslateMasterInterface<object>
 */
#[ORM\Table(name: 'test_product')]
#[ORM\Entity]
#[UrlParameterObject(methodGenerateLastPath: 'getTitle', methodUrlName: 'getTitle')]
class Product extends Entity implements TranslateMasterInterface, \Stringable
{
  /**
   * @var string
   */
  #[ORM\Id]
  #[ORM\Column(type: Types::STRING, length: 40)]
  protected string $id;

  /**
   * @var Collection<int, ProductTranslate>
   */
  #[ORM\OneToMany(targetEntity: ProductTranslate::class, mappedBy: 'master', cascade: ['persist', 'remove'])]
  protected Collection $translates;

  /**
   * @var string|null
   */
  protected ?string $languageCurrent = null;

  /**
   * Product constructor
   */
  public function __construct()
  {
    parent::__construct();
    $this->id = Uuid::uuid4()->toString();
    $this->translates = new ArrayCollection();
  }

  /**
   * {@inheritDoc}
   */
  public function __toString(): string
  {
    return $this->getTitle();
  }

  /**
   * {@inheritDoc}
   */
  public function getId(): string
  {
    return $this->id;
  }

  /**
   * getTitle
   * The title of the current translation.
   *
   * @return string
   */
  public function getTitle(): string
  {
    $translate = $this->getTranslateCurrent();

    return $translate instanceof ProductTranslate ? $translate->title : '';
  }

  /**
   * {@inheritDoc}
   */
  public function createNewTranslateByLanguage(): TranslateChildInterface
  {
    $translate = new ProductTranslate('', $this->languageCurrent);
    $this->addTranslateByLanguage($translate);

    return $translate;
  }

  /**
   * {@inheritDoc}
   */
  public function getTranslateClassname(): string
  {
    return ProductTranslate::class;
  }

  /**
   * {@inheritDoc}
   */
  public function __get(string $name)
  {
    return null;
  }

  /**
   * {@inheritDoc}
   */
  public function __set(string $name, mixed $value)
  {
  }

  /**
   * {@inheritDoc}
   */
  public function addTranslates(TranslateChildInterface $translate): self
  {
    return $this->addTranslateByLanguage($translate);
  }

  /**
   * {@inheritDoc}
   */
  public function removeTranslates(TranslateChildInterface $translate): self
  {
    if ($translate instanceof ProductTranslate)
    {
      $this->translates->removeElement($translate);
    }

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getTranslates(): Collection
  {
    /** @var Collection<int, TranslateChildInterface<object>> $translates */
    $translates = $this->translates;

    return $translates;
  }

  /**
   * {@inheritDoc}
   */
  public function removeAllTranslates(): self
  {
    $this->translates->clear();

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getLanguages(): array
  {
    return array_keys($this->getTranslatesByLanguage());
  }

  /**
   * {@inheritDoc}
   */
  public function getLanguageCurrent(): ?string
  {
    return $this->languageCurrent;
  }

  /**
   * {@inheritDoc}
   */
  public function setCurrentLanguage(?string $value): self
  {
    $this->languageCurrent = $value;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getTranslateValueByKey(TranslateChildInterface $translate, string $fieldKey): mixed
  {
    return null;
  }

  /**
   * {@inheritDoc}
   */
  public function setTranslateValueByKey(TranslateChildInterface $translate, string $fieldKey, mixed $value = null): self
  {
    return $this;
  }

  /**
   * {@inheritDoc}
   *
   * @return array<string, ProductTranslate>
   */
  public function getTranslatesByLanguage(): array
  {
    $translates = [];
    foreach ($this->translates as $translate)
    {
      $translates[(string) $translate->getLanguage()] = $translate;
    }

    return $translates;
  }

  /**
   * {@inheritDoc}
   */
  public function getTranslateReferent(): ?ProductTranslate
  {
    $first = $this->translates->first();

    return $first instanceof ProductTranslate ? $first : null;
  }

  /**
   * {@inheritDoc}
   */
  public function getTranslateByLanguage(string $langue): ?ProductTranslate
  {
    return $this->getTranslatesByLanguage()[$langue] ?? null;
  }

  /**
   * {@inheritDoc}
   */
  public function getTranslateCurrent(): ?ProductTranslate
  {
    return $this->getTranslateByLanguage($this->languageCurrent ?? '') ?? $this->getTranslateReferent();
  }

  /**
   * {@inheritDoc}
   */
  public function addTranslateByLanguage(TranslateChildInterface $child): self
  {
    if ($child instanceof ProductTranslate && !$this->translates->contains($child))
    {
      $this->translates->add($child);
      $child->setMaster($this);
    }

    return $this;
  }
}

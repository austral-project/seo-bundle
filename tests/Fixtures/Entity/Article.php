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
use Austral\SeoBundle\Tests\Fixtures\Translate\ArticleTranslate;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\Uuid;

/**
 * Translated article of the tests: a URL by language of its translations (kept in memory only), the files of its
 * translations follow its URL (FileAccessVoter).
 *
 * @extends Entity<object>
 *
 * @implements TranslateMasterInterface<object>
 */
#[ORM\Table(name: 'test_article')]
#[ORM\Entity]
#[UrlParameterObject(methodGenerateLastPath: 'getTitle', methodUrlName: 'getTitle')]
class Article extends Entity implements TranslateMasterInterface, \Stringable
{
  /**
   * @var string
   */
  #[ORM\Id]
  #[ORM\Column(type: Types::STRING, length: 40)]
  protected string $id;

  /**
   * @var array<string, ArticleTranslate>
   */
  protected array $translatesByLanguage = [];

  /**
   * @var string|null
   */
  protected ?string $languageCurrent = null;

  /**
   * Article constructor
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
   * The title of the current translation.
   *
   * @return string
   */
  public function getTitle(): string
  {
    return $this->getTranslateCurrent()->title ?? '';
  }

  /**
   * {@inheritDoc}
   */
  public function createNewTranslateByLanguage(): TranslateChildInterface
  {
    return new ArticleTranslate();
  }

  /**
   * {@inheritDoc}
   */
  public function getTranslateClassname(): string
  {
    return ArticleTranslate::class;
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
    unset($this->translatesByLanguage[(string) $translate->getLanguage()]);

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getTranslates(): Collection
  {
    /** @var ArrayCollection<int, TranslateChildInterface<object>> $translates */
    $translates = new ArrayCollection(array_values($this->translatesByLanguage));

    return $translates;
  }

  /**
   * {@inheritDoc}
   */
  public function removeAllTranslates(): self
  {
    $this->translatesByLanguage = [];

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getLanguages(): array
  {
    return array_keys($this->translatesByLanguage);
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
   */
  public function getTranslatesByLanguage(): array
  {
    return $this->translatesByLanguage;
  }

  /**
   * {@inheritDoc}
   */
  public function getTranslateReferent(): ?ArticleTranslate
  {
    return $this->translatesByLanguage[array_key_first($this->translatesByLanguage) ?? ''] ?? null;
  }

  /**
   * {@inheritDoc}
   */
  public function getTranslateByLanguage(string $langue): ?TranslateChildInterface
  {
    return $this->translatesByLanguage[$langue] ?? null;
  }

  /**
   * {@inheritDoc}
   */
  public function getTranslateCurrent(): ?ArticleTranslate
  {
    return $this->translatesByLanguage[$this->languageCurrent ?? ''] ?? $this->getTranslateReferent();
  }

  /**
   * {@inheritDoc}
   */
  public function addTranslateByLanguage(TranslateChildInterface $child): self
  {
    if ($child instanceof ArticleTranslate)
    {
      $this->translatesByLanguage[(string) $child->getLanguage()] = $child;
      $child->setMaster($this);
    }

    return $this;
  }
}

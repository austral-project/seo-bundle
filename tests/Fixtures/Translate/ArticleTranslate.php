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

namespace Austral\SeoBundle\Tests\Fixtures\Translate;

use Austral\Contracts\File\FileInterface;
use Austral\Contracts\Translate\TranslateChildInterface;
use Austral\Contracts\Translate\TranslateMasterInterface;
use Austral\EntityBundle\Entity\Entity;
use Austral\EntityFileBundle\Entity\Traits\EntityFileTrait;
use Ramsey\Uuid\Uuid;

/**
 * Translation of an article of the tests (in memory, without table): it holds the files, its master the URL.
 *
 * @extends Entity<object>
 *
 * @implements TranslateChildInterface<object>
 * @implements FileInterface<object>
 */
final class ArticleTranslate extends Entity implements TranslateChildInterface, FileInterface
{
  /** @use EntityFileTrait<object> */
  use EntityFileTrait;

  /**
   * @var string
   */
  public string $title = '';

  /**
   * @var TranslateMasterInterface<object>|null
   */
  private ?TranslateMasterInterface $master = null;

  /**
   * @var string|null
   */
  private ?string $language = null;

  /**
   * ArticleTranslate constructor
   *
   * @param string      $title
   * @param string|null $language
   */
  public function __construct(string $title = '', ?string $language = null)
  {
    parent::__construct();
    $this->id = Uuid::uuid4()->toString();
    $this->title = $title;
    $this->language = $language;
  }

  /**
   * {@inheritDoc}
   */
  public function setMaster(TranslateMasterInterface $master): self
  {
    $this->master = $master;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getMaster(): TranslateMasterInterface
  {
    if (null === $this->master)
    {
      throw new \LogicException('A translation without master.');
    }

    return $this->master;
  }

  /**
   * {@inheritDoc}
   */
  public function getLanguage(): ?string
  {
    return $this->language;
  }

  /**
   * {@inheritDoc}
   */
  public function setLanguage(?string $language): self
  {
    $this->language = $language;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function setIsReferent(bool $isReferent): self
  {
    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getIsReferent(): bool
  {
    return false;
  }
}

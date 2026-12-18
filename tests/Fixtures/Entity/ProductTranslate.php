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
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\Uuid;

/**
 * Translation of a product of the tests, saved in its table (relation "translates" of its master, field "language").
 *
 * @extends Entity<object>
 *
 * @implements TranslateChildInterface<object>
 */
#[ORM\Table(name: 'test_product_translate')]
#[ORM\Entity]
class ProductTranslate extends Entity implements TranslateChildInterface
{
  /**
   * @var string
   */
  #[ORM\Id]
  #[ORM\Column(type: Types::STRING, length: 40)]
  protected string $id;

  /**
   * @var string
   */
  #[ORM\Column(type: Types::STRING, length: 255)]
  public string $title = '';

  /**
   * @var string|null
   */
  #[ORM\Column(type: Types::STRING, length: 8, nullable: true)]
  protected ?string $language = null;

  /**
   * @var Product|null
   */
  #[ORM\ManyToOne(targetEntity: Product::class, inversedBy: 'translates')]
  #[ORM\JoinColumn(name: 'master_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
  protected ?Product $master = null;

  /**
   * ProductTranslate constructor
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
  public function __toString(): string
  {
    return $this->title;
  }

  /**
   * {@inheritDoc}
   */
  public function getId(): string
  {
    return $this->id;
  }

  /**
   * {@inheritDoc}
   */
  public function setMaster(TranslateMasterInterface $master): self
  {
    if (!$master instanceof Product)
    {
      throw new \LogicException('The master of a translation of a product is a product.');
    }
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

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

use Austral\EntityBundle\Entity\Entity;
use Austral\SeoBundle\Attribute\JsonLd;
use Austral\SeoBundle\Attribute\UrlParameterObject;
use Austral\SeoBundle\Entity\Interfaces\TreePageInterface;
use Austral\SeoBundle\Entity\Traits\TreePageParentTrait;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\Uuid;

/**
 * News of the tests: its own route and key of internal link, its name by __toString(). Its parent page is given by
 * another bundle (TreePageParentTrait, TreePageParentEvent): without listener, a URL without parent page. Its JSON-LD
 * by default is written by the developer (#[JsonLd]).
 *
 * @extends Entity<object>
 *
 * @implements TreePageInterface<object>
 */
#[ORM\Table(name: 'test_news')]
#[ORM\Entity]
#[UrlParameterObject(keyForObjectLink: 'Actuality', route: 'test_news')]
#[JsonLd('NewsArticle', ['headline' => '%object.title%', 'author' => 'The newsroom'])]
class News extends Entity implements TreePageInterface, \Stringable
{
  /** @use TreePageParentTrait<object> */
  use TreePageParentTrait;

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
  protected string $title = '';

  /**
   * News constructor
   *
   * @param string $title
   */
  public function __construct(string $title = '')
  {
    parent::__construct();
    $this->id = Uuid::uuid4()->toString();
    $this->title = $title;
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
}

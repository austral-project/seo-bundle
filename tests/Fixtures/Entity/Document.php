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

use Austral\Contracts\File\FileInterface;
use Austral\EntityBundle\Entity\Entity;
use Austral\EntityFileBundle\Entity\Traits\EntityFileTrait;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\Uuid;

/**
 * Document of the tests: an entity with a file and without URL (a block of a page, for example).
 *
 * @extends Entity<object>
 *
 * @implements FileInterface<object>
 */
#[ORM\Table(name: 'test_document')]
#[ORM\Entity]
class Document extends Entity implements FileInterface, \Stringable
{
  /** @use EntityFileTrait<object> */
  use EntityFileTrait;

  /**
   * @var string
   */
  #[ORM\Id]
  #[ORM\Column(type: Types::STRING, length: 40)]
  protected string $id;

  /**
   * Document constructor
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
  public function getId(): string
  {
    return $this->id;
  }
}

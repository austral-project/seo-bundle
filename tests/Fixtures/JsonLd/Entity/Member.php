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

namespace Austral\SeoBundle\Tests\Fixtures\JsonLd\Entity;

use Austral\EntityBundle\Entity\Entity;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\Uuid;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * An account of the site (a user of Symfony): a relation to it is never read by the JSON-LD.
 *
 * @extends Entity<object>
 */
#[ORM\Table(name: 'test_json_ld_member')]
#[ORM\Entity]
class Member extends Entity implements UserInterface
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
  #[ORM\Column(name: 'display_name', type: Types::STRING, length: 255)]
  protected string $displayName;

  /**
   * Member constructor
   *
   * @param string $displayName
   */
  public function __construct(string $displayName = '')
  {
    parent::__construct();
    $this->id = Uuid::uuid4()->toString();
    $this->displayName = $displayName;
  }

  /**
   * {@inheritDoc}
   */
  public function getId(): string
  {
    return $this->id;
  }

  /**
   * @return string
   */
  public function getDisplayName(): string
  {
    return $this->displayName;
  }

  /**
   * {@inheritDoc}
   */
  public function getRoles(): array
  {
    return ['ROLE_USER'];
  }

  /**
   * {@inheritDoc}
   */
  public function eraseCredentials(): void
  {
  }

  /**
   * {@inheritDoc}
   */
  public function getUserIdentifier(): string
  {
    return $this->id;
  }
}

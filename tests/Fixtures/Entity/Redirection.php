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

use Austral\SeoBundle\Entity\Redirection as BaseRedirection;
use Austral\SeoBundle\Repository\RedirectionRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * The Redirection of the tests (the skeleton of the application).
 *
 * @extends BaseRedirection<object>
 */
#[ORM\Table(name: 'austral_seo_redirection')]
#[ORM\Index(name: 'austral_seo_redirection_source', columns: ['domain_id', 'language', 'url_source', 'is_active'])]
#[ORM\Entity(repositoryClass: RedirectionRepository::class)]
#[ORM\HasLifecycleCallbacks]
class Redirection extends BaseRedirection
{
  /**
   * Redirection constructor
   */
  public function __construct()
  {
    parent::__construct();
  }
}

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

use Austral\SeoBundle\Entity\Password as BasePassword;
use Doctrine\ORM\Mapping as ORM;

/**
 * The Password of the tests (the skeleton of the application).
 *
 * @extends BasePassword<object>
 */
#[ORM\Table(name: 'austral_seo_password')]
#[ORM\Entity]
#[ORM\HasLifecycleCallbacks]
class Password extends BasePassword
{
  /**
   * Password constructor
   */
  public function __construct()
  {
    parent::__construct();
  }
}

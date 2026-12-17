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

use Austral\SeoBundle\Entity\UrlParameter as BaseUrlParameter;
use Austral\SeoBundle\Repository\UrlParameterRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * The UrlParameter of the tests (the skeleton of the application).
 *
 * @extends BaseUrlParameter<object>
 */
#[ORM\Table(name: 'austral_seo_url_parameter')]
#[ORM\UniqueConstraint(name: 'austral_seo_url_parameter_object', columns: ['domain_id', 'language', 'object_class', 'object_id'])]
#[ORM\UniqueConstraint(name: 'austral_seo_url_parameter_path', columns: ['domain_id', 'language', 'path'])]
#[ORM\Entity(repositoryClass: UrlParameterRepository::class)]
#[ORM\HasLifecycleCallbacks]
class UrlParameter extends BaseUrlParameter
{
  /**
   * UrlParameter constructor
   */
  public function __construct()
  {
    parent::__construct();
  }
}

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

use Austral\SeoBundle\Entity\JsonLdMappingTranslate as BaseJsonLdMappingTranslate;
use Austral\SeoBundle\Repository\JsonLdMappingTranslateRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * The JsonLdMappingTranslate of the tests (the skeleton of the application): the fixed texts of a language.
 */
#[ORM\Table(name: 'austral_seo_json_ld_mapping_translate')]
#[ORM\Entity(repositoryClass: JsonLdMappingTranslateRepository::class)]
#[ORM\HasLifecycleCallbacks]
class JsonLdMappingTranslate extends BaseJsonLdMappingTranslate
{
}

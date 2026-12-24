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

namespace Austral\SeoBundle\Repository;

use Austral\EntityBundle\Repository\EntityRepository;
use Austral\SeoBundle\Entity\Interfaces\JsonLdMappingObjectInterface;

/**
 * Austral Json Ld Mapping Object Repository.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends EntityRepository<JsonLdMappingObjectInterface>
 */
class JsonLdMappingObjectRepository extends EntityRepository
{
}

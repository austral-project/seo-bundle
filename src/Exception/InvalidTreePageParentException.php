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

namespace Austral\SeoBundle\Exception;

/**
 * Austral Invalid Tree Page Parent Exception.
 *
 * The parent of an object is refused by the provider of the URL contexts (an object of every domain under an
 * object of a single domain): its URLs are not generated.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class InvalidTreePageParentException extends \LogicException
{
}

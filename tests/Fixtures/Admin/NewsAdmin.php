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

namespace Austral\SeoBundle\Tests\Fixtures\Admin;

use Austral\AdminBundle\Admin\Admin;

/**
 * Admin of the test module "news": a second class of objects with a URL, after seo in the navigation, whose plural name
 * is translated by the test application (pages.names.news.plural).
 */
final class NewsAdmin extends Admin
{
}

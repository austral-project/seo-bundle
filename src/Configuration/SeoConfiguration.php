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

namespace Austral\SeoBundle\Configuration;

use Austral\ToolsBundle\Configuration\BaseConfiguration;

/**
 * Austral Seo Configuration.
 *
 * The configuration austral_seo, read by keys: get('redirection.auto'), get('nb_characters.ref_title')...
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @final
 */
class SeoConfiguration extends BaseConfiguration
{
  /**
   * @var string|null
   */
  protected ?string $prefix = 'seo';

  /**
   * @var int|null
   */
  protected ?int $niveauMax = null;
}

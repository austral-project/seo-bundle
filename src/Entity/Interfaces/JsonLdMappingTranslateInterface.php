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

namespace Austral\SeoBundle\Entity\Interfaces;

use Austral\Contracts\Translate\TranslateChildInterface;

/**
 * Austral Json Ld Mapping Translate Interface.
 *
 * The fixed texts of a mapping in one language, by path of property ("description", "mainEntity.name"); each text can
 * hold variables, written %name%.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends TranslateChildInterface<object>
 */
interface JsonLdMappingTranslateInterface extends TranslateChildInterface
{
  /**
   * getTexts
   *
   * @return array<string, string> by path of property
   */
  public function getTexts(): array;

  /**
   * setTexts
   *
   * @param array<array-key, mixed> $texts the values that are not a string or are empty are left out
   *
   * @return $this
   */
  public function setTexts(array $texts): static;

  /**
   * getText
   *
   * @param string $path
   *
   * @return string|null
   */
  public function getText(string $path): ?string;

  /**
   * setText
   *
   * @param string      $path
   * @param string|null $text null or "" removes it
   *
   * @return $this
   */
  public function setText(string $path, ?string $text): static;
}

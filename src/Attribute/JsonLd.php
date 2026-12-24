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

namespace Austral\SeoBundle\Attribute;

/**
 * Austral Json Ld.
 *
 * The JSON-LD of the pages of an entity by default, written by the developer (one attribute by type):
 *
 *   #[JsonLd('Article', ['headline' => '%object.name%', 'image' => '%object.image%'])]
 *   #[JsonLd('FAQPage', ['mainEntity' => '%object.questions%', 'mainEntity.name' => '%item.question%', 'mainEntity.acceptedAnswer.text' => '%item.answer%'])]
 *   class News { ... }
 *
 * - type: the key of a type of the catalog ("article"), its schema.org type ("Article") or one of its sub-types
 *   ("NewsArticle");
 * - values: a template by property (a variable "%…%", a text with variables, a fixed value), "<list>.<sub-property>"
 *   for the sub-properties of a list; the properties left out keep the default of the type;
 * - enabled: false to remove the type of a parent class.
 * The module "Structured data" of the admin shows it as the default mapping of the class, and a mapping saved there
 * replaces it. The same rules apply: the variables are the ones of VariableCatalog, a type disabled in the
 * configuration is ignored. Read on the class and its parents (the class first).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::IS_REPEATABLE)]
final class JsonLd
{
  /**
   * JsonLd constructor
   *
   * @param string                $type
   * @param array<string, string> $values  Template by property
   * @param bool                  $enabled
   */
  public function __construct(
    public string $type,
    public array $values = [],
    public bool $enabled = true,
  ) {
  }
}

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

namespace Austral\SeoBundle\JsonLd\Mapping;

use Austral\SeoBundle\JsonLd\Catalog\JsonLdProperty;
use Austral\SeoBundle\JsonLd\Variable\TemplateParser;

/**
 * Austral Property Value.
 *
 * The value of a property in a mapping (MappingRow): its source, the name of its variable (source Variable; the
 * collection of a list), its text (source Text: a free text in the language of the page, or a fixed value) and, for a
 * list, the values of its sub-properties by name. Saved as JSON in the mapping (toArray()): a free text is saved in
 * the translation of its language (JsonLdMappingTranslate), a fixed value that is not a text (URL, date, number,
 * boolean, images, a type chosen in a closed list: JsonLdProperty::isTranslated() false) is saved in the mapping
 * itself ("value"), the same in every language.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class PropertyValue
{
  /**
   * PropertyValue constructor
   *
   * @param ValueSource                  $source
   * @param string|null                  $variable Name of the variable, without "%"
   * @param string|null                  $text     Template of the text, or the fixed value
   * @param array<string, PropertyValue> $children Values of the sub-properties of a list
   * @param bool                         $fixed    The text is a fixed value kept in the mapping, not translated
   */
  public function __construct(
    public ValueSource $source,
    public ?string $variable = null,
    public ?string $text = null,
    public array $children = [],
    public bool $fixed = false,
  ) {
  }

  /**
   * fromTemplate
   * The value of a template of #[JsonLd] or of the default of a property: a single variable "%…%" is the source
   * Variable, another text the source Text, an empty template the source Empty.
   *
   * @param string|null    $template
   * @param TemplateParser $templateParser
   *
   * @return self
   */
  public static function fromTemplate(?string $template, TemplateParser $templateParser): self
  {
    if (null === $template || '' === trim($template))
    {
      return new self(ValueSource::Empty);
    }
    $variable = $templateParser->singleVariable($template);

    return null !== $variable ? new self(ValueSource::Variable, $variable) : new self(ValueSource::Text, text: $template);
  }

  /**
   * defaultOf
   * The default value of a property: automatic for an automatic property, its default template otherwise.
   *
   * @param JsonLdProperty $property
   * @param TemplateParser $templateParser
   *
   * @return self
   */
  public static function defaultOf(JsonLdProperty $property, TemplateParser $templateParser): self
  {
    return $property->automatic ? new self(ValueSource::Automatic) : self::fromTemplate($property->default, $templateParser);
  }

  /**
   * withFixedValues
   * This value with its text, and the texts of its sub-properties, marked as fixed values when their property is not
   * translated (JsonLdProperty::isTranslated()): a template of #[JsonLd] copied as a mapping keeps its URL, date or
   * number in the mapping, not in a translation.
   *
   * @param JsonLdProperty $property
   *
   * @return self
   */
  public function withFixedValues(JsonLdProperty $property): self
  {
    $children = [];
    foreach ($this->children as $name => $child)
    {
      $childProperty = $property->getChild($name);
      $children[$name] = null !== $childProperty ? $child->withFixedValues($childProperty) : $child;
    }

    return new self($this->source, $this->variable, $this->text, $children, null !== $this->text && !$property->isTranslated());
  }

  /**
   * fromArray
   * The value saved in a mapping (toArray()), with its text and the texts of its sub-properties: its fixed value
   * ("value", not translated) when it has one, else the text of its path in the translation.
   *
   * @param array<array-key, mixed> $value
   * @param array<string, string>   $texts Texts of the mapping by path ("description", "mainEntity.name")
   * @param string                  $path  Path of the property
   *
   * @return self
   */
  public static function fromArray(array $value, array $texts, string $path): self
  {
    $source = ValueSource::tryFrom(\is_string($value['source'] ?? null) ? $value['source'] : '') ?? ValueSource::Empty;
    $children = [];
    foreach (\is_array($value['items'] ?? null) ? $value['items'] : [] as $name => $child)
    {
      if (\is_string($name) && \is_array($child))
      {
        $children[$name] = self::fromArray($child, $texts, "{$path}.{$name}");
      }
    }

    $fixed = \is_string($value['value'] ?? null) && '' !== $value['value'] ? $value['value'] : null;

    return new self(
      $source,
      \is_string($value['variable'] ?? null) && '' !== $value['variable'] ? $value['variable'] : null,
      $fixed ?? $texts[$path] ?? null,
      $children,
      null !== $fixed,
    );
  }

  /**
   * toArray
   * The value saved in a mapping: its fixed value when it is not translated, never a translated text.
   *
   * @return array{source: string, variable?: string, value?: string, items?: array<string, array<string, mixed>>}
   */
  public function toArray(): array
  {
    $value = ['source' => $this->source->value];
    if (null !== $this->variable)
    {
      $value['variable'] = $this->variable;
    }
    if ($this->fixed && null !== $this->text)
    {
      $value['value'] = $this->text;
    }
    if ([] !== $this->children)
    {
      $value['items'] = array_map(static fn (PropertyValue $child): array => $child->toArray(), $this->children);
    }

    return $value;
  }
}

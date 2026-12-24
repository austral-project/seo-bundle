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

namespace Austral\SeoBundle\JsonLd\Catalog;

/**
 * Austral Json Ld Property.
 *
 * A property of a JSON-LD type (JsonLdTypeInterface::getProperties()), declared with a named constructor:
 *
 *   JsonLdProperty::text('headline', required: true, default: '%page.title%'),
 *   JsonLdProperty::image('image', default: '%page.image%'),
 *   JsonLdProperty::date('datePublished'),
 *   JsonLdProperty::organization('publisher', default: '%site.name%'),
 *   JsonLdProperty::automatic('itemListElement', PropertyType::List, required: true),
 *   JsonLdProperty::nodeType('itemReviewed.@type', ['Product', 'Recipe'], default: 'Product'),
 *   JsonLdProperty::textList('recipeIngredient'),
 *   JsonLdProperty::imageList('image', required: true, default: '%page.image%'),
 *   JsonLdProperty::list('mainEntity', 'Question', [
 *     JsonLdProperty::text('name', required: true),
 *     JsonLdProperty::text('acceptedAnswer.text', required: true),
 *   ], required: true, nestedTypes: ['acceptedAnswer' => 'Answer']),
 *
 * - type: the variables it accepts and the value written (PropertyType);
 * - required: Google needs it; the admin refuses the source "empty" and the preview shows it when its value is empty;
 * - automatic: the bundle builds it (JsonLdTypeInterface::automaticValue()), the source "automatic" is proposed;
 * - default: the template used when a mapping leaves the property unset (a variable "%…%", a text or a fixed value);
 *   a type does not know the class of the page, so its defaults only use the variables "%page.…%" and "%site.…%";
 * - a property "a.b" (not a list) is the property "b" of the nested node "a", typed by
 *   JsonLdTypeInterface::getNestedTypes(); "a.@type" (nodeType(), a closed list of schema.org types: choices) chooses
 *   the type of the node "a", any other value is not written;
 * - list: each object of a collection (variable of type Collection, or the list of the page) gives a node of type
 *   itemType, from the sub-properties (children), resolved on the object of the item (%item.…%); a sub-property
 *   "a.b" writes {"a": {"@type": nestedTypes["a"], "b": ...}};
 * - textList, imageList: a list of simple values (PropertyType::TextList, ImageList): a variable of text (cut by line)
 *   or of image, a text (one value by line), or a collection whose objects each give one value (the sub-property
 *   ITEM_VALUE, resolved on the object of the item);
 * - isTranslated(): only the free texts are translated (JsonLdMappingTranslate); the fixed values of the other types
 *   (URL, date, number, boolean, a type chosen in a closed list) are kept in the mapping, the same in every language.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class JsonLdProperty
{
  /**
   * Name of the sub-property of a list of simple values (textList(), imageList()): the value of each object of a
   * collection.
   */
  public const string ITEM_VALUE = 'value';

  /**
   * JsonLdProperty constructor
   *
   * @param string                $name        Name of the property in schema.org ("a.b" for a sub-property of a list)
   * @param PropertyType          $type
   * @param bool                  $required
   * @param bool                  $automatic   Built by the bundle (source "automatic")
   * @param string|null           $default     Template used when the mapping leaves the property unset
   * @param string|null           $itemType    schema.org type of the items of a list
   * @param list<JsonLdProperty>  $children    Sub-properties of the items of a list
   * @param array<string, string> $nestedTypes schema.org types of the nested nodes of the items ("a" of "a.b")
   * @param list<string>          $choices     The only values allowed (a fixed value chosen in a list), none: free
   */
  public function __construct(
    public string $name,
    public PropertyType $type,
    public bool $required = false,
    public bool $automatic = false,
    public ?string $default = null,
    public ?string $itemType = null,
    public array $children = [],
    public array $nestedTypes = [],
    public array $choices = [],
  ) {
  }

  /**
   * text
   *
   * @param string      $name
   * @param bool        $required
   * @param string|null $default
   *
   * @return self
   */
  public static function text(string $name, bool $required = false, ?string $default = null): self
  {
    return new self($name, PropertyType::Text, $required, default: $default);
  }

  /**
   * url
   *
   * @param string      $name
   * @param bool        $required
   * @param string|null $default
   *
   * @return self
   */
  public static function url(string $name, bool $required = false, ?string $default = null): self
  {
    return new self($name, PropertyType::Url, $required, default: $default);
  }

  /**
   * image
   *
   * @param string      $name
   * @param bool        $required
   * @param string|null $default
   *
   * @return self
   */
  public static function image(string $name, bool $required = false, ?string $default = null): self
  {
    return new self($name, PropertyType::Image, $required, default: $default);
  }

  /**
   * date
   *
   * @param string      $name
   * @param bool        $required
   * @param string|null $default
   *
   * @return self
   */
  public static function date(string $name, bool $required = false, ?string $default = null): self
  {
    return new self($name, PropertyType::Date, $required, default: $default);
  }

  /**
   * number
   *
   * @param string      $name
   * @param bool        $required
   * @param string|null $default
   *
   * @return self
   */
  public static function number(string $name, bool $required = false, ?string $default = null): self
  {
    return new self($name, PropertyType::Number, $required, default: $default);
  }

  /**
   * boolean
   *
   * @param string      $name
   * @param bool        $required
   * @param string|null $default
   *
   * @return self
   */
  public static function boolean(string $name, bool $required = false, ?string $default = null): self
  {
    return new self($name, PropertyType::Boolean, $required, default: $default);
  }

  /**
   * person
   * A person written {"@type": "Person", "name": <the text>}.
   *
   * @param string      $name
   * @param bool        $required
   * @param string|null $default
   *
   * @return self
   */
  public static function person(string $name, bool $required = false, ?string $default = null): self
  {
    return new self($name, PropertyType::Person, $required, default: $default);
  }

  /**
   * organization
   * An organization written {"@type": "Organization", "name": <the text>}.
   *
   * @param string      $name
   * @param bool        $required
   * @param string|null $default
   *
   * @return self
   */
  public static function organization(string $name, bool $required = false, ?string $default = null): self
  {
    return new self($name, PropertyType::Organization, $required, default: $default);
  }

  /**
   * urlList
   * A list of absolute URLs (sameAs).
   *
   * @param string      $name
   * @param bool        $required
   * @param string|null $default
   *
   * @return self
   */
  public static function urlList(string $name, bool $required = false, ?string $default = null): self
  {
    return new self($name, PropertyType::UrlList, $required, default: $default);
  }

  /**
   * list
   * A list of nodes of type itemType, one by object of a collection.
   *
   * @param string                $name
   * @param string                $itemType
   * @param list<JsonLdProperty>  $children
   * @param bool                  $required
   * @param array<string, string> $nestedTypes
   *
   * @return self
   */
  public static function list(string $name, string $itemType, array $children, bool $required = false, array $nestedTypes = []): self
  {
    return new self($name, PropertyType::List, $required, itemType: $itemType, children: $children, nestedTypes: $nestedTypes);
  }

  /**
   * textList
   * A list of texts (recipeIngredient): a text variable cut by line, a text with one value by line, or a collection
   * (one text by object, the sub-property ITEM_VALUE).
   *
   * @param string      $name
   * @param bool        $required
   * @param string|null $default
   *
   * @return self
   */
  public static function textList(string $name, bool $required = false, ?string $default = null): self
  {
    return new self($name, PropertyType::TextList, $required, default: $default, children: [self::text(self::ITEM_VALUE)]);
  }

  /**
   * imageList
   * A list of images (absolute URLs): an image variable, URLs one by line, or a collection (one image by object, the
   * sub-property ITEM_VALUE).
   *
   * @param string      $name
   * @param bool        $required
   * @param string|null $default
   *
   * @return self
   */
  public static function imageList(string $name, bool $required = false, ?string $default = null): self
  {
    return new self($name, PropertyType::ImageList, $required, default: $default, children: [self::image(self::ITEM_VALUE)]);
  }

  /**
   * nodeType
   * The schema.org type of a nested node ("itemReviewed.@type"), chosen in a closed list (a fixed value, never a
   * variable); a value out of the list is not written (the type of getNestedTypes() is kept).
   *
   * @param string       $name
   * @param list<string> $choices The schema.org types allowed
   * @param string|null  $default One of the choices
   *
   * @return self
   */
  public static function nodeType(string $name, array $choices, ?string $default = null): self
  {
    return new self($name, PropertyType::Text, default: $default, choices: $choices);
  }

  /**
   * automatic
   * A property built by the bundle (JsonLdTypeInterface::automaticValue()), automatic by default.
   *
   * @param string       $name
   * @param PropertyType $type
   * @param bool         $required
   *
   * @return self
   */
  public static function automatic(string $name, PropertyType $type, bool $required = false): self
  {
    return new self($name, $type, $required, true);
  }

  /**
   * isList
   *
   * @return bool
   */
  public function isList(): bool
  {
    return PropertyType::List === $this->type;
  }

  /**
   * hasItems
   * Whether the property can be built from a collection, an object of the collection by item: a list of nodes (list())
   * or a list of simple values (textList(), imageList()); its sub-properties are resolved on the item.
   *
   * @return bool
   */
  public function hasItems(): bool
  {
    return [] !== $this->children;
  }

  /**
   * isTranslated
   * Whether the fixed value of the property is a text translated by language (a free text with variables); the
   * other fixed values (URL, date, number, boolean, images, a value chosen in a closed list) are kept in the mapping.
   *
   * @return bool
   */
  public function isTranslated(): bool
  {
    return $this->type->allowsText() && !$this->hasChoices();
  }

  /**
   * hasChoices
   * Whether the value is chosen in a closed list (nodeType()).
   *
   * @return bool
   */
  public function hasChoices(): bool
  {
    return [] !== $this->choices;
  }

  /**
   * label
   * Translation key of the property (domain austral): json_ld.properties.<name>, "." replaced by "_" and "@" removed
   * ("itemReviewed.@type" gives json_ld.properties.itemReviewed_type).
   *
   * @return string
   */
  public function label(): string
  {
    return 'json_ld.properties.'.str_replace(['.', '@'], ['_', ''], $this->name);
  }

  /**
   * getChild
   *
   * @param string $name
   *
   * @return JsonLdProperty|null
   */
  public function getChild(string $name): ?JsonLdProperty
  {
    foreach ($this->children as $child)
    {
      if ($child->name === $name)
      {
        return $child;
      }
    }

    return null;
  }
}

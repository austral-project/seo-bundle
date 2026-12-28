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

use Austral\SeoBundle\JsonLd\Mapping\ListSource;
use Austral\SeoBundle\JsonLd\Variable\VariableType;

/**
 * Austral Property Type.
 *
 * The type of a property of a JSON-LD type (JsonLdProperty): the variables it accepts (accepts()), whether it takes a
 * free text with variables (allowsText(): text, person, organization, list of texts; the other types take a variable
 * or a fixed value) and the value written in the JSON-LD (normalize()):
 * - Text: a string;
 * - Url, Image: an absolute http(s) URL;
 * - Date: ISO 8601 (a \DateTimeInterface, or a fixed value that PHP reads as a date);
 * - Number: an integer or a finite float (INF and NAN cannot be written in JSON);
 * - Boolean;
 * - Person, Organization: {"@type": "Person"|"Organization", "name": <the text>};
 * - UrlList: a list of absolute http(s) URLs (sameAs);
 * - TextList: a list of texts (recipeIngredient): a text cut by line (a line, a <br>, the end of a paragraph or of an
 *   item of a list of HTML), or the values of a collection (JsonLdProperty::textList());
 * - ImageList: a list of absolute http(s) URLs of images (the photos of a VacationRental): an image, URLs one by
 *   line, or the images of a collection (JsonLdProperty::imageList());
 * - List: a list of nodes built from a collection (JsonLdProperty::list(), its sub-properties).
 * The lists keep ListSource::MAX_LIMIT values at most.
 * An empty value (null, "", []) is null: the property is not written. isValidFixedValue() checks a fixed value typed in
 * the admin (an absolute URL, an absolute date, a number, a boolean).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
enum PropertyType: string
{
  case Text = 'text';
  case Url = 'url';
  case Image = 'image';
  case Date = 'date';
  case Number = 'number';
  case Boolean = 'boolean';
  case Person = 'person';
  case Organization = 'organization';
  case UrlList = 'url_list';
  case TextList = 'text_list';
  case ImageList = 'image_list';
  case List = 'list';

  /**
   * acceptedVariableTypes
   * The types of the variables a property of this type accepts.
   *
   * @return list<VariableType>
   */
  public function acceptedVariableTypes(): array
  {
    return match ($this)
    {
      self::Text => [VariableType::Text, VariableType::Url, VariableType::Number],
      self::Url => [VariableType::Url, VariableType::Image],
      self::Image => [VariableType::Image],
      self::Date => [VariableType::Date],
      self::Number => [VariableType::Number],
      self::Boolean => [VariableType::Boolean],
      self::Person, self::Organization => [VariableType::Text],
      self::UrlList => [VariableType::UrlList, VariableType::Url],
      self::TextList => [VariableType::Text, VariableType::Collection],
      self::ImageList => [VariableType::Image, VariableType::Collection],
      self::List => [VariableType::Collection],
    };
  }

  /**
   * accepts
   * Whether a property of this type accepts a variable of a type.
   *
   * @param VariableType $variableType
   *
   * @return bool
   */
  public function accepts(VariableType $variableType): bool
  {
    return \in_array($variableType, $this->acceptedVariableTypes(), true);
  }

  /**
   * allowsText
   * Whether a property of this type takes a free text with variables (%…%); the other types take a variable or a
   * fixed value.
   *
   * @return bool
   */
  public function allowsText(): bool
  {
    return \in_array($this, [self::Text, self::Person, self::Organization, self::TextList], true);
  }

  /**
   * isValueList
   * Whether a property of this type is a list of simple values (texts, images), not a list of nodes.
   *
   * @return bool
   */
  public function isValueList(): bool
  {
    return \in_array($this, [self::TextList, self::ImageList], true);
  }

  /**
   * isValidFixedValue
   * Whether a fixed value typed in the admin is valid for a property of this type that takes no free text: an absolute
   * http(s) URL (Url, Image, UrlList; one by line for ImageList), an absolute date in ISO 8601 ("2026-12-23",
   * "2026-12-23T18:00:00+01:00"; a relative date such as "tomorrow" is refused), a finite number, a boolean ("true",
   * "false", "1", "0"). An empty value is valid (the property keeps no value); the types with a free text accept every
   * text.
   *
   * @param string $value
   *
   * @return bool
   */
  public function isValidFixedValue(string $value): bool
  {
    $value = trim($value);
    if ('' === $value || $this->allowsText())
    {
      return true;
    }

    return match ($this)
    {
      self::Url, self::Image, self::UrlList => null !== $this->url($value),
      self::ImageList => [] === array_filter($this->lines($value), fn (string $line): bool => '' !== trim($line) && null === $this->url($line)),
      self::Date => 1 === preg_match('/^\d{4}-\d{2}-\d{2}([T ]\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:?\d{2})?)?$/', $value) && null !== $this->date($value),
      self::Number => null !== $this->number($value),
      self::Boolean => null !== filter_var($value, \FILTER_VALIDATE_BOOL, \FILTER_NULL_ON_FAILURE),
      default => false,
    };
  }

  /**
   * normalize
   * The value written in the JSON-LD for a value resolved (variable) or fixed; null when it is empty or invalid.
   *
   * @param mixed $value
   *
   * @return mixed
   */
  public function normalize(mixed $value): mixed
  {
    if (null === $value || '' === $value || [] === $value)
    {
      return null;
    }

    return match ($this)
    {
      self::Text => $this->text($value),
      self::Url, self::Image => $this->url($value),
      self::Date => $this->date($value),
      self::Number => $this->number($value),
      self::Boolean => \is_bool($value) ? $value : (\is_scalar($value) ? filter_var($value, \FILTER_VALIDATE_BOOL, \FILTER_NULL_ON_FAILURE) : null),
      self::Person, self::Organization => null !== ($name = $this->text($value)) ? ['@type' => self::Person === $this ? 'Person' : 'Organization', 'name' => $name] : null,
      self::UrlList => $this->urlList($value),
      self::TextList => $this->valueList($value, $this->text(...)),
      self::ImageList => $this->valueList($value, $this->url(...)),
      self::List => \is_array($value) && array_is_list($value) ? $value : null,
    };
  }

  /**
   * text
   * A text without HTML, its entities decoded and its white spaces reduced; null when it is empty.
   *
   * @param mixed $value
   *
   * @return string|null
   */
  private function text(mixed $value): ?string
  {
    if ($value instanceof \Stringable)
    {
      $value = (string) $value;
    }
    if (!\is_scalar($value) || \is_bool($value))
    {
      return null;
    }
    // The end of a block is a white space: two paragraphs must not become a single word
    $html = (string) preg_replace('~</(?:p|div|li|h[1-6]|dt|dd|td|th|tr|blockquote|pre)>|<br\b~i', ' $0', (string) $value);
    $text = html_entity_decode(strip_tags($html), \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
    $text = trim((string) preg_replace('/\s+/u', ' ', $text));

    return '' !== $text ? $text : null;
  }

  /**
   * url
   * An absolute http(s) URL, null otherwise.
   *
   * @param mixed $value
   *
   * @return string|null
   */
  private function url(mixed $value): ?string
  {
    if (!\is_string($value))
    {
      return null;
    }
    $url = trim($value);
    if ('' === $url || 0 !== preg_match('/[\s\x00-\x1F\x7F]/u', $url))
    {
      return null;
    }
    $scheme = parse_url($url, \PHP_URL_SCHEME);
    $host = parse_url($url, \PHP_URL_HOST);

    return \is_string($scheme) && \in_array(strtolower($scheme), ['http', 'https'], true) && \is_string($host) && '' !== $host ? $url : null;
  }

  /**
   * date
   * A date in ISO 8601: a \DateTimeInterface, or a string PHP reads as a date.
   *
   * @param mixed $value
   *
   * @return string|null
   */
  private function date(mixed $value): ?string
  {
    if ($value instanceof \DateTimeInterface)
    {
      return $value->format(\DATE_ATOM);
    }
    if (!\is_string($value) || '' === trim($value))
    {
      return null;
    }
    try
    {
      return new \DateTimeImmutable(trim($value))->format(\DATE_ATOM);
    }
    catch (\Exception)
    {
      return null;
    }
  }

  /**
   * number
   * An integer or a finite float, null otherwise ("1e999" gives INF, refused: JSON cannot write it).
   *
   * @param mixed $value
   *
   * @return int|float|null
   */
  private function number(mixed $value): int|float|null
  {
    if (\is_int($value))
    {
      return $value;
    }
    if (\is_float($value))
    {
      return is_finite($value) ? $value : null;
    }
    $number = \is_string($value) ? trim($value) : '';
    if (!is_numeric($number))
    {
      return null;
    }
    if (1 === preg_match('/^-?\d+$/', $number) && \is_int($number + 0))
    {
      return (int) $number;
    }
    $float = (float) $number;

    return is_finite($float) ? $float : null;
  }

  /**
   * urlList
   * The valid absolute URLs of a list (or of a single URL), without duplicates.
   *
   * @param mixed $value
   *
   * @return list<string>|null
   */
  private function urlList(mixed $value): ?array
  {
    $urls = [];
    foreach (is_iterable($value) ? $value : [$value] as $one)
    {
      $url = $this->url($one);
      if (null !== $url && !\in_array($url, $urls, true))
      {
        $urls[] = $url;
      }
    }

    return [] !== $urls ? $urls : null;
  }

  /**
   * valueList
   * The values of a list of texts or of images: each value of a list (the values of a collection), or each line of a
   * text; the empty and invalid values left out, ListSource::MAX_LIMIT values at most; null when none is left.
   *
   * @param mixed                    $value
   * @param \Closure(mixed): ?string $normalize Normalizes one value (text(), url())
   *
   * @return list<string>|null
   */
  private function valueList(mixed $value, \Closure $normalize): ?array
  {
    $values = [];
    foreach (is_iterable($value) ? $value : $this->lines($value) as $one)
    {
      foreach (is_iterable($one) ? $one : [$one] as $item)
      {
        $item = $normalize(\is_string($item) ? trim($item) : $item);
        if (null !== $item && !\in_array($item, $values, true))
        {
          $values[] = $item;
        }
      }
      if (\count($values) >= ListSource::MAX_LIMIT)
      {
        break;
      }
    }

    return [] !== $values ? \array_slice($values, 0, ListSource::MAX_LIMIT) : null;
  }

  /**
   * lines
   * The lines of a text: cut on the line breaks, the <br>, the ends of the paragraphs, of the items of a list and of
   * the titles of HTML (a list written in an editor).
   *
   * @param mixed $value
   *
   * @return list<string>
   */
  private function lines(mixed $value): array
  {
    if ($value instanceof \Stringable)
    {
      $value = (string) $value;
    }
    if (!\is_string($value))
    {
      return [];
    }
    $value = (string) preg_replace('#<\s*(br\b[^>]*|/\s*(p|li|div|h[1-6])\s*)>#i', "\n", $value);

    return preg_split('/\R/u', $value) ?: [];
  }
}

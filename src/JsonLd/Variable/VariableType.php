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

namespace Austral\SeoBundle\JsonLd\Variable;

/**
 * Austral Variable Type.
 *
 * The type of the value of a variable (VariableCatalog): the select of a property only proposes the variables of a
 * type it accepts (PropertyType::accepts()).
 * - Text: a string (HTML removed, white spaces reduced);
 * - Url: an absolute URL;
 * - Image: the absolute URL of an image (a field of entity-file whose files are images);
 * - Date: a date (\DateTimeInterface), written in ISO 8601;
 * - Number: an integer or a float;
 * - Boolean;
 * - UrlList: a list of absolute URLs (sameAs);
 * - Collection: a collection of objects (source of a list: FAQ, steps, items...).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
enum VariableType: string
{
  case Text = 'text';
  case Url = 'url';
  case Image = 'image';
  case Date = 'date';
  case Number = 'number';
  case Boolean = 'boolean';
  case UrlList = 'url_list';
  case Collection = 'collection';
}

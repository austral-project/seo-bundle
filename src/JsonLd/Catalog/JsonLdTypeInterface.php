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

use Austral\SeoBundle\JsonLd\Mapping\BuildContext;

/**
 * Austral Json Ld Type Interface.
 *
 * A type of the catalog of the JSON-LD (schema.org) proposed in the admin: its key, its schema.org type and its
 * sub-types (chosen by option on a mapping: Article, NewsArticle, BlogPosting), its group, its properties
 * (JsonLdProperty) and the values of its automatic properties. Extend AbstractJsonLdType.
 *
 * Every type is a service with the tag austral_seo.json_ld_type (JsonLdTypeRegistry); a bundle adds its own types the
 * same way:
 *
 *   Acme\EventBundle\Bridge\Seo\EventJsonLdType:
 *     tags:
 *       - { name: austral_seo.json_ld_type }
 *
 * A type is disabled by its key in the configuration (austral_seo.json_ld.types: { <key>: false }): it disappears
 * from the selects, the mappings saved with it are kept but ignored.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
interface JsonLdTypeInterface
{
  /**
   * Tag of the types.
   */
  public const string TAG = 'austral_seo.json_ld_type';

  /**
   * getKey
   * Key of the type, snake_case, unique (configuration json_ld.types, mappings): "article", "faq_page".
   *
   * @return string
   */
  public function getKey(): string;

  /**
   * getSchemaType
   * The schema.org type written in "@type": "Article".
   *
   * @return string
   */
  public function getSchemaType(): string;

  /**
   * getSubTypes
   * The schema.org sub-types a mapping can choose instead of the type ("NewsArticle", "BlogPosting"), none by default.
   *
   * @return list<string>
   */
  public function getSubTypes(): array;

  /**
   * getGroup
   *
   * @return JsonLdTypeGroup
   */
  public function getGroup(): JsonLdTypeGroup;

  /**
   * getLabel
   * Translation key of the type (domain austral).
   *
   * @return string
   */
  public function getLabel(): string;

  /**
   * getProperties
   * The properties of the type, in their order.
   *
   * @return list<JsonLdProperty>
   */
  public function getProperties(): array;

  /**
   * getProperty
   *
   * @param string $name
   *
   * @return JsonLdProperty|null
   */
  public function getProperty(string $name): ?JsonLdProperty;

  /**
   * getNestedTypes
   * The schema.org types of the nested nodes of the properties "a.b" of the type, by path of the node:
   * ["offers" => "Offer", "offers.shippingDetails" => "OfferShippingDetails"]; a node without type is written
   * without "@type". A property "a.@type" (a text) replaces the type of the node "a" ("itemReviewed.@type").
   *
   * @return array<string, string>
   */
  public function getNestedTypes(): array;

  /**
   * getAdditionalTypes
   * The other schema.org types of the node, written with its type ("@type": ["MathSolver", "LearningResource"]), none
   * by default.
   *
   * @return list<string>
   */
  public function getAdditionalTypes(): array;

  /**
   * getIdFragment
   * Fragment of the "@id" of the nodes of the type, after the URL of the page (or of the homepage): "#article".
   *
   * @return string
   */
  public function getIdFragment(): string;

  /**
   * isSiteWide
   * Whether the node describes the site (WebSite, Organization): its "@id" is built on the URL of the homepage, so
   * the same node of two pages has the same "@id".
   *
   * @return bool
   */
  public function isSiteWide(): bool;

  /**
   * usesListSource
   * Whether a mapping of the type can set a source of list in the admin (class of objects, order, maximum), used
   * when the page gives no list (JsonLdItemList).
   *
   * @return bool
   */
  public function usesListSource(): bool;

  /**
   * automaticValue
   * The value of an automatic property for the page, null when there is none (the property is not written). Called
   * while the <head> of the page is rendered: must not throw.
   *
   * @param JsonLdProperty $property
   * @param BuildContext   $context
   *
   * @return mixed
   */
  public function automaticValue(JsonLdProperty $property, BuildContext $context): mixed;
}

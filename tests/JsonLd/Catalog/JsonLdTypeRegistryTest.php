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

namespace Austral\SeoBundle\Tests\JsonLd\Catalog;

use Austral\SeoBundle\Configuration\SeoConfiguration;
use Austral\SeoBundle\DependencyInjection\Configuration;
use Austral\SeoBundle\JsonLd\Catalog\AbstractJsonLdType;
use Austral\SeoBundle\JsonLd\Catalog\JsonLdProperty;
use Austral\SeoBundle\JsonLd\Catalog\JsonLdTypeGroup;
use Austral\SeoBundle\JsonLd\Catalog\JsonLdTypeInterface;
use Austral\SeoBundle\JsonLd\Catalog\JsonLdTypeRegistry;
use Austral\SeoBundle\JsonLd\Type\ArticleType;
use Austral\SeoBundle\JsonLd\Type\FaqPageType;
use Austral\SeoBundle\JsonLd\Type\WebSiteType;
use Austral\SeoBundle\Tests\Fixtures\JsonLdKit;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Processor;

/**
 * The catalog of the JSON-LD types: the services of the tag austral_seo.json_ld_type by group (Google, base, AI) then
 * in the order of the tag, a key used once only, a type disabled by its key in austral_seo.json_ld.types, a type found
 * by its key, its schema.org type or one of its sub-types (#[JsonLd]).
 */
#[CoversClass(JsonLdTypeRegistry::class)]
#[CoversClass(AbstractJsonLdType::class)]
#[CoversClass(JsonLdTypeGroup::class)]
final class JsonLdTypeRegistryTest extends TestCase
{
  /**
   * The 35 types of the catalog, all enabled by default, the groups in their order.
   */
  public function testTheCatalogHasItsTypesByGroup(): void
  {
    $registry = new JsonLdKit()->registry;

    self::assertCount(35, $registry->all());
    self::assertSame([
      'organization', 'breadcrumb_list', 'article', 'item_list', 'course', 'dataset', 'discussion_forum_posting', 'quiz',
      'employer_aggregate_rating', 'event', 'image_object', 'job_posting', 'local_business', 'math_solver', 'movie',
      'product', 'profile_page', 'qa_page', 'recipe', 'review', 'aggregate_rating', 'software_application',
      'vacation_rental', 'video_object',
      'website', 'web_page', 'person', 'service', 'place', 'offer', 'brand',
      'faq_page', 'how_to', 'claim_review', 'book',
    ], array_keys($registry->all()));

    $groups = $registry->byGroup();
    self::assertSame(['google', 'base', 'ai'], array_keys($groups));
    self::assertCount(24, $groups['google']);
    self::assertCount(7, $groups['base']);
    self::assertSame(['faq_page', 'how_to', 'claim_review', 'book'], array_map(static fn (JsonLdTypeInterface $type): string => $type->getKey(), $groups['ai']));
    self::assertSame('json_ld.groups.ai', JsonLdTypeGroup::Ai->label());
  }

  /**
   * A type is found by its key, its schema.org type or a sub-type (the sub-type is given with it); null otherwise.
   */
  public function testATypeIsFoundByItsKeyItsSchemaTypeOrASubType(): void
  {
    $registry = new JsonLdKit()->registry;

    self::assertInstanceOf(ArticleType::class, $registry->get('article'));
    self::assertTrue($registry->has('faq_page'));
    self::assertFalse($registry->has('FAQPage'), 'has() reads the keys only.');
    self::assertNull($registry->get('unknown'));

    self::assertSame(['article', null], self::resolved($registry->resolve('article')));
    self::assertSame(['article', null], self::resolved($registry->resolve('Article')));
    self::assertSame(['article', 'NewsArticle'], self::resolved($registry->resolve('NewsArticle')));
    self::assertSame(['faq_page', null], self::resolved($registry->resolve('FAQPage')));
    self::assertSame(['local_business', 'Restaurant'], self::resolved($registry->resolve('Restaurant')));
    self::assertNull($registry->resolve('Thing'));
  }

  /**
   * austral_seo.json_ld.types.<key>: false removes the type from the catalog (the select of the admin, the mappings
   * shown); the other types stay, a key that does not exist changes nothing.
   */
  public function testATypeIsDisabledByItsKeyInTheConfiguration(): void
  {
    $registry = new JsonLdKit(['json_ld' => ['types' => ['faq_page' => false, 'how_to' => true, 'unknown_type' => false]]])->registry;

    self::assertFalse($registry->has('faq_page'));
    self::assertNull($registry->get('faq_page'));
    self::assertNull($registry->resolve('FAQPage'), 'Nor by its schema.org type (#[JsonLd]).');
    self::assertTrue($registry->has('how_to'));
    self::assertCount(34, $registry->all());
    self::assertNotContains('faq_page', array_map(static fn (JsonLdTypeInterface $type): string => $type->getKey(), $registry->byGroup()['ai']));
  }

  /**
   * The configuration accepts booleans only under json_ld.types, every type enabled by default.
   */
  public function testTheConfigurationOfTheTypes(): void
  {
    $config = new Processor()->processConfiguration(new Configuration(), [[]]);
    self::assertSame(['types' => []], $config['json_ld']);

    $config = new Processor()->processConfiguration(new Configuration(), [['json_ld' => ['types' => ['faq_page' => false]]]]);
    self::assertSame(['types' => ['faq_page' => false]], $config['json_ld']);
  }

  /**
   * A type of another bundle (tag austral_seo.json_ld_type) is added to its group, in the order of the tag; it is
   * disabled by its key in the same way.
   */
  public function testATypeOfAnotherBundle(): void
  {
    $other = new class extends AbstractJsonLdType {
      public function getKey(): string
      {
        return 'agenda_event';
      }

      public function getSchemaType(): string
      {
        return 'Event';
      }

      public function getGroup(): JsonLdTypeGroup
      {
        return JsonLdTypeGroup::Base;
      }

      protected function properties(): array
      {
        return [JsonLdProperty::text('name', true, '%page.name%')];
      }
    };

    $registry = new JsonLdTypeRegistry([new FaqPageType(), $other, new WebSiteType()], $this->configuration([]));
    self::assertSame(['agenda_event', 'website', 'faq_page'], array_keys($registry->all()), 'By group, then in the order of the tag.');
    self::assertSame('json_ld.types.agenda_event', $other->getLabel());
    self::assertSame('#agenda-event', $other->getIdFragment());
    self::assertSame([], $other->getSubTypes());
    self::assertSame([], $other->getNestedTypes());
    self::assertFalse($other->isSiteWide());
    self::assertFalse($other->usesListSource());
    self::assertSame($other->getProperties(), $other->getProperties(), 'The properties are built once.');

    $registry = new JsonLdTypeRegistry([$other], $this->configuration(['json_ld' => ['types' => ['agenda_event' => false]]]));
    self::assertSame([], $registry->all());
  }

  /**
   * Two types with the same key: an error (the key is the one of the configuration and of the mappings saved).
   */
  public function testTwoTypesCannotHaveTheSameKey(): void
  {
    $registry = new JsonLdTypeRegistry([new ArticleType(), new ArticleType()], $this->configuration([]));

    $this->expectException(\LogicException::class);
    $this->expectExceptionMessage('Two JSON-LD types have the key "article"');
    $registry->all();
  }

  /**
   * The types are created by the container when the catalog is read the first time, not with the registry.
   */
  public function testTheTypesAreReadOnFirstUse(): void
  {
    $read = 0;
    $types = (static function () use (&$read): \Generator {
      ++$read;
      yield new ArticleType();
    })();
    $registry = new JsonLdTypeRegistry($types, $this->configuration([]));

    self::assertSame(0, $read);
    $registry->all();
    $registry->get('article');
    self::assertSame(1, $read);
  }

  /**
   * The key and the sub-type of a resolved type.
   *
   * @param array{JsonLdTypeInterface, string|null}|null $resolved
   *
   * @return array{string, string|null}|null
   */
  private static function resolved(?array $resolved): ?array
  {
    return null !== $resolved ? [$resolved[0]->getKey(), $resolved[1]] : null;
  }

  /**
   * @param array<string, mixed> $config Configuration of the bundle
   */
  private function configuration(array $config): SeoConfiguration
  {
    return new SeoConfiguration(new Processor()->processConfiguration(new Configuration(), [$config]));
  }
}

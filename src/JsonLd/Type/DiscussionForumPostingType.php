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

namespace Austral\SeoBundle\JsonLd\Type;

use Austral\SeoBundle\JsonLd\Catalog\AbstractJsonLdType;
use Austral\SeoBundle\JsonLd\Catalog\JsonLdProperty;
use Austral\SeoBundle\JsonLd\Catalog\JsonLdTypeGroup;

/**
 * Austral Discussion Forum Posting Type.
 *
 * DiscussionForumPosting (schema.org, rich result "Discussion forum" of Google): the first post of a thread of a
 * forum or of a social site, with its comments (a collection of the object). Google requires its author and its date
 * of publication, and its text, an image or a video.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class DiscussionForumPostingType extends AbstractJsonLdType
{
  /**
   * {@inheritDoc}
   */
  public function getKey(): string
  {
    return 'discussion_forum_posting';
  }

  /**
   * {@inheritDoc}
   */
  public function getSchemaType(): string
  {
    return 'DiscussionForumPosting';
  }

  /**
   * {@inheritDoc}
   */
  public function getGroup(): JsonLdTypeGroup
  {
    return JsonLdTypeGroup::Google;
  }

  /**
   * {@inheritDoc}
   */
  public function getNestedTypes(): array
  {
    return [
      'author' => 'Person',
    ];
  }

  /**
   * {@inheritDoc}
   */
  protected function properties(): array
  {
    return [
      JsonLdProperty::text('headline', default: '%page.title%'),
      JsonLdProperty::text('text'),
      JsonLdProperty::image('image'),
      JsonLdProperty::url('url', default: '%page.url%'),
      JsonLdProperty::person('author', required: true),
      JsonLdProperty::url('author.url'),
      JsonLdProperty::date('datePublished', required: true),
      JsonLdProperty::date('dateModified'),
      JsonLdProperty::url('isPartOf'),
      JsonLdProperty::list('comment', 'Comment', [
        JsonLdProperty::text('text', required: true),
        JsonLdProperty::person('author', required: true),
        JsonLdProperty::url('author.url'),
        JsonLdProperty::date('datePublished', required: true),
        JsonLdProperty::url('url'),
      ], nestedTypes: ['author' => 'Person']),
    ];
  }
}

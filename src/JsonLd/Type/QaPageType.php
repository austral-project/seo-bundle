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
 * Austral Qa Page Type.
 *
 * QAPage (schema.org, rich result "Q&A" of Google): a page of a question and its answers given by the users (a forum,
 * a site of support). Google requires the question (its name and its number of answers) and its accepted or
 * suggested answers (a collection of the object), each with its text.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class QaPageType extends AbstractJsonLdType
{
  /**
   * {@inheritDoc}
   */
  public function getKey(): string
  {
    return 'qa_page';
  }

  /**
   * {@inheritDoc}
   */
  public function getSchemaType(): string
  {
    return 'QAPage';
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
      'mainEntity' => 'Question',
      'mainEntity.acceptedAnswer' => 'Answer',
    ];
  }

  /**
   * {@inheritDoc}
   */
  protected function properties(): array
  {
    return [
      JsonLdProperty::text('mainEntity.name', required: true, default: '%page.name%'),
      JsonLdProperty::text('mainEntity.text'),
      JsonLdProperty::number('mainEntity.answerCount', required: true),
      JsonLdProperty::person('mainEntity.author'),
      JsonLdProperty::date('mainEntity.datePublished'),
      JsonLdProperty::text('mainEntity.acceptedAnswer.text'),
      JsonLdProperty::person('mainEntity.acceptedAnswer.author'),
      JsonLdProperty::date('mainEntity.acceptedAnswer.datePublished'),
      JsonLdProperty::url('mainEntity.acceptedAnswer.url'),
      JsonLdProperty::number('mainEntity.acceptedAnswer.upvoteCount'),
      JsonLdProperty::list('mainEntity.suggestedAnswer', 'Answer', [
        JsonLdProperty::text('text', required: true),
        JsonLdProperty::person('author'),
        JsonLdProperty::date('datePublished'),
        JsonLdProperty::url('url'),
        JsonLdProperty::number('upvoteCount'),
      ]),
    ];
  }
}

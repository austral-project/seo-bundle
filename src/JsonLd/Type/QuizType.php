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
 * Austral Quiz Type.
 *
 * Quiz (schema.org, rich result "Education Q&A" of Google, flashcards): a set of flashcards, a question and its answer
 * by object of a collection of the object; each question is a "Flashcard" by default.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class QuizType extends AbstractJsonLdType
{
  /**
   * {@inheritDoc}
   */
  public function getKey(): string
  {
    return 'quiz';
  }

  /**
   * {@inheritDoc}
   */
  public function getSchemaType(): string
  {
    return 'Quiz';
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
      'about' => 'Thing',
    ];
  }

  /**
   * {@inheritDoc}
   */
  protected function properties(): array
  {
    return [
      JsonLdProperty::text('name', default: '%page.name%'),
      JsonLdProperty::text('about.name'),
      JsonLdProperty::text('educationalLevel'),
      JsonLdProperty::list('hasPart', 'Question', [
        JsonLdProperty::text('eduQuestionType', required: true, default: 'Flashcard'),
        JsonLdProperty::text('text', required: true),
        JsonLdProperty::text('acceptedAnswer.text', required: true),
      ], required: true, nestedTypes: ['acceptedAnswer' => 'Answer']),
    ];
  }
}

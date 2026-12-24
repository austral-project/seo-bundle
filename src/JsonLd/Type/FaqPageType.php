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
 * Austral Faq Page Type.
 *
 * FAQPage (schema.org): a page of questions and answers, read by Bing and the AI engines (Google shows it only for a
 * few sites of authority). Its questions come from a collection of the object (or of the blocks of the page, with a
 * type given by content-block-bundle): a question (name) and its answer (acceptedAnswer.text) by object.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class FaqPageType extends AbstractJsonLdType
{
  /**
   * {@inheritDoc}
   */
  public function getKey(): string
  {
    return 'faq_page';
  }

  /**
   * {@inheritDoc}
   */
  public function getSchemaType(): string
  {
    return 'FAQPage';
  }

  /**
   * {@inheritDoc}
   */
  public function getGroup(): JsonLdTypeGroup
  {
    return JsonLdTypeGroup::Ai;
  }

  /**
   * {@inheritDoc}
   */
  protected function properties(): array
  {
    return [
      JsonLdProperty::list('mainEntity', 'Question', [
        JsonLdProperty::text('name', required: true),
        JsonLdProperty::text('acceptedAnswer.text', required: true),
      ], required: true, nestedTypes: ['acceptedAnswer' => 'Answer']),
    ];
  }
}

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
 * Austral Math Solver Type.
 *
 * MathSolver (schema.org, rich result "Math solver" of Google): a tool solving math problems, on its homepage. Google
 * requires its URL, the URL of its privacy policy (usageInfo) and its action: the URL of the solver with the
 * placeholder {math_expression_string} (potentialAction.target) and the fixed "mathExpression-input". The node is also
 * a LearningResource (getAdditionalTypes()), with its learningResourceType "Math solver", as Google types it.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class MathSolverType extends AbstractJsonLdType
{
  /**
   * {@inheritDoc}
   */
  public function getKey(): string
  {
    return 'math_solver';
  }

  /**
   * {@inheritDoc}
   */
  public function getSchemaType(): string
  {
    return 'MathSolver';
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
      'potentialAction' => 'SolveMathAction',
    ];
  }

  /**
   * {@inheritDoc}
   */
  public function getAdditionalTypes(): array
  {
    return ['LearningResource'];
  }

  /**
   * {@inheritDoc}
   */
  protected function properties(): array
  {
    return [
      JsonLdProperty::text('name', default: '%site.name%'),
      JsonLdProperty::url('url', required: true, default: '%page.url%'),
      JsonLdProperty::url('usageInfo', required: true),
      JsonLdProperty::text('inLanguage', default: '%page.language%'),
      JsonLdProperty::text('assesses'),
      JsonLdProperty::text('learningResourceType', required: true, default: 'Math solver'),
      JsonLdProperty::text('potentialAction.target', required: true),
      JsonLdProperty::text('potentialAction.mathExpression-input', required: true, default: 'required name=math_expression_string'),
      JsonLdProperty::text('potentialAction.eduQuestionType'),
    ];
  }
}

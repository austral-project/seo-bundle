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

namespace Austral\SeoBundle\Bridge\Admin\Filter;

use Austral\Contracts\Enum\PublicationStatus;
use Austral\FilterBundle\Criteria\Criterion;
use Austral\FilterBundle\Criteria\Operator;
use Austral\FilterBundle\Filter\ChoiceFilter;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Austral Url Status Filter.
 *
 * Filter of the lists of the objects with a URL on the status of their URLs: the objects with a URL in one of the
 * statuses chosen. The objects have no association to their URLs: the option "object_ids" gives the identifiers of
 * the objects with a URL in these statuses (one query), the criterion is "id IN (...)".
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class UrlStatusFilter extends ChoiceFilter
{
  /**
   * {@inheritDoc}
   */
  protected function configureOptions(OptionsResolver $resolver): void
  {
    parent::configureOptions($resolver);
    $choices = [];
    foreach (PublicationStatus::cases() as $status)
    {
      $choices["choices.status.{$status->value}"] = $status->value;
    }
    $resolver->setDefault('choices', $choices)
      ->setDefault('label', 'fields.urlStatus.entitled')
      ->setDefault('property_path', 'id')
      ->setRequired('object_ids')
      ->setAllowedTypes('object_ids', \Closure::class);
  }

  /**
   * {@inheritDoc}
   */
  public function criteria(mixed $value): array
  {
    $statuses = [];
    foreach ((array) $value as $one)
    {
      $status = \is_string($one) ? PublicationStatus::tryFrom($one) : ($one instanceof PublicationStatus ? $one : null);
      if (null !== $status)
      {
        $statuses[] = $status;
      }
    }
    $ids = [] !== $statuses ? ($this->options['object_ids'])($statuses) : [];

    // No object: an identifier that does not exist
    return [new Criterion($this->getPropertyPath(), Operator::IN, [] !== $ids ? array_values($ids) : [''])];
  }
}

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

use Austral\FilterBundle\Criteria\Criterion;
use Austral\FilterBundle\Criteria\Operator;
use Austral\FilterBundle\Filter\ChoiceFilter;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Austral Json Ld Object Filter.
 *
 * Filter of the list of the module "Structured data" on one page (an object, all its languages and URLs): the mappings
 * that apply to it, in every domain: the mappings of the site, of every page of its class, of the pages chosen that
 * include it and of each of its URLs (one language). The choices are the objects by their value "<class>#<identifier>"
 * (JsonLdMappingFields::objectChoices()). These mappings are not found by a column of the mapping: the option
 * "mapping_ids" gives their identifiers (JsonLdMappingEntityManager::selectForPage(): one query), the criterion is
 * "id IN (...)", as UrlStatusFilter.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class JsonLdObjectFilter extends ChoiceFilter
{
  /**
   * {@inheritDoc}
   */
  protected function configureOptions(OptionsResolver $resolver): void
  {
    parent::configureOptions($resolver);
    $resolver->setDefault('label', 'fields.jsonLdObject.entitled')
      ->setDefault('property_path', 'id')
      ->setDefault('translate_choices', false)
      ->setRequired('mapping_ids')
      ->setAllowedTypes('mapping_ids', \Closure::class);
  }

  /**
   * {@inheritDoc}
   */
  public function criteria(mixed $value): array
  {
    $ids = \is_string($value) ? ($this->options['mapping_ids'])($value) : [];

    // No mapping: an identifier that does not exist
    return [new Criterion($this->getPropertyPath(), Operator::IN, \is_array($ids) && [] !== $ids ? array_values($ids) : [''])];
  }
}

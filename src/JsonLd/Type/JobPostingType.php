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
 * Austral Job Posting Type.
 *
 * JobPosting (schema.org, rich result "Job posting" of Google): a job offer. Google requires its title, its
 * description, its date of publication, the hiring organization (the organization of the site by default) and its
 * place (unless the job is remote: jobLocationType "TELECOMMUTE" with applicantLocationRequirements).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class JobPostingType extends AbstractJsonLdType
{
  /**
   * {@inheritDoc}
   */
  public function getKey(): string
  {
    return 'job_posting';
  }

  /**
   * {@inheritDoc}
   */
  public function getSchemaType(): string
  {
    return 'JobPosting';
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
      'hiringOrganization' => 'Organization',
      'jobLocation' => 'Place',
      'jobLocation.address' => 'PostalAddress',
      'applicantLocationRequirements' => 'Country',
      'baseSalary' => 'MonetaryAmount',
      'baseSalary.value' => 'QuantitativeValue',
      'identifier' => 'PropertyValue',
    ];
  }

  /**
   * {@inheritDoc}
   */
  protected function properties(): array
  {
    return [
      JsonLdProperty::text('title', required: true, default: '%page.name%'),
      JsonLdProperty::text('description', required: true, default: '%page.description%'),
      JsonLdProperty::date('datePosted', required: true),
      JsonLdProperty::date('validThrough'),
      JsonLdProperty::organization('hiringOrganization', required: true, default: '%site.name%'),
      JsonLdProperty::url('hiringOrganization.sameAs', default: '%site.url%'),
      JsonLdProperty::image('hiringOrganization.logo', default: '%site.logo%'),
      ...$this->postalAddress('jobLocation.address'),
      JsonLdProperty::text('jobLocationType'),
      JsonLdProperty::text('applicantLocationRequirements.name'),
      JsonLdProperty::text('employmentType'),
      JsonLdProperty::text('baseSalary.currency'),
      JsonLdProperty::number('baseSalary.value.value'),
      JsonLdProperty::number('baseSalary.value.minValue'),
      JsonLdProperty::number('baseSalary.value.maxValue'),
      JsonLdProperty::text('baseSalary.value.unitText'),
      JsonLdProperty::text('identifier.name'),
      JsonLdProperty::text('identifier.value'),
      JsonLdProperty::boolean('directApply'),
    ];
  }
}

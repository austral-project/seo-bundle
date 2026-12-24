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

namespace Austral\SeoBundle\Bridge\Admin;

use Austral\AdminBundle\Module\ModuleAction;
use Austral\FormBundle\Field\TemplateField;
use Austral\FormBundle\Layout\Fieldset;
use Austral\FormBundle\Mapper\FormMapper;
use Austral\SeoBundle\Entity\Interfaces\UrlParameterInterface;
use Austral\SeoBundle\JsonLd\Catalog\JsonLdTypeRegistry;
use Austral\SeoBundle\JsonLd\Mapping\MappingResolver;

/**
 * Austral Json Ld Object Link.
 *
 * The structured data of an object in its form (FormListener): nothing is set there, only one fieldset "Structured
 * data" in the column on the right, once for the object (not in the fieldset "SEO" of each URL), with the number of
 * types enabled for the object, after the priorities (the attributes #[JsonLd], the mappings of the site, of every
 * page of its class, of the pages chosen that include it and of each of its URLs, in the domain of each URL: the types
 * enabled on at least one of its URLs; MappingResolver::resolveObjectPage(): one query, the one of a page), and a
 * button "Manage the structured data" to the list of the module "Structured data" filtered on the object (the mappings
 * that apply to it, JsonLdMappingAdmin::objectListUrl()), whose action "create" opens a form with its type of page and
 * this page chosen. Shown only when the user is granted the list of the module (the module disabled: nothing).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class JsonLdObjectLink
{
  /**
   * Template of the button and of the number of types.
   */
  public const string TEMPLATE = '@AustralSeo/admin/json-ld-object-link/json-ld-object-link.html.twig';

  /**
   * Name of the fieldset of the structured data in the form of an object (column on the right).
   */
  public const string FIELDSET = 'jsonLd';

  /**
   * JsonLdObjectLink constructor
   *
   * @param JsonLdModuleLocator $jsonLdModuleLocator Module of the mappings and its rights
   * @param MappingResolver     $mappingResolver     Types enabled for the object
   * @param JsonLdTypeRegistry  $typeRegistry
   */
  public function __construct(
    private readonly JsonLdModuleLocator $jsonLdModuleLocator,
    private readonly MappingResolver $mappingResolver,
    private readonly JsonLdTypeRegistry $typeRegistry,
  ) {
  }

  /**
   * configure
   * Adds the fieldset "Structured data" (the number of types and the button) to the column on the right of the form
   * of an object.
   *
   * @param FormMapper                          $mapper        The form of the object
   * @param string                              $objectClass
   * @param string                              $objectId
   * @param list<UrlParameterInterface<object>> $urlParameters The URLs of the object (each one with its domain)
   *
   * @return void
   */
  public function configure(FormMapper $mapper, string $objectClass, string $objectId, array $urlParameters): void
  {
    $module = $this->jsonLdModuleLocator->find();
    $admin = null !== $module && $module->hasAdmin() ? $module->getAdmin() : null;
    if (null === $module || !$admin instanceof JsonLdMappingAdmin || !$module->isGranted(ModuleAction::LIST))
    {
      return;
    }
    $types = [];
    foreach ([] !== $urlParameters ? $urlParameters : [null] as $urlParameter)
    {
      $rows = $this->mappingResolver->resolveObjectPage($objectClass, $objectId, $urlParameter?->getContext()->domainId, null, $urlParameter?->getId());
      foreach ($rows as $typeKey => $row)
      {
        if ($row->enabled && $this->typeRegistry->has($row->typeKey))
        {
          $types[$typeKey] = true;
        }
      }
    }
    $mapper->addFieldset(self::FIELDSET, 'fieldset.jsonLd', Fieldset::POSITION_RIGHT)
      ->add(TemplateField::create('jsonLdObjectLink', self::TEMPLATE, [], [
        'url' => $admin->objectListUrl($module, $objectClass, $objectId),
        'count' => \count($types),
      ]));
  }
}

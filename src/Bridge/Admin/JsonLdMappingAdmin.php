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

use Austral\AdminBundle\Admin\Admin;
use Austral\AdminBundle\Event\AdminEvents;
use Austral\AdminBundle\Event\FilterAdminEvent;
use Austral\AdminBundle\Event\FormAdminEvent;
use Austral\AdminBundle\Event\ListAdminEvent;
use Austral\AdminBundle\Event\ObjectAdminEvent;
use Austral\AdminBundle\Event\QueryAdminEvent;
use Austral\AdminBundle\Module\Module;
use Austral\AdminBundle\Module\ModuleAction;
use Austral\AdminBundle\Page\FormPage;
use Austral\AdminBundle\Routing\AdminUrlGenerator;
use Austral\Contracts\Action\Action;
use Austral\FilterBundle\Mapper\FilterMapper;
use Austral\FormBundle\Field\EntityField;
use Austral\FormBundle\Field\SelectField;
use Austral\FormBundle\Field\SwitcherField;
use Austral\FormBundle\Field\TemplateField;
use Austral\FormBundle\Layout\Fieldset;
use Austral\FormBundle\Layout\LayoutNode;
use Austral\ListBundle\Column\SwitchColumn;
use Austral\ListBundle\Column\ValueColumn;
use Austral\ListBundle\Mapper\ListMapper;
use Austral\ListBundle\Mapper\ListMapperFactory;
use Austral\ListBundle\View\ListViewBuilder;
use Austral\SeoBundle\Bridge\Admin\Filter\JsonLdObjectFilter;
use Austral\SeoBundle\Context\UrlContextProviderInterface;
use Austral\SeoBundle\Entity\Interfaces\JsonLdMappingInterface;
use Austral\SeoBundle\Entity\Interfaces\UrlParameterInterface;
use Austral\SeoBundle\EntityManager\JsonLdMappingEntityManager;
use Austral\SeoBundle\Enum\JsonLdMappingTarget;
use Austral\SeoBundle\JsonLd\Catalog\JsonLdTypeRegistry;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Austral Json Ld Mapping Admin.
 *
 * Module seo/json-ld ("Structured data"), the only place where the structured data are set: a mapping is a target, a
 * type of JSON-LD of the catalog and the source of each of its properties (JsonLdMappingFields). Its target
 * (JsonLdMappingTarget): the site (every page, for every domain or for one domain), a type of page (class of object,
 * for every domain or for one domain: every page of the class, or only the pages chosen, all their languages and URLs)
 * or a URL (one page, one language). From the least to the most precise (MappingResolver): the site, every page of the
 * type, the pages chosen, the URL; a mapping of pages chosen or of a URL overrides every property (source, variable,
 * fixed value, sub-type), disables a type or adds a type.
 * - list: the type, the target, the domain, enabled, the number of pages concerned (objects, a page counted once
 *   whatever its languages; read in the index of the URLs, no query by row; the pages chosen are read with the rows);
 *   the structured data by default of the developers (#[JsonLd], JsonLdDefaults) not customized yet are listed with
 *   them (withDefaults(), the badge "by default"; a default replaced by an enabled mapping of the site or of every page
 *   of its class names it), each one with the action "customize" (POST + CSRF token, right "create":
 *   JsonLdCustomizeAdmin, which saves it as a mapping of every page of the class); a mapping that has the target (a
 *   page chosen for the pages chosen), the domain and the type of another one cannot be enabled from the list (the
 *   switch is refused); the action "duplicate" of the admin: the copy is disabled, with a message that follows its
 *   target, until its domain, its pages chosen or its URL is changed; not proposed (list and form), and refused, for
 *   a mapping of the site or of every page of a type on a site with a single domain (isDuplicable(), decided);
 * - filter of the list on one page (JsonLdObjectFilter, filter-bundle): the mappings that apply to the page, in every
 *   domain (the site, every page of its type, the pages chosen that include it, its URLs), without the structured data
 *   by default; the link of the form of an object goes there (JsonLdObjectLink, objectListUrl()); the action "create"
 *   of a list filtered on a page opens a form with its type of page and this page chosen (parameter PARAMETER_OBJECT;
 *   ignored for an object without URL);
 * - form, in two steps (configureFormMapper()): the creation sets the target (a type of page by default), the type of
 *   page (a type of page, a URL), the page (a URL; the fields depend on the target sent, server side), the pages chosen
 *   given by a list filtered on a page, the domain (not for a URL) and the type of JSON-LD. Once created, the target,
 *   the type of page, the page of a URL and the type of JSON-LD are fixed (read only, a value sent is ignored; another
 *   one: a new mapping); then: the domain (not for a URL), the pages chosen (a multiple select of the pages of the type
 *   of page, the first JsonLdMappingFields::CHOICES_LIMIT by path, the pages of the mapping included; none: every page
 *   of the type), the URL (required, one of the URLs of the page), the sub-type of the type of JSON-LD, the state; a
 *   mapping is the only one of its target, its domain and its type, a page is chosen in one mapping only by type and
 *   domain (refused otherwise, the pages named); a group by property (the variables of the objects for a type of page
 *   or a URL only: the site has the variables of the page and of the site), the source of the list (types that use one)
 *   and the preview of the JSON-LD on a real page, with the number of pages concerned and of pages with a required
 *   property without value (computed when the form is opened, JsonLdMappingInspector) and the link to the test of the
 *   rich results of Google.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class JsonLdMappingAdmin extends Admin
{
  /**
   * Template of the preview of the JSON-LD.
   */
  public const string TEMPLATE_PREVIEW = '@AustralSeo/admin/json-ld-preview/json-ld-preview.html.twig';

  /**
   * Template of the type of a structured data by default in the list (the badge "by default").
   */
  public const string TEMPLATE_DEFAULT_TYPE = '@AustralSeo/admin/json-ld-default/json-ld-default-type.html.twig';

  /**
   * Message of a mapping of a type of page or of a URL without type of page (domain validators).
   */
  public const string MESSAGE_TARGET_REQUIRED = 'austral_seo.json_ld.target_required';

  /**
   * Message of a mapping of a URL without page (domain validators).
   */
  public const string MESSAGE_PAGE_REQUIRED = 'austral_seo.json_ld.page_required';

  /**
   * Message of a mapping of a URL without URL (domain validators).
   */
  public const string MESSAGE_URL_REQUIRED = 'austral_seo.json_ld.url_required';

  /**
   * Message of pages chosen that are not pages of the type of page of the mapping (domain validators).
   */
  public const string MESSAGE_PAGES_NOT_OF_CLASS = 'austral_seo.json_ld.pages_not_of_class';

  /**
   * Message of pages chosen in another mapping of the same domain and type (domain validators, parameter {{ pages }}).
   */
  public const string MESSAGE_SAME_PAGES = 'austral_seo.json_ld.same_pages';

  /**
   * Message of a mapping with the target, the domain and the type of another mapping (domain validators).
   */
  public const string MESSAGE_SAME_TARGET = 'austral_seo.json_ld.same_target';

  /**
   * Message of a mapping whose URL is not a URL of its page (domain validators).
   */
  public const string MESSAGE_URL_NOT_OF_OBJECT = 'austral_seo.json_ld.url_not_of_object';

  /**
   * Pages chosen named in the target of a mapping in the list (then their number).
   */
  public const int PAGES_IN_LABEL = 3;

  /**
   * Parameter of the filters of the lists (filter-bundle: option "parameter" of FilterMapper, its default).
   */
  public const string FILTER_PARAMETER = 'filters';

  /**
   * Name of the filter of the list on a page (JsonLdObjectFilter), in the group FilterMapper::DEFAULT_GROUP.
   */
  public const string FILTER_OBJECT = 'jsonLdObject';

  /**
   * Parameter of the action "create": the page chosen of the new mapping ("<class>#<identifier>").
   */
  public const string PARAMETER_OBJECT = 'object';

  /**
   * Name of the field of the target of a mapping (JsonLdMappingTarget).
   */
  public const string FIELD_TARGET = 'jsonLdTarget';

  /**
   * Name of the field of the pages chosen of a mapping of a type of page (JsonLdMappingFields::classObjectChoices()).
   */
  public const string FIELD_OBJECTS = 'jsonLdObjects';

  /**
   * Name of the field of the page of a mapping of a URL (JsonLdMappingFields::classObjectChoices()).
   */
  public const string FIELD_OBJECT = 'jsonLdObject';

  /**
   * JsonLdMappingAdmin constructor
   *
   * @param JsonLdTypeRegistry          $typeRegistry
   * @param JsonLdMappingFields         $jsonLdMappingFields
   * @param JsonLdMappingInspector      $jsonLdMappingInspector
   * @param UrlContextProviderInterface $urlContextProvider
   * @param TranslatorInterface         $translator
   * @param class-string                $urlParameterClass          Entity of the URLs of the application
   * @param JsonLdMappingEntityManager  $jsonLdMappingEntityManager Mappings with the same target
   * @param JsonLdDefaults              $jsonLdDefaults             Structured data by default listed with the mappings
   * @param JsonLdModuleLocator         $jsonLdModuleLocator        Module of the action "customize"
   * @param AdminUrlGenerator           $adminUrls
   * @param ListMapperFactory|null      $listMapperFactory          Rows of the defaults (none without list-bundle)
   * @param ListViewBuilder|null        $listViewBuilder
   */
  public function __construct(
    private readonly JsonLdTypeRegistry $typeRegistry,
    private readonly JsonLdMappingFields $jsonLdMappingFields,
    private readonly JsonLdMappingInspector $jsonLdMappingInspector,
    private readonly UrlContextProviderInterface $urlContextProvider,
    private readonly TranslatorInterface $translator,
    private readonly string $urlParameterClass,
    private readonly JsonLdMappingEntityManager $jsonLdMappingEntityManager,
    private readonly JsonLdDefaults $jsonLdDefaults,
    private readonly JsonLdModuleLocator $jsonLdModuleLocator,
    private readonly AdminUrlGenerator $adminUrls,
    private readonly ?ListMapperFactory $listMapperFactory = null,
    private readonly ?ListViewBuilder $listViewBuilder = null,
  ) {
  }

  /**
   * {@inheritDoc}
   */
  public function getEvents(): array
  {
    return [
      AdminEvents::DUPLICATE => 'duplicate',
    ];
  }

  /**
   * duplicate
   * The copy of a mapping is disabled, with a message that follows its target: it has the target, the domain and the
   * type of its source, so it would be ignored; its form refuses it until its domain, its pages chosen or its URL is
   * changed (its target, its type of page, the page of a URL and its type are kept, fixed). A mapping of the site or
   * of every page of a type on a site with a single domain is not copied (isDuplicable()).
   *
   * @param ObjectAdminEvent $event
   *
   * @return void
   *
   * @throws BadRequestHttpException when the source is a mapping that is not duplicated (isDuplicable())
   */
  protected function duplicate(ObjectAdminEvent $event): void
  {
    $copy = $event->getObject();
    $source = $event->getSource();
    if ($source instanceof JsonLdMappingInterface && !$this->isDuplicable($source))
    {
      throw new BadRequestHttpException('A mapping of the site or of every page of a type on a site with a single domain cannot be duplicated.');
    }
    if ($copy instanceof JsonLdMappingInterface)
    {
      $copy->setIsEnabled(false);
      FormPage::flash($event->getRequest(), 'warning', 'json_ld.flash.duplicated.'.$this->duplicateMessage($copy));
    }
  }

  /**
   * isDuplicable
   * Whether a mapping can be duplicated (a decision): not a mapping of the site nor of every page of a type on a site
   * with a single domain. The copy of a mapping of the site there has nothing to change (its target and its type are
   * fixed, no domain to choose); the copy of every page of a type could still choose pages, but is not proposed.
   *
   * @param JsonLdMappingInterface $mapping
   *
   * @return bool
   */
  private function isDuplicable(JsonLdMappingInterface $mapping): bool
  {
    $target = $mapping->getTarget();
    $everyPage = JsonLdMappingTarget::Site === $target || (JsonLdMappingTarget::ObjectClass === $target && [] === $mapping->getObjectIds());

    return !$everyPage || \count($this->domainChoices()) > 1;
  }

  /**
   * duplicateMessage
   * The key of the message of a copy (json_ld.flash.duplicated.*): what can be changed for its target.
   *
   * @param JsonLdMappingInterface $copy
   *
   * @return string
   */
  private function duplicateMessage(JsonLdMappingInterface $copy): string
  {
    return match (true)
    {
      JsonLdMappingTarget::Url === $copy->getTarget() => 'url',
      JsonLdMappingTarget::Site === $copy->getTarget() => 'site',
      [] === $copy->getObjectIds() => 'class',
      \count($this->domainChoices()) > 1 => 'pagesOrDomain',
      default => 'pages',
    };
  }

  /**
   * {@inheritDoc}
   */
  public function configureQuery(QueryAdminEvent $event): void
  {
    if ($event->is(QueryAdminEvent::CONTEXT_LIST) || $event->is(QueryAdminEvent::CONTEXT_EXPORT))
    {
      // The pages chosen are read with the rows (their target, their number of pages: no query by row)
      $event->getQueryBuilder()
        ->leftJoin($event->getRootAlias().'.objects', 'jsonLdObjects')->addSelect('jsonLdObjects')
        ->orderBy($event->getRootAlias().'.objectClass', 'ASC')
        ->addOrderBy($event->getRootAlias().'.typeKey', 'ASC')
        ->addOrderBy($event->getRootAlias().'.position', 'ASC');
    }
  }

  /**
   * {@inheritDoc}
   *
   * The switch of a disabled mapping is refused when another mapping has its target (one of its pages chosen), its
   * domain and its type (one query for the list, on the first row that needs it).
   */
  public function configureListMapper(ListAdminEvent $event): void
  {
    $toggle = $event->toggle('isEnabled');
    $granted = $toggle['granted'];
    $counts = null;
    $this->addColumns($event->getMapper(), $toggle['url'], function (object|array|null $item = null) use ($granted, &$counts): bool {
      if (!$granted($item))
      {
        return false;
      }
      if (!$item instanceof JsonLdMappingInterface || $item->getIsEnabled())
      {
        return true;
      }
      $counts ??= $this->jsonLdMappingEntityManager->countByTargetKey();
      foreach ($this->jsonLdMappingEntityManager->targetKeys($item) as $key)
      {
        if (($counts[$key] ?? 0) > 1)
        {
          return false;
        }
      }

      return true;
    });
    // "Duplicate" only for a mapping whose copy can become valid (isDuplicable()); the order of the actions is kept
    $mapper = $event->getMapper();
    $rowActions = $mapper->getRowActions();
    foreach ($rowActions as $action)
    {
      $mapper->removeRowAction($action->getName());
    }
    foreach ($rowActions as $action)
    {
      if (ModuleAction::DUPLICATE === $action->getName())
      {
        $default = $action;
        $action = new Action(ModuleAction::DUPLICATE, ['granted' => fn (object|array|null $item = null): bool => $default->isGranted($item)
          && (!$item instanceof JsonLdMappingInterface || $this->isDuplicable($item))] + $default->getOptions());
      }
      $mapper->addRowAction($action);
    }
    // A list filtered on a page: the action "create" opens a form with its type of page and this page chosen
    $module = $event->getModule();
    $object = $this->filteredObject($event->getRequest());
    if (null !== $object && $module->isGranted(ModuleAction::CREATE))
    {
      $event->getMapper()->addAction(new Action(ModuleAction::CREATE, [
        'url' => $this->adminUrls->module($module, ModuleAction::CREATE, [self::PARAMETER_OBJECT => $this->jsonLdMappingFields->objectValue($object[0], $object[1])]),
        'picto' => 'austral-picto/plus',
      ]), -1);
    }
  }

  /**
   * {@inheritDoc}
   *
   * The filter on a page (JsonLdObjectFilter): its choices are the objects of JsonLdMappingFields::objectChoices(),
   * the object of the filter of the request included (the link of the form of an object beyond the limit); the
   * mappings that apply to the page (JsonLdMappingEntityManager::selectForPage(): one query).
   */
  public function configureFilterMapper(FilterAdminEvent $event): void
  {
    $current = $this->filteredObject($event->getRequest());
    $choices = [];
    foreach ($this->jsonLdMappingFields->objectChoices($current[0] ?? null, $current[1] ?? null) as $value => $label)
    {
      $choices[isset($choices[$label]) ? "{$label} ({$value})" : $label] = $value;
    }
    $jsonLdMappingFields = $this->jsonLdMappingFields;
    $jsonLdMappingEntityManager = $this->jsonLdMappingEntityManager;
    $event->getMapper()->filter()->add(new JsonLdObjectFilter(self::FILTER_OBJECT, [
      'choices' => $choices,
      'mapping_ids' => static function (string $value) use ($jsonLdMappingFields, $jsonLdMappingEntityManager): array {
        $object = $jsonLdMappingFields->parseObjectValue($value);

        return null !== $object
          ? array_map(static fn (JsonLdMappingInterface $mapping): string => (string) $mapping->getId(), $jsonLdMappingEntityManager->selectForPage($object[0], $object[1])['mappings'])
          : [];
      },
    ]));
  }

  /**
   * objectListUrl
   * The URL of the list of the module filtered on a page: the mappings that apply to it.
   *
   * @param Module $module      The module of the mappings
   * @param string $objectClass
   * @param string $objectId
   *
   * @return string
   */
  public function objectListUrl(Module $module, string $objectClass, string $objectId): string
  {
    return $this->adminUrls->module($module, ModuleAction::LIST, [
      self::FILTER_PARAMETER => [FilterMapper::DEFAULT_GROUP => [self::FILTER_OBJECT => $this->jsonLdMappingFields->objectValue($objectClass, $objectId)]],
    ]);
  }

  /**
   * withDefaults
   * The sections of the list of the module with the structured data by default not customized yet, added at the end
   * of the first section (first page only, not when the list is filtered on a page: they belong to a class), with
   * the same columns, the badge "by default" and the action "customize" (JsonLdListListener,
   * austral.admin.page.render).
   *
   * @param array<array-key, mixed> $sections The sections of the list (ListPage)
   * @param Module                  $module
   * @param Request                 $request
   *
   * @return array<array-key, mixed>
   */
  public function withDefaults(array $sections, Module $module, Request $request): array
  {
    $first = array_key_first($sections);
    $section = null !== $first && \is_array($sections[$first]) ? $sections[$first] : null;
    $list = \is_array($section['list'] ?? null) ? $section['list'] : null;
    $page = \is_array($list['pagination'] ?? null) && \is_int($list['pagination']['page'] ?? null) ? $list['pagination']['page'] : 1;
    $entityClass = $module->getEntityClass();
    if (null === $section || null === $list || 1 !== $page || null === $entityClass || !is_a($entityClass, JsonLdMappingInterface::class, true)
      || null === $this->listMapperFactory || null === $this->listViewBuilder || null !== $this->filteredObject($request))
    {
      return $sections;
    }
    $defaults = [];
    $replacedBy = [];
    foreach ($this->jsonLdDefaults->rows() as $key => $row)
    {
      if (null === $row['mapping'])
      {
        /** @var JsonLdMappingInterface $mapping */
        $mapping = new $entityClass();
        $mapping->setObjectClass($row['class'])->setTypeKey($row['row']->typeKey)->setSubType($row['row']->subType)->setIsEnabled($row['row']->enabled);
        $defaults[$key] = $mapping;
        if (null !== $row['replacedBy'])
        {
          $replacedBy[spl_object_id($mapping)] = $row['replacedBy'];
        }
      }
    }
    if ([] === $defaults)
    {
      return $sections;
    }
    $customize = $this->jsonLdModuleLocator->findCustomize($module);
    $canCustomize = null !== $customize && $module->isGranted(ModuleAction::CREATE);
    $keys = array_flip(array_map(spl_object_id(...), $defaults));
    $mapper = $this->listMapperFactory->create((string) ($list['name'] ?? 'list'), [
      'translation_domain' => 'austral',
      'row_key' => static fn (object $item): string => 'default-'.($keys[spl_object_id($item)] ?? ''),
    ]);
    $this->addColumns($mapper, null, false, $replacedBy);
    $adminUrls = $this->adminUrls;
    $mapper->addRowAction(new Action('jsonLdCustomize', [
      'label' => 'json_ld.default.customize',
      'translation_domain' => 'austral',
      'picto' => 'austral-picto/edit',
      'url' => static fn (JsonLdMappingInterface $item): ?string => null !== $customize ? $adminUrls->module($customize, ModuleAction::LIST, [
        JsonLdCustomizeAdmin::PARAMETER_CLASS => (string) $item->getObjectClass(),
        JsonLdCustomizeAdmin::PARAMETER_TYPE => (string) $item->getTypeKey(),
      ]) : null,
      'attr' => ['data-method' => 'post'],
      'granted' => $canCustomize,
    ]));
    $rows = $this->listViewBuilder->build($mapper, array_values($defaults))['rows'];
    $headers = array_values(array_map(static fn (mixed $header): string => \is_array($header) && \is_string($header['name'] ?? null) ? $header['name'] : '', \is_array($list['headers'] ?? null) ? $list['headers'] : []));
    foreach ($rows as $index => $row)
    {
      $rows[$index]['cells'] = $this->alignCells(\is_array($row['cells'] ?? null) ? $row['cells'] : [], $headers, (string) ($row['id'] ?? ''));
    }
    $list['rows'] = array_merge(\is_array($list['rows'] ?? null) ? $list['rows'] : [], $rows);
    $list['has_row_actions'] = ($list['has_row_actions'] ?? false) || $canCustomize;
    $section['list'] = $list;
    $section['total'] = (\is_int($section['total'] ?? null) ? $section['total'] : 0) + \count($rows);
    $sections[$first] = $section;

    return $sections;
  }

  /**
   * {@inheritDoc}
   *
   * In two steps. The creation: the target, the type of page (a type of page, a URL), the page (a URL), the pages
   * chosen when a page is given by a list filtered on it, the domain (the site, a type of page) and the type of
   * JSON-LD; saved, the mapping is then completed: the domain, the pages chosen (a type of page), the URL of its page
   * (a URL), the values, the state. Once created, the target, the type of page, the page of a URL and the type of
   * JSON-LD are fixed: shown read only (disabled selects), a value sent for them is ignored (a disabled field of
   * Symfony is never written to the mapping).
   */
  public function configureFormMapper(FormAdminEvent $event): void
  {
    $mapping = $event->getObject();
    if (!$mapping instanceof JsonLdMappingInterface)
    {
      return;
    }
    $create = $event->isCreate();
    if ($create)
    {
      // A new mapping from a list filtered on a page (action "create"): its type of page and this page chosen, unless
      // the page has no URL
      $prefilled = null === $mapping->getObjectClass()
        ? $this->jsonLdMappingFields->parseExistingObjectValue($event->getRequest()->query->getString(self::PARAMETER_OBJECT))
        : null;
      if (null !== $prefilled)
      {
        $mapping->setTarget(JsonLdMappingTarget::ObjectClass)->setObjectClass($prefilled[0]);
        $this->jsonLdMappingEntityManager->setObjectIds($mapping, [$prefilled[1]]);
      }
    }
    $target = $this->formTarget($event, $mapping);
    $general = $event->getMapper()->addFieldset('generalInformation', 'fieldset.generalInformation');
    if ($create)
    {
      $this->creationFields($event, $general, $mapping, $target);

      return;
    }
    $this->editionFields($event, $general, $mapping, $target);
  }

  /**
   * editionFields
   * The fields of a mapping once created (without the action "duplicate" when it is not duplicated): the state; fixed
   * (read only, a value sent is ignored): the target, the type of page, the page of a URL and the type of JSON-LD; the
   * pages chosen (a type of page), the URL (a URL, required, one of the URLs of its page), the domain (not for a URL),
   * the sub-type, a group by property, the source of the list and the preview. The mappings of the same kind
   * (validateSameTarget()) are checked on the field that can change it: the pages chosen (a type of page), the URL (a
   * URL), the domain (the site), else the state (the site on a single domain: a field read only is never checked).
   *
   * @param FormAdminEvent         $event
   * @param LayoutNode             $general The fieldset of the general information
   * @param JsonLdMappingInterface $mapping
   * @param JsonLdMappingTarget    $target  The target of the mapping
   *
   * @return void
   */
  private function editionFields(FormAdminEvent $event, LayoutNode $general, JsonLdMappingInterface $mapping, JsonLdMappingTarget $target): void
  {
    // "Duplicate" is not proposed in the form of a mapping that is not duplicated either (the action of admin-bundle,
    // added before the configuration of the form)
    if (!$this->isDuplicable($mapping))
    {
      $event->getMapper()->removeAction(ModuleAction::DUPLICATE);
    }
    $sameTarget = new Callback(callback: function (mixed $value, ExecutionContextInterface $context) use ($mapping): void {
      $this->validateSameTarget($mapping, $context);
    });
    $domainField = JsonLdMappingTarget::Url !== $target
      ? $this->domainField($target, JsonLdMappingTarget::Site === $target ? $sameTarget : null)
      : null;
    $mapper = $event->getMapper();
    $mapper->addFieldset('right', false, Fieldset::POSITION_RIGHT)
      ->add(SwitcherField::create('isEnabled', [
        'choices.status.no' => ['value' => false, 'colors' => [
          'backgroundHighlight' => 'var(--color-2-10)',
          'colorChecked' => 'var(--color-2-md)',
          'colorHover' => 'var(--color-2-md)',
        ]],
        'choices.status.yes' => ['value' => true, 'colors' => [
          'backgroundHighlight' => 'var(--others-info-succes-lg)',
          'colorChecked' => 'var(--others-info-succes-sg)',
          'colorHover' => 'var(--others-info-succes-sg)',
        ]],
      ], [
        'constraints' => JsonLdMappingTarget::Site === $target && null === $domainField ? [$sameTarget] : [],
      ]));
    $general->add($this->targetField($mapping, $target, false));
    $objectClass = $mapping->getObjectClass();
    if (JsonLdMappingTarget::Site !== $target)
    {
      $general->add($this->classField($target, false));
    }
    if (JsonLdMappingTarget::ObjectClass === $target)
    {
      // The pages chosen: the pages of the type of page of the mapping
      $general->add($this->pagesField($mapping, false, null, $sameTarget));
    }
    if (JsonLdMappingTarget::Url === $target)
    {
      $objectId = $mapping->getObjectIds()[0] ?? null;
      $page = null !== $objectClass && null !== $objectId ? [$this->jsonLdMappingInspector->objectLabel($objectClass, $objectId) => $objectId] : [];
      $general->add(SelectField::create(self::FIELD_OBJECT, $page, [
        'label' => 'fields.jsonLdObject.entitled',
        'form_options' => ['choice_translation_domain' => false, 'disabled' => true],
        'getter' => static fn (JsonLdMappingInterface $mapping): ?string => $mapping->getObjectIds()[0] ?? null,
      ]));
      // The URL, required: one of the URLs of the page of the mapping; a URL of another page is refused
      $urlObject = null !== $objectClass && null !== $objectId ? [$objectClass, $objectId] : null;
      $general->add(EntityField::create('urlParameter', $this->urlParameterClass, [
        'label' => 'fields.jsonLdPage.entitled',
        'helper' => 'fields.jsonLdPage.information',
        'choice_label' => fn (UrlParameterInterface $urlParameter): string => $this->translator->trans('json_ld.labels.pageChoice', [
          '%context%' => $this->urlContextProvider->getLabel($urlParameter->getContext()),
          '%path%' => '/'.$urlParameter->getPath(),
        ], 'austral'),
        'query_builder' => fn (EntityRepository $repository): QueryBuilder => $this->urlChoices($repository, $mapping, $urlObject),
        'constraints' => [new Callback(callback: function (mixed $urlParameter, ExecutionContextInterface $context) use ($mapping): void {
          if (!$urlParameter instanceof UrlParameterInterface)
          {
            $context->buildViolation(self::MESSAGE_URL_REQUIRED)->setTranslationDomain('validators')->addViolation();
          }
          elseif ($urlParameter->getObjectClass() !== $mapping->getObjectClass()
            || !\in_array((string) $urlParameter->getObjectId(), $mapping->getObjectIds(), true))
          {
            $context->buildViolation(self::MESSAGE_URL_NOT_OF_OBJECT)->setTranslationDomain('validators')->addViolation();
          }
          else
          {
            $this->validateSameTarget($mapping, $context);
          }
        })],
      ]));
    }
    if (null !== $domainField)
    {
      $general->add($domainField);
    }
    // The variables of the objects only for a type of page or a URL (one class); the site: the page and the site only
    $variablesClass = JsonLdMappingTarget::Site !== $target ? $objectClass : null;
    $general->add($this->typeField($mapping, $variablesClass, false));

    $type = $this->typeRegistry->get((string) $mapping->getTypeKey());
    if (null === $type)
    {
      return;
    }
    if ([] !== $type->getSubTypes())
    {
      $general->add($this->jsonLdMappingFields->subTypeField($type));
    }
    $this->jsonLdMappingFields->propertyGroups($mapper->addFieldset('jsonLdProperties', 'fieldset.jsonLdProperties'), $type, $mapping, $variablesClass);
    if ($type->usesListSource())
    {
      $this->jsonLdMappingFields->listSourceFields($mapper->addFieldset('jsonLdListSource', 'fieldset.jsonLdListSource'), $mapping);
    }
    $mapper->addFieldset('jsonLdPreview', 'fieldset.jsonLdPreview')
      ->add(TemplateField::create('jsonLdPreview', self::TEMPLATE_PREVIEW, [], [
        'preview' => $this->jsonLdMappingInspector->preview($mapping),
        'statistics' => $this->jsonLdMappingInspector->statistics($mapping),
        'statisticsLimit' => JsonLdMappingInspector::STATISTICS_LIMIT,
      ]));
  }

  /**
   * targetField
   * The target of a mapping: chosen at the creation (its setter sets it on the new mapping, its parts checked:
   * targetMessage()), then fixed (read only, a value sent is ignored).
   *
   * @param JsonLdMappingInterface $mapping
   * @param JsonLdMappingTarget    $target  The target of the form
   * @param bool                   $create  The form of creation
   *
   * @return SelectField
   */
  private function targetField(JsonLdMappingInterface $mapping, JsonLdMappingTarget $target, bool $create): SelectField
  {
    if (!$create)
    {
      return SelectField::create(self::FIELD_TARGET, $this->targetChoices(), [
        'label' => 'fields.jsonLdTarget.entitled',
        'helper' => 'fields.jsonLdTarget.fixed',
        'form_options' => ['choice_translation_domain' => false, 'disabled' => true],
        'getter' => static fn (JsonLdMappingInterface $mapping): string => $mapping->getTarget()->value,
      ]);
    }

    return SelectField::create(self::FIELD_TARGET, $this->targetChoices(), [
      'label' => 'fields.jsonLdTarget.entitled',
      'helper' => 'fields.jsonLdTarget.information',
      'required' => true,
      'form_options' => ['choice_translation_domain' => false],
      'getter' => static fn (JsonLdMappingInterface $mapping): string => $target->value,
      'setter' => function (JsonLdMappingInterface $mapping) use ($target): void {
        $this->applyTarget($mapping, $target);
      },
      'constraints' => [new Callback(callback: function (mixed $value, ExecutionContextInterface $context) use ($mapping): void {
        $message = $this->targetMessage($mapping);
        if (null !== $message)
        {
          $context->buildViolation($message)->setTranslationDomain('validators')->addViolation();
        }
      })],
    ]);
  }

  /**
   * classField
   * The type of page of a mapping: chosen at the creation (ignored for the site: its setter follows the target), then
   * fixed (read only, a value sent is ignored).
   *
   * @param JsonLdMappingTarget $target The target of the form
   * @param bool                $create The form of creation
   *
   * @return SelectField
   */
  private function classField(JsonLdMappingTarget $target, bool $create): SelectField
  {
    if (!$create)
    {
      return SelectField::create('objectClass', $this->jsonLdMappingFields->classChoices(), [
        'label' => 'fields.jsonLdPageType.entitled',
        'form_options' => ['choice_translation_domain' => false, 'disabled' => true],
      ]);
    }

    return SelectField::create('objectClass', $this->jsonLdMappingFields->classChoices(), [
      'label' => 'fields.jsonLdPageType.entitled',
      'helper' => 'fields.jsonLdPageType.information',
      'form_options' => ['choice_translation_domain' => false],
      'setter' => static function (JsonLdMappingInterface $mapping, mixed $value) use ($target): void {
        $mapping->setObjectClass(JsonLdMappingTarget::Site !== $target && \is_string($value) ? $value : null);
      },
    ]);
  }

  /**
   * creationFields
   * The fields of the creation of a mapping: the target, the type of page (a type of page, a URL), the page (a URL),
   * the pages chosen (a type of page with a page given by a list filtered on it), the domain (the site, a type of page)
   * and the type of JSON-LD; a mapping with the target, the domain and the type of another one is refused.
   * The target can still change in the form: the fields of the target sent with the form (formTarget()) are added, and
   * a field of another target is kept when it was sent with the form (rendered for the target chosen before), its
   * value ignored (its setter follows the target), so the form never refuses it as an extra field.
   *
   * @param FormAdminEvent         $event
   * @param LayoutNode             $general The fieldset of the general information
   * @param JsonLdMappingInterface $mapping
   * @param JsonLdMappingTarget    $target  The target of the form
   *
   * @return void
   */
  private function creationFields(FormAdminEvent $event, LayoutNode $general, JsonLdMappingInterface $mapping, JsonLdMappingTarget $target): void
  {
    $submitted = $this->submitted($event);
    $present = static fn (string $name, bool $used): bool => $used || (null !== $submitted && \array_key_exists($name, $submitted));
    $general->add($this->targetField($mapping, $target, true));
    if ($present('objectClass', JsonLdMappingTarget::Site !== $target))
    {
      $general->add($this->classField($target, true));
    }
    if ($present(self::FIELD_OBJECTS, JsonLdMappingTarget::ObjectClass === $target && [] !== $mapping->getObjectIds()))
    {
      $general->add($this->pagesField($mapping, true, $target));
    }
    if ($present(self::FIELD_OBJECT, JsonLdMappingTarget::Url === $target))
    {
      // The page of the URL (its URL is chosen once the mapping is created)
      $general->add(SelectField::create(self::FIELD_OBJECT, [], [
        'label' => 'fields.jsonLdObject.entitled',
        'helper' => 'fields.jsonLdObject.information',
        'form_options' => ['choice_translation_domain' => false],
        'dynamic_choices' => fn (mixed $data): array => $this->pageChoices($data, $mapping, true),
        'getter' => static fn (JsonLdMappingInterface $mapping): ?string => $mapping->getObjectIds()[0] ?? null,
        'setter' => function (JsonLdMappingInterface $mapping, mixed $value) use ($target): void {
          if (JsonLdMappingTarget::Url === $target)
          {
            $this->jsonLdMappingEntityManager->setObjectIds($mapping, \is_string($value) && '' !== $value ? [$value] : []);
          }
        },
        'constraints' => [new Callback(callback: function (mixed $value, ExecutionContextInterface $context) use ($mapping): void {
          $this->validatePages($mapping, $context);
        })],
      ]));
    }
    $domainField = $this->domainField($target);
    if (null !== $domainField && $present('domainId', JsonLdMappingTarget::Url !== $target))
    {
      $general->add($domainField);
    }
    $general->add($this->typeField($mapping, JsonLdMappingTarget::Site !== $target ? $mapping->getObjectClass() : null, true));
  }

  /**
   * domainField
   * The domain of a mapping of the site or of a type of page (a site with several domains only, null otherwise): every
   * domain by default; a mapping of a URL has none (its setter empties it, a domain sent with the creation of a URL is
   * ignored).
   *
   * @param JsonLdMappingTarget $target     The target of the form
   * @param Callback|null       $sameTarget The check of the mappings of the same kind (the site, once created)
   *
   * @return SelectField|null
   */
  private function domainField(JsonLdMappingTarget $target, ?Callback $sameTarget = null): ?SelectField
  {
    $domains = $this->domainChoices();
    if (\count($domains) < 2)
    {
      return null;
    }

    return SelectField::create('domainId', array_flip($domains), [
      'label' => 'fields.jsonLdDomain.entitled',
      'helper' => 'fields.jsonLdDomain.information',
      'placeholder' => 'choices.jsonLd.allDomains',
      'form_options' => ['choice_translation_domain' => false],
      'setter' => static function (JsonLdMappingInterface $mapping, mixed $domainId) use ($target): void {
        $mapping->setDomainId(JsonLdMappingTarget::Url !== $target && \is_string($domainId) && '' !== $domainId ? $domainId : null);
      },
      'constraints' => null !== $sameTarget ? [$sameTarget] : [],
    ]);
  }

  /**
   * pagesField
   * The pages chosen of a mapping of a type of page: a multiple select of the pages of its type of page (the type of
   * page sent with the form of creation, else the one of the mapping), none: every page of the type.
   *
   * @param JsonLdMappingInterface   $mapping
   * @param bool                     $create     The form of creation
   * @param JsonLdMappingTarget|null $target     The target of the form of creation (its setter follows it)
   * @param Callback|null            $sameTarget The check of the mappings of the same kind, once created
   *
   * @return SelectField
   */
  private function pagesField(JsonLdMappingInterface $mapping, bool $create, ?JsonLdMappingTarget $target = null, ?Callback $sameTarget = null): SelectField
  {
    return SelectField::create(self::FIELD_OBJECTS, [], [
      'label' => 'fields.jsonLdObjects.entitled',
      'helper' => 'fields.jsonLdObjects.information',
      'multiple' => true,
      'form_options' => ['choice_translation_domain' => false],
      'dynamic_choices' => fn (mixed $data): array => $this->pageChoices($data, $mapping, $create),
      'getter' => static fn (JsonLdMappingInterface $mapping): array => $mapping->getObjectIds(),
      'setter' => function (JsonLdMappingInterface $mapping, mixed $value) use ($create, $target): void {
        if (!$create || JsonLdMappingTarget::ObjectClass === $target)
        {
          $this->jsonLdMappingEntityManager->setObjectIds($mapping, $this->stringList($value));
        }
      },
      'constraints' => array_merge([new Callback(callback: function (mixed $value, ExecutionContextInterface $context) use ($mapping): void {
        $this->validatePages($mapping, $context);
      })], null !== $sameTarget ? [$sameTarget] : []),
    ]);
  }

  /**
   * typeField
   * The type of JSON-LD of a mapping, the coherent types first: chosen at the creation (a mapping is the only one of
   * its target, its domain and its type: refused otherwise), then fixed (read only, a value sent is ignored).
   *
   * @param JsonLdMappingInterface $mapping
   * @param string|null            $objectClass The class whose types are proposed first, null for the site
   * @param bool                   $create      The form of creation
   *
   * @return SelectField
   */
  private function typeField(JsonLdMappingInterface $mapping, ?string $objectClass, bool $create): SelectField
  {
    return SelectField::create('typeKey', $this->jsonLdMappingFields->typeChoices($objectClass), [
      'label' => 'fields.jsonLdType.entitled',
      'helper' => $create ? 'fields.jsonLdType.information' : 'fields.jsonLdTarget.fixed',
      'required' => $create,
      'form_options' => ['choice_translation_domain' => false] + ($create ? [] : ['disabled' => true]),
      'constraints' => $create ? [new Callback(callback: function (mixed $typeKey, ExecutionContextInterface $context) use ($mapping): void {
        $this->validateSameTarget($mapping, $context);
      })] : [],
    ]);
  }

  /**
   * targetMessage
   * The message of the target of a new mapping that misses a part (domain validators), null when the target is
   * complete: a type of page for a type of page or a URL, a page for a URL (its URL is chosen once it is created).
   *
   * @param JsonLdMappingInterface $mapping The new mapping, its values submitted
   *
   * @return string|null
   */
  private function targetMessage(JsonLdMappingInterface $mapping): ?string
  {
    $target = $mapping->getTarget();

    return match (true)
    {
      JsonLdMappingTarget::Site === $target => null,
      null === $mapping->getObjectClass() => self::MESSAGE_TARGET_REQUIRED,
      JsonLdMappingTarget::Url === $target && [] === $mapping->getObjectIds() => self::MESSAGE_PAGE_REQUIRED,
      default => null,
    };
  }

  /**
   * applyTarget
   * The target of a new mapping, the parts that it does not use emptied: the site has no type of page and no page; a
   * URL has no domain (the domain of the context of its URL).
   *
   * @param JsonLdMappingInterface $mapping
   * @param JsonLdMappingTarget    $target
   *
   * @return void
   */
  private function applyTarget(JsonLdMappingInterface $mapping, JsonLdMappingTarget $target): void
  {
    $mapping->setTarget($target)->setUrlParameter(null);
    if (JsonLdMappingTarget::Site === $target)
    {
      $mapping->setObjectClass(null);
      $this->jsonLdMappingEntityManager->setObjectIds($mapping, []);
    }
    elseif (JsonLdMappingTarget::Url === $target)
    {
      $mapping->setDomainId(null);
    }
  }

  /**
   * validatePages
   * The pages chosen of a mapping (or the page of its URL) must be pages of its type of page.
   *
   * @param JsonLdMappingInterface    $mapping
   * @param ExecutionContextInterface $context
   *
   * @return void
   */
  private function validatePages(JsonLdMappingInterface $mapping, ExecutionContextInterface $context): void
  {
    $class = $mapping->getObjectClass();
    $objectIds = $mapping->getObjectIds();
    if (null !== $class && [] !== $objectIds && \count($this->jsonLdMappingFields->existingObjectIds($class, $objectIds)) !== \count($objectIds))
    {
      $context->buildViolation(self::MESSAGE_PAGES_NOT_OF_CLASS)->setTranslationDomain('validators')->addViolation();
    }
  }

  /**
   * validateSameTarget
   * A mapping is the only one of its target, its domain and its type: the site, every page of a type of page, a URL;
   * a page is chosen in one mapping only by type and domain (the message names the pages chosen twice).
   *
   * @param JsonLdMappingInterface    $mapping
   * @param ExecutionContextInterface $context
   *
   * @return void
   */
  private function validateSameTarget(JsonLdMappingInterface $mapping, ExecutionContextInterface $context): void
  {
    if (null === $mapping->getTypeKey())
    {
      return;
    }
    $class = $mapping->getObjectClass();
    if (JsonLdMappingTarget::ObjectClass === $mapping->getTarget() && null !== $class && [] !== $mapping->getObjectIds())
    {
      $objectIds = $this->jsonLdMappingEntityManager->sameObjectIds($mapping);
      if ([] !== $objectIds)
      {
        $context->buildViolation(self::MESSAGE_SAME_PAGES)
          ->setParameter('{{ pages }}', implode(', ', array_map(fn (string $objectId): string => $this->jsonLdMappingInspector->objectLabel($class, $objectId), $objectIds)))
          ->setTranslationDomain('validators')
          ->addViolation();
      }

      return;
    }
    if ($this->jsonLdMappingEntityManager->countSameTarget($mapping) > 0)
    {
      $context->buildViolation(self::MESSAGE_SAME_TARGET)->setTranslationDomain('validators')->addViolation();
    }
  }

  /**
   * targetChoices
   * The targets of a mapping, translated: label => value.
   *
   * @return array<string, string>
   */
  private function targetChoices(): array
  {
    $choices = [];
    foreach (JsonLdMappingTarget::cases() as $target)
    {
      $choices[$this->translator->trans($target->label(), [], 'austral')] = $target->value;
    }

    return $choices;
  }

  /**
   * formTarget
   * The target of the form of a mapping: once created, the target of the mapping (fixed); the creation: the target
   * submitted with the form (POST), else the target of the new mapping (a type of page by default). The fields of the
   * creation depend on it: the form is configured before it is submitted, so the target submitted is read in the raw
   * data of the request (submitted()); the value is only compared to the cases of JsonLdMappingTarget, and validated
   * again by its select.
   *
   * @param FormAdminEvent         $event
   * @param JsonLdMappingInterface $mapping
   *
   * @return JsonLdMappingTarget
   */
  private function formTarget(FormAdminEvent $event, JsonLdMappingInterface $mapping): JsonLdMappingTarget
  {
    if (!$event->isCreate())
    {
      return $mapping->getTarget();
    }
    $submitted = $this->submitted($event);
    $value = \is_array($submitted) ? $submitted[self::FIELD_TARGET] ?? null : null;

    return (\is_string($value) ? JsonLdMappingTarget::tryFrom($value) : null) ?? $mapping->getTarget();
  }

  /**
   * submitted
   * The raw data of the form submitted with the request (POST), under the name of the form (FormMapper::getName()),
   * null without one.
   *
   * @param FormAdminEvent $event
   *
   * @return array<array-key, mixed>|null
   */
  private function submitted(FormAdminEvent $event): ?array
  {
    $request = $event->getRequest();
    $submitted = $request->isMethod('POST') ? $request->request->all()[$event->getMapper()->getName()] ?? null : null;

    return \is_array($submitted) ? $submitted : null;
  }

  /**
   * pageChoices
   * The pages proposed for a mapping (dynamic_choices of the selects of the pages): the pages of its type of page (the
   * creation: the type of page of the data of the form, the mapping or the array submitted, one of classChoices();
   * once created: the type of page of the mapping, fixed, whatever is submitted), the pages of the mapping always
   * included; label => identifier.
   *
   * @param mixed                  $data    The mapping, or the array submitted
   * @param JsonLdMappingInterface $mapping
   * @param bool                   $create  The form of creation
   *
   * @return array<string, string>
   */
  private function pageChoices(mixed $data, JsonLdMappingInterface $mapping, bool $create): array
  {
    $class = $mapping->getObjectClass();
    if ($create)
    {
      $class = $data instanceof JsonLdMappingInterface ? $data->getObjectClass() : (\is_array($data) && \is_string($data['objectClass'] ?? null) ? $data['objectClass'] : null);
    }
    $class = null !== $class && \in_array($class, $this->jsonLdMappingFields->classChoices(), true) ? $class : null;
    $currentIds = $mapping->getObjectIds();
    $choices = null !== $class ? $this->jsonLdMappingFields->classObjectChoices($class, $currentIds) : array_combine($currentIds, $currentIds);

    return array_flip($choices);
  }

  /**
   * stringList
   * The strings of a value submitted (the identifiers of a multiple select).
   *
   * @param mixed $value
   *
   * @return list<string>
   */
  private function stringList(mixed $value): array
  {
    return array_values(array_filter(\is_array($value) ? $value : [], static fn (mixed $one): bool => \is_string($one) && '' !== $one));
  }

  /**
   * urlChoices
   * The URLs proposed for a mapping of a URL: all the URLs of its page (fixed), the URL of the mapping always first
   * (alone without page).
   *
   * @param EntityRepository<object>         $repository
   * @param JsonLdMappingInterface           $mapping
   * @param array{0: string, 1: string}|null $object     [class, identifier]
   *
   * @return QueryBuilder
   */
  private function urlChoices(EntityRepository $repository, JsonLdMappingInterface $mapping, ?array $object): QueryBuilder
  {
    $queryBuilder = $repository->createQueryBuilder('root')
      ->addSelect('CASE WHEN root.id = :currentId THEN 0 ELSE 1 END AS HIDDEN currentFirst')
      ->setParameter('currentId', $mapping->getUrlParameter()?->getId() ?? '')
      ->orderBy('currentFirst', 'ASC')
      ->addOrderBy('root.path', 'ASC');
    if (null === $object)
    {
      return $queryBuilder->where('root.id = :currentId');
    }

    return $queryBuilder->where('(root.objectClass = :objectClass AND root.objectId = :objectId) OR root.id = :currentId')
      ->setParameter('objectClass', $object[0])
      ->setParameter('objectId', $object[1]);
  }

  /**
   * filteredObject
   * The page of the filter of a list of the module (JsonLdObjectFilter, in the query of the request), null without
   * one or for a value that is not an object.
   *
   * @param Request $request
   *
   * @return array{0: string, 1: string}|null [class, identifier]
   */
  private function filteredObject(Request $request): ?array
  {
    $filters = $request->query->all()[self::FILTER_PARAMETER] ?? null;
    $group = \is_array($filters) ? $filters[FilterMapper::DEFAULT_GROUP] ?? null : null;
    $value = \is_array($group) ? $group[self::FILTER_OBJECT] ?? null : null;

    return \is_string($value) && '' !== $value ? $this->jsonLdMappingFields->parseObjectValue($value) : null;
  }

  /**
   * addColumns
   * The columns of the list: the type, the target, the domain, enabled, the pages. The rows of the structured data by
   * default ($replacedBy given) have the badge "by default", and the type of a default replaced by an enabled mapping
   * names this mapping.
   *
   * @param ListMapper                                               $mapper
   * @param (\Closure(object, mixed): string)|null                   $toggleUrl
   * @param bool|\Closure(object|array<array-key, mixed>|null): bool $toggleGranted
   * @param array<int, JsonLdMappingInterface>|null                  $replacedBy    By spl_object_id() of a default
   *
   * @return void
   */
  private function addColumns(ListMapper $mapper, ?\Closure $toggleUrl, bool|\Closure $toggleGranted, ?array $replacedBy = null): void
  {
    $mapper
      // The same type can be set for several targets and domains: the three name the row for the screen readers
      ->setOptions(['row_header' => ['typeKey', 'objectClass', 'domainId']])
      ->add(new ValueColumn('typeKey', [
        'label' => 'fields.jsonLdType.entitled',
        'getter' => fn (JsonLdMappingInterface $mapping): string => $this->typeLabel($mapping, $replacedBy[spl_object_id($mapping)] ?? null),
      ] + (null !== $replacedBy ? ['template' => self::TEMPLATE_DEFAULT_TYPE] : [])))
      ->add(new ValueColumn('objectClass', [
        'label' => 'fields.jsonLdTarget.entitled',
        'getter' => fn (JsonLdMappingInterface $mapping): string => $this->targetLabel($mapping),
      ]))
      ->add(new ValueColumn('domainId', [
        'label' => 'fields.jsonLdDomain.entitled',
        'getter' => fn (JsonLdMappingInterface $mapping): string => $this->domainChoices()[$mapping->getDomainId() ?? ''] ?? $this->translator->trans('choices.jsonLd.allDomains', [], 'austral'),
      ]))
      ->add(new SwitchColumn('isEnabled', ['url' => $toggleUrl, 'granted' => $toggleGranted]))
      ->add(new ValueColumn('jsonLdPages', [
        'label' => 'fields.jsonLdPages.entitled',
        'getter' => fn (JsonLdMappingInterface $mapping): string => (string) $this->jsonLdMappingInspector->pageCount($mapping),
      ]));
  }

  /**
   * alignCells
   * The cells of a row in the order of the columns of a list, an empty cell for a column the row does not have.
   *
   * @param array<array-key, mixed> $cells
   * @param list<string>            $headers Names of the columns of the list
   * @param string                  $rowId   DOM id of the row (prefix of the id of an empty cell)
   *
   * @return list<array<array-key, mixed>>
   */
  private function alignCells(array $cells, array $headers, string $rowId): array
  {
    $byName = [];
    foreach ($cells as $cell)
    {
      if (\is_array($cell) && \is_string($cell['name'] ?? null))
      {
        $byName[$cell['name']] = $cell;
      }
    }
    $aligned = [];
    foreach ($headers as $name)
    {
      $aligned[] = $byName[$name] ?? [
        'name' => $name,
        'widget' => 'value',
        'id' => $rowId.'-'.preg_replace('/[^A-Za-z0-9_-]/', '_', $name),
        'value' => null,
        'translate_value' => false,
        'class' => null,
        'size' => null,
        'align' => null,
        'attr' => [],
        'template' => null,
        'template_vars' => [],
        'vars' => [],
      ];
    }

    return $aligned;
  }

  /**
   * typeLabel
   * The translated label of the type of a mapping, with its sub-type; for a structured data by default replaced by an
   * enabled mapping, the target and the domain of this mapping.
   *
   * @param JsonLdMappingInterface      $mapping
   * @param JsonLdMappingInterface|null $replacedBy The mapping that replaces a structured data by default
   *
   * @return string
   */
  private function typeLabel(JsonLdMappingInterface $mapping, ?JsonLdMappingInterface $replacedBy = null): string
  {
    $label = $this->jsonLdMappingFields->typeLabel((string) $mapping->getTypeKey());
    if (null !== $mapping->getSubType())
    {
      $label = $this->translator->trans('json_ld.labels.withSubType', ['%type%' => $label, '%subType%' => $mapping->getSubType()], 'austral');
    }

    return null !== $replacedBy
      ? $this->translator->trans('json_ld.default.replacedBy', [
        '%type%' => $label,
        '%target%' => $this->targetLabel($replacedBy),
        '%domain%' => $this->domainChoices()[$replacedBy->getDomainId() ?? ''] ?? $this->translator->trans('choices.jsonLd.allDomains', [], 'austral'),
      ], 'austral')
      : $label;
  }

  /**
   * targetLabel
   * The target of a mapping: its URL (its page when the URL is not chosen yet), its type of page with its pages chosen
   * (the first PAGES_IN_LABEL ones, then their number), its type of page, or the site.
   *
   * @param JsonLdMappingInterface $mapping
   *
   * @return string
   */
  private function targetLabel(JsonLdMappingInterface $mapping): string
  {
    $urlParameter = $mapping->getUrlParameter();
    if (null !== $urlParameter)
    {
      return $this->translator->trans('json_ld.labels.page', [
        '%name%' => $urlParameter->getName() ?? '/'.$urlParameter->getPath(),
        '%context%' => $this->urlContextProvider->getLabel($urlParameter->getContext()),
      ], 'austral');
    }
    $class = $mapping->getObjectClass();
    if (JsonLdMappingTarget::Site === $mapping->getTarget() || null === $class)
    {
      return $this->translator->trans(JsonLdMappingTarget::Site->label(), [], 'austral');
    }
    $objectIds = $mapping->getObjectIds();
    if (JsonLdMappingTarget::Url === $mapping->getTarget())
    {
      // A URL not chosen yet: its page
      return $this->translator->trans('json_ld.labels.urlPending', ['%name%' => $this->jsonLdMappingInspector->objectLabel($class, $objectIds[0] ?? '')], 'austral');
    }
    if ([] === $objectIds)
    {
      return $this->jsonLdMappingFields->classLabel($class);
    }
    $pages = implode(', ', array_map(fn (string $objectId): string => $this->jsonLdMappingInspector->objectLabel($class, $objectId), \array_slice($objectIds, 0, self::PAGES_IN_LABEL)));
    if (\count($objectIds) > self::PAGES_IN_LABEL)
    {
      $pages = $this->translator->trans('json_ld.labels.morePages', ['%pages%' => $pages, '%count%' => \count($objectIds) - self::PAGES_IN_LABEL], 'austral');
    }

    return $this->translator->trans('json_ld.labels.pages', ['%type%' => $this->jsonLdMappingFields->classLabel($class), '%pages%' => $pages], 'austral');
  }

  /**
   * domainChoices
   * The domains of the site: identifier => host ("" for a single domain).
   *
   * @return array<string, string>
   */
  private function domainChoices(): array
  {
    $domains = [];
    foreach ($this->urlContextProvider->getContexts() as $context)
    {
      $domains[$context->domainId ?? ''] ??= $this->urlContextProvider->getHost($context) ?? (string) $context->domainId;
    }

    return array_filter($domains, static fn (string $label, string $domainId): bool => '' !== $domainId, \ARRAY_FILTER_USE_BOTH);
  }
}

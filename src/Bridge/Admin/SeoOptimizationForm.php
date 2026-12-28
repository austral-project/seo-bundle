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

use Austral\AdminBundle\Module\Module;
use Austral\AdminBundle\Module\ModuleAction;
use Austral\AdminBundle\Module\ModuleDefinition;
use Austral\AdminBundle\Module\ModuleFactory;
use Austral\AdminBundle\Module\ModuleRegistry;
use Austral\AdminBundle\Routing\AdminUrlGenerator;
use Austral\AdminBundle\Security\RoleTree;
use Austral\FormBundle\Field\CollectionEmbedField;
use Austral\FormBundle\Field\TemplateField;
use Austral\FormBundle\Form\Type\AustralFormType;
use Austral\FormBundle\Layout\Fieldset;
use Austral\FormBundle\Layout\Group;
use Austral\FormBundle\Mapper\FormMapper;
use Austral\FormBundle\Mapper\FormMapperFactory;
use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Context\UrlContextProviderInterface;
use Austral\SeoBundle\Entity\Interfaces\UrlParameterInterface;
use Austral\SeoBundle\EntityManager\UrlParameterEntityManager;
use Austral\SeoBundle\Index\UrlIndex;
use Austral\SeoBundle\Routing\UrlGenerator;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Translation\TranslatorBagInterface;

/**
 * Austral Seo Optimization Form.
 *
 * The form of the page "SEO optimization" (SeoOptimizationAdmin), on the FormMapper of form-bundle. One context
 * (domain + language), one class of object and one page of PER_PAGE URLs at a time (the size of the form stays under
 * max_input_vars and the memory of the request), chosen on the page ("context", "group" and "page" of the query,
 * checked against the contexts, the classes of the context and the pages; an unknown value gives the default one: the
 * first context in the order of the provider (the position of the domains), whatever the host of the admin; the first
 * class in the order of the navigation of the admin; the first page).
 *
 * The form: the choice of the context in the column on the right (a fieldset "right", when there are several), the
 * choice of the class (buttons of design-bundle, the number of URLs of each class),
 * the pagination (Austral:Pagination), then three tabs (tab component of design-bundle) over the same URLs, a
 * CollectionEmbedField by tab: the titles and the descriptions, the last segments of the paths, the previews of the
 * results of Google (refreshed while the fields of the other tabs are typed). Each row shows the status, the name, the
 * protection (inherited, from the index of the URLs) and the absolute URL of the URL, and the link to the form of its
 * object (else of the URL in the module of the URLs).
 *
 * @phpstan-type GroupArray array{class: string, label: string, count: int}
 * @phpstan-type Selection array{context: UrlContext, contexts: array<string, UrlContext>, groups: array<string, GroupArray>, group: string|null, page: int, pages: int}
 *
 * @template T of object
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class SeoOptimizationForm
{
  /**
   * Name of the form (prefix of the HTML names and of the ids of the fields).
   */
  public const string FORM_NAME = 'seo';

  /**
   * URLs by page.
   */
  public const int PER_PAGE = 100;

  /**
   * Parameter of the query of the key of the context (UrlContext::getKey()).
   */
  public const string PARAMETER_CONTEXT = 'context';

  /**
   * Parameter of the query of the key of the class of object (groups()).
   */
  public const string PARAMETER_GROUP = 'group';

  /**
   * Parameter of the query of the page.
   */
  public const string PARAMETER_PAGE = 'page';

  /**
   * Template of the choice of the context and of the class of object.
   */
  public const string TEMPLATE_SELECTOR = '@AustralSeo/admin/seo-optimization-selector/seo-optimization-selector.html.twig';

  /**
   * Template of the choice of the context, in the column on the right.
   */
  public const string TEMPLATE_CONTEXTS = '@AustralSeo/admin/seo-optimization-contexts/seo-optimization-contexts.html.twig';

  /**
   * Template of the pagination.
   */
  public const string TEMPLATE_PAGINATION = '@AustralSeo/admin/seo-optimization-pagination/seo-optimization-pagination.html.twig';

  /**
   * Template of the choices of the tabs.
   */
  public const string TEMPLATE_TABS = '@AustralSeo/admin/seo-optimization-tabs/seo-optimization-tabs.html.twig';

  /**
   * Template of the information of a row: status, name, protection, absolute URL, link to its form.
   */
  public const string TEMPLATE_ROW = '@AustralSeo/admin/seo-optimization-row/seo-optimization-row.html.twig';

  /**
   * Template of the path of the parent before the last segment of a URL (slot "before" of the field).
   */
  public const string TEMPLATE_PATH_PREFIX = '@AustralSeo/admin/path-prefix/path-prefix.html.twig';

  /**
   * Tab of the browser titles and of the descriptions.
   */
  public const string TAB_TITLES = 'titles';

  /**
   * Tab of the last segments of the paths.
   */
  public const string TAB_URLS = 'urls';

  /**
   * Tab of the previews of the results of Google.
   */
  public const string TAB_GOOGLE = 'google';

  /**
   * Tabs, the first one open.
   */
  public const array TABS = [self::TAB_TITLES, self::TAB_URLS, self::TAB_GOOGLE];

  /**
   * SeoOptimizationForm constructor
   *
   * @param UrlContextProviderInterface  $urlContextProvider
   * @param UrlParameterEntityManager<T> $urlParameterEntityManager
   * @param UrlGenerator<T>              $urlGenerator
   * @param UrlIndex<T>                  $urlIndex
   * @param UrlParameterFields           $urlParameterFields
   * @param FormMapperFactory            $mapperFactory
   * @param FormFactoryInterface         $formFactory
   * @param ModuleFactory                $moduleFactory
   * @param ModuleRegistry               $moduleRegistry
   * @param RoleTree                     $roleTree                  Modules in the order of the navigation
   * @param AdminUrlGenerator            $adminUrls
   * @param AdminUrlContexts             $adminUrlContexts          Contexts that the current user may see
   * @param TranslatorBagInterface       $translator                Catalogues of the translations (labels of the classes)
   * @param class-string                 $urlParameterClass         Entity of the URLs of the application
   * @param list<string>                 $contentLanguages          Languages of the content of the admin (austral_admin.languages.content)
   */
  public function __construct(
    private readonly UrlContextProviderInterface $urlContextProvider,
    private readonly UrlParameterEntityManager $urlParameterEntityManager,
    private readonly UrlGenerator $urlGenerator,
    private readonly UrlIndex $urlIndex,
    private readonly UrlParameterFields $urlParameterFields,
    private readonly FormMapperFactory $mapperFactory,
    private readonly FormFactoryInterface $formFactory,
    private readonly ModuleFactory $moduleFactory,
    private readonly ModuleRegistry $moduleRegistry,
    private readonly RoleTree $roleTree,
    private readonly AdminUrlGenerator $adminUrls,
    private readonly AdminUrlContexts $adminUrlContexts,
    private readonly TranslatorBagInterface $translator,
    private readonly string $urlParameterClass,
    private readonly array $contentLanguages = [],
  ) {
  }

  /**
   * selection
   * The context, the class of object and the page shown, read from the query and checked; the contexts that the user may
   * see (AdminUrlContexts) and the classes of the context (one COUNT query grouped by class) to choose from.
   *
   * @param Request $request
   *
   * @return Selection
   *
   * @throws AccessDeniedHttpException when the user is restricted to no context of the site
   */
  public function selection(Request $request): array
  {
    $contexts = [];
    foreach ($this->adminUrlContexts->all() as $context)
    {
      $contexts[$context->getKey()] = $context;
    }
    // Without a context in the query: the first one (the position of the domains), not the one of the host of the admin
    $contextKey = $this->queryValue($request, self::PARAMETER_CONTEXT, array_keys($contexts)) ?? array_key_first($contexts);
    $context = match (true)
    {
      null !== $contextKey => $contexts[$contextKey],
      $this->adminUrlContexts->isRestricted() => throw new AccessDeniedHttpException('No URL context for the current user.'),
      default => $this->urlContextProvider->getCurrentContext(),
    };

    $groups = $this->groups($this->urlParameterEntityManager->getRepository()?->countByObjectClass($context) ?? []);
    $group = $this->queryValue($request, self::PARAMETER_GROUP, array_keys($groups)) ?? array_key_first($groups);
    $pages = null !== $group ? max(1, (int) ceil($groups[$group]['count'] / self::PER_PAGE)) : 1;
    $page = $this->queryValue($request, self::PARAMETER_PAGE, array_map('strval', range(1, $pages)));

    return [
      'context' => $context,
      'contexts' => $contexts,
      'groups' => $groups,
      'group' => $group,
      'page' => null !== $page ? (int) $page : 1,
      'pages' => $pages,
    ];
  }

  /**
   * rows
   * The URLs of the page, by id, by path (one query; the objects are not loaded): the page shown; for a form sent, the
   * URLs sent (at most PER_PAGE, of the context and of the class shown: an identifier of another context or class, or
   * unknown, is ignored), so that no row is lost when the pages moved since the page was shown.
   *
   * @param Selection $selection
   * @param Request   $request
   *
   * @return array<string, UrlParameterInterface<T>>
   */
  public function rows(array $selection, Request $request): array
  {
    if (null === $selection['group'])
    {
      return [];
    }
    $repository = $this->urlParameterEntityManager->getRepository();
    $objectClass = $selection['groups'][$selection['group']]['class'];
    if ($request->isMethod('POST'))
    {
      $urlParameters = $repository?->selectByIds($selection['context'], $objectClass, $this->submittedIds($request)) ?? [];
    }
    else
    {
      $urlParameters = $repository?->selectByObjectClass($selection['context'], $objectClass, ($selection['page'] - 1) * self::PER_PAGE, self::PER_PAGE) ?? [];
    }
    $rows = [];
    foreach ($urlParameters as $urlParameter)
    {
      $rows[$urlParameter->getId()] = $urlParameter;
    }

    return $rows;
  }

  /**
   * url
   * The URL of the page of the module for a selection, changed by the parameters given.
   *
   * @param Module                $module     The page module
   * @param Selection             $selection
   * @param array<string, scalar> $parameters context, group or page
   *
   * @return string
   */
  public function url(Module $module, array $selection, array $parameters = []): string
  {
    return $this->adminUrls->module($module, ModuleAction::LIST, array_filter($parameters + [
      self::PARAMETER_CONTEXT => $selection['context']->getKey(),
      self::PARAMETER_GROUP => $selection['group'],
      self::PARAMETER_PAGE => $selection['page'],
    ], static fn (mixed $value): bool => null !== $value));
  }

  /**
   * create
   * The form of the page shown: its data are the URLs of the page (Symfony does not read the fields of a form whose data
   * are empty).
   *
   * @param Module                                  $module    The page module
   * @param Request                                 $request
   * @param Selection                               $selection
   * @param array<string, UrlParameterInterface<T>> $rows      The URLs of the page (rows())
   * @param Module|null                             $urlModule The module of the URLs (UrlModuleLocator)
   * @param bool                                    $editable  false: the fields are disabled
   *
   * @return FormInterface<mixed>
   */
  public function create(Module $module, Request $request, array $selection, array $rows, ?Module $urlModule, bool $editable): FormInterface
  {
    $mapper = $this->mapperFactory->create(self::FORM_NAME, null, null, function (FormMapper $mapper) use ($module, $request, $selection, $rows, $urlModule): void {
      $this->configure($mapper, $module, $request, $selection, $rows, $urlModule);
    });

    return $this->formFactory->createNamed($mapper->getName(), AustralFormType::class, $rows, ['mapper' => $mapper, 'disabled' => !$editable]);
  }

  /**
   * configure
   * The choice of the context in a fieldset on the right (the column of the form, when there are several contexts), and
   * the fieldset of the context: the choice of the class, the pagination, then the tabs (a group by tab holding the
   * collection of the URLs of the page with the fields of the tab).
   *
   * @param FormMapper                              $mapper
   * @param Module                                  $module
   * @param Request                                 $request
   * @param Selection                               $selection
   * @param array<string, UrlParameterInterface<T>> $rows
   * @param Module|null                             $urlModule
   *
   * @return void
   */
  private function configure(FormMapper $mapper, Module $module, Request $request, array $selection, array $rows, ?Module $urlModule): void
  {
    $mapper->setTranslationDomain('austral');
    $selector = $this->selector($module, $selection);
    if ([] !== $selector['contexts'])
    {
      $mapper->addFieldset('seoOptimizationContexts', 'fieldset.seoOptimizationContexts', Fieldset::POSITION_RIGHT)
        ->add(TemplateField::create('contexts', self::TEMPLATE_CONTEXTS, [], ['contexts' => $selector['contexts']]));
    }
    $fieldset = $mapper->addFieldset('seoOptimization', 'fieldset.seoOptimization')
      ->setLabelParameters(['%contextName%' => $this->urlContextProvider->getLabel($selection['context'])])
      ->add(TemplateField::create('selector', self::TEMPLATE_SELECTOR, [], ['groups' => $selector['groups']]));
    if ([] === $rows)
    {
      return;
    }
    $pagination = $this->pagination($module, $selection);
    if (null !== $pagination)
    {
      $fieldset->add(TemplateField::create('paginationTop', self::TEMPLATE_PAGINATION, [], $pagination + ['position' => 'top']));
    }

    $submitted = $request->isMethod('POST') ? $request->request->all(self::FORM_NAME) : null;
    $entries = [];
    foreach ([self::TAB_TITLES, self::TAB_URLS] as $tab)
    {
      $entries[$tab] = $this->entries($rows, null === $submitted ? null : (\is_array($submitted[$tab] ?? null) ? $submitted[$tab] : []));
    }
    // The previews have no field: every URL of the page
    $entries[self::TAB_GOOGLE] = $rows;
    $links = $this->links($rows, $urlModule);
    $entryMappers = [
      self::TAB_TITLES => $this->titlesMapper($links),
      self::TAB_URLS => $this->urlsMapper($rows, $links),
      self::TAB_GOOGLE => $this->googleMapper($links, $this->refreshIds($entries)),
    ];

    // The tabs (tab component of design-bundle: data-tabs, data-tab-choice, data-tab)
    $tabs = $fieldset->addGroup('tabs', false)
      ->setDirection(Group::DIRECTION_COLUMN)
      ->setAttr(['data-tabs' => ''])
      ->add(TemplateField::create('tabs', self::TEMPLATE_TABS, [], ['tabs' => self::TABS]));
    foreach (self::TABS as $position => $tab)
    {
      $tabEntries = $entries[$tab];
      $tabs->addGroup($tab, false)
        ->setDirection(Group::DIRECTION_COLUMN)
        ->setAttr(['data-tab' => $tab] + (0 === $position ? ['class' => 'open'] : []))
        ->add(CollectionEmbedField::create($tab, [
          'entry' => ['mapper' => $entryMappers[$tab]],
          'allow' => ['child' => false, 'add' => false, 'delete' => false],
          'getter' => static fn (): array => $tabEntries,
          // The URLs are changed in place by the form
          'setter' => static function (): void {
          },
          // A URL that is not on the page any more is ignored
          'form_options' => ['allow_extra_fields' => true],
        ]));
    }
    if (null !== $pagination)
    {
      $fieldset->add(TemplateField::create('paginationBottom', self::TEMPLATE_PAGINATION, [], $pagination + ['position' => 'bottom']));
    }
  }

  /**
   * selector
   * The choices of the context (when there are several: in the column on the right) and of the class of object, with
   * their URL.
   *
   * @param Module    $module
   * @param Selection $selection
   *
   * @return array{contexts: list<array{label: string, url: string, current: bool}>, groups: list<array{label: string, count: int, url: string, current: bool}>}
   */
  private function selector(Module $module, array $selection): array
  {
    $contexts = [];
    if (\count($selection['contexts']) > 1)
    {
      foreach ($selection['contexts'] as $key => $context)
      {
        $contexts[] = [
          'label' => $this->urlContextProvider->getLabel($context),
          'url' => $this->adminUrls->module($module, ModuleAction::LIST, [self::PARAMETER_CONTEXT => $key]),
          'current' => $key === $selection['context']->getKey(),
        ];
      }
    }
    $groups = [];
    foreach ($selection['groups'] as $key => $group)
    {
      $groups[] = [
        'label' => $group['label'],
        'count' => $group['count'],
        'url' => $this->url($module, $selection, [self::PARAMETER_GROUP => $key, self::PARAMETER_PAGE => 1]),
        'current' => $key === $selection['group'],
      ];
    }

    return ['contexts' => $contexts, 'groups' => $groups];
  }

  /**
   * pagination
   * The variables of Austral:Pagination (a URL by page), null with one page.
   *
   * @param Module    $module
   * @param Selection $selection
   *
   * @return array{current_page: int, total_pages: int, urls: list<string>, previous_url: string|null, next_url: string|null}|null
   */
  private function pagination(Module $module, array $selection): ?array
  {
    if ($selection['pages'] <= 1)
    {
      return null;
    }
    $urls = [];
    for ($page = 1; $page <= $selection['pages']; ++$page)
    {
      $urls[] = $this->url($module, $selection, [self::PARAMETER_PAGE => $page]);
    }

    return [
      'current_page' => $selection['page'],
      'total_pages' => $selection['pages'],
      'urls' => $urls,
      'previous_url' => $urls[$selection['page'] - 2] ?? null,
      'next_url' => $urls[$selection['page']] ?? null,
    ];
  }

  /**
   * submittedIds
   * The identifiers of the URLs sent with fields (collections of the titles and of the URLs), at most PER_PAGE.
   *
   * @param Request $request
   *
   * @return list<string>
   */
  private function submittedIds(Request $request): array
  {
    $submitted = $request->request->all(self::FORM_NAME);
    $ids = [];
    foreach ([self::TAB_TITLES, self::TAB_URLS] as $tab)
    {
      foreach (\is_array($submitted[$tab] ?? null) ? array_keys($submitted[$tab]) : [] as $id)
      {
        $ids[(string) $id] = true;
      }
    }

    return \array_slice(array_map('strval', array_keys($ids)), 0, self::PER_PAGE);
  }

  /**
   * queryValue
   * A value of the query among the values allowed, null when it is missing or unknown.
   *
   * @param Request      $request
   * @param string       $name
   * @param list<string> $allowed
   *
   * @return string|null
   */
  private function queryValue(Request $request, string $name, array $allowed): ?string
  {
    $value = $request->query->get($name);

    return \is_string($value) && \in_array($value, $allowed, true) ? $value : null;
  }

  /**
   * groups
   * The classes of object of a context, in the order of the navigation of the admin (the module of the class nearest
   * to the top of the menu, RoleTree; a class without module at the end): the key of the group (the class, letters,
   * digits and "_"), the class, its label (objectLabel()) and its number of URLs.
   *
   * @param array<string, int> $counts Number of URLs by class (UrlParameterRepository::countByObjectClass())
   *
   * @return array<string, GroupArray>
   */
  private function groups(array $counts): array
  {
    $navigation = [];
    foreach ($this->roleTree->modules() as $position => ['definition' => $definition])
    {
      $navigation[$definition->getPath()] = $position;
    }
    $groups = [];
    $positions = [];
    foreach ($counts as $objectClass => $count)
    {
      $definition = $this->objectDefinition($objectClass, $navigation);
      $groupKey = (string) preg_replace('/[^A-Za-z0-9_]/', '_', $objectClass);
      $groups[$groupKey] = ['class' => $objectClass, 'label' => $this->objectLabel($objectClass, $definition), 'count' => $count];
      $positions[$groupKey] = null !== $definition ? ($navigation[$definition->getPath()] ?? \PHP_INT_MAX) : \PHP_INT_MAX;
    }
    // Stable sort: the classes without module keep the order of the query
    uksort($groups, static fn (string $a, string $b): int => $positions[$a] <=> $positions[$b]);

    return $groups;
  }

  /**
   * objectDefinition
   * The admin module of a class of object nearest to the top of the navigation, null when there is none.
   *
   * @param string             $objectClass
   * @param array<string, int> $navigation  Position of each module in the navigation, by path
   *
   * @return ModuleDefinition|null
   */
  private function objectDefinition(string $objectClass, array $navigation): ?ModuleDefinition
  {
    if ('' === $objectClass)
    {
      return null;
    }
    $found = null;
    foreach ($this->moduleRegistry->findByEntity($objectClass) as $definition)
    {
      if (null === $found || ($navigation[$definition->getPath()] ?? \PHP_INT_MAX) < ($navigation[$found->getPath()] ?? \PHP_INT_MAX))
      {
        $found = $definition;
      }
    }

    return $found;
  }

  /**
   * objectLabel
   * The label of a class of object, never a translation key without translation: the plural name of its module
   * (pages.names.<key>.plural, domain austral) when it is translated, else the name of the module in its
   * configuration, else the short name of the class. The label is translated by the template: a name is kept as it is.
   *
   * @param string                $objectClass
   * @param ModuleDefinition|null $definition  Module of the class (objectDefinition())
   *
   * @return string
   */
  private function objectLabel(string $objectClass, ?ModuleDefinition $definition): string
  {
    if (null !== $definition)
    {
      $key = "pages.names.{$definition->getTranslationKey()}.plural";

      return $this->translator->getCatalogue()->has($key, 'austral') ? $key : $definition->getName();
    }
    $position = strrpos($objectClass, '\\');

    return false !== $position ? substr($objectClass, $position + 1) : $objectClass;
  }

  /**
   * entries
   * The URLs of a collection with fields, by id: all of them for the page; for a form sent, only those sent in this
   * collection (a URL without values sent must not be cleared).
   *
   * @param array<string, UrlParameterInterface<T>> $rows
   * @param array<mixed>|null                       $submitted Values sent for the collection, null for the page
   *
   * @return array<string, UrlParameterInterface<T>>
   */
  private function entries(array $rows, ?array $submitted): array
  {
    if (null === $submitted)
    {
      return $rows;
    }

    return array_intersect_key($rows, $submitted);
  }

  /**
   * refreshIds
   * The ids of the fields of the other tabs that refresh the preview of each URL (ids of Symfony: the name of the form,
   * of the collection, the id of the URL and the name of the field, joined by "_").
   *
   * @param array<string, array<string, UrlParameterInterface<T>>> $entries URLs of each tab
   *
   * @return array<string, array<string, string>>
   */
  private function refreshIds(array $entries): array
  {
    $fields = [self::TAB_URLS => ['pathLast'], self::TAB_TITLES => ['seoTitle', 'seoDescription']];
    $ids = [];
    foreach ($fields as $tab => $names)
    {
      foreach (array_keys($entries[$tab] ?? []) as $id)
      {
        foreach ($names as $name)
        {
          $ids[$id][$name] = self::FORM_NAME."_{$tab}_{$id}_{$name}";
        }
      }
    }

    return $ids;
  }

  /**
   * titlesMapper
   * The mapper of a row of the tab of the titles: the browser title and the description, with the counter of their
   * characters.
   *
   * @param array<string, array{url: string|null, edit_url: string|null, protected: bool}> $links Links of the rows (links())
   *
   * @return FormMapper
   */
  private function titlesMapper(array $links): FormMapper
  {
    $entryMapper = $this->entryMapper($links);
    $this->fieldsGroup($entryMapper)
      ->add($this->urlParameterFields->seoTitleField())
      ->add($this->urlParameterFields->seoDescriptionField());

    return $entryMapper;
  }

  /**
   * urlsMapper
   * The mapper of a row of the tab of the URLs: the last segment of the path, after the path of its parent (read only).
   *
   * @param array<string, UrlParameterInterface<T>>                                        $rows
   * @param array<string, array{url: string|null, edit_url: string|null, protected: bool}> $links Links of the rows (links())
   *
   * @return FormMapper
   */
  private function urlsMapper(array $rows, array $links): FormMapper
  {
    // The paths of the parents as saved (a form sent with errors shows the values sent)
    $prefixes = [];
    foreach ($rows as $id => $urlParameter)
    {
      $prefixes[$id] = $this->parentPath($urlParameter);
    }
    $entryMapper = $this->entryMapper($links);
    $this->fieldsGroup($entryMapper)
      ->add($this->urlParameterFields->pathLastField([
        'before' => ['template' => self::TEMPLATE_PATH_PREFIX, 'parameters' => ['prefixes' => $prefixes]],
      ]));

    return $entryMapper;
  }

  /**
   * googleMapper
   * The mapper of a row of the tab of the results of Google: the preview of the form of a URL, refreshed by the fields
   * of the same URL in the other tabs.
   *
   * @param array<string, array{url: string|null, edit_url: string|null, protected: bool}> $links      Links of the rows (links())
   * @param array<string, array<string, string>>                                           $refreshIds Ids of the fields of the other tabs by id of URL (refreshIds())
   *
   * @return FormMapper
   */
  private function googleMapper(array $links, array $refreshIds): FormMapper
  {
    $entryMapper = $this->entryMapper($links);
    $this->fieldsGroup($entryMapper)
      ->add(TemplateField::create('googleVisualisation', UrlParameterFields::TEMPLATE_GOOGLE_PREVIEW, [], ['refresh_ids' => $refreshIds]));

    return $entryMapper;
  }

  /**
   * entryMapper
   * The mapper of a row (a URL): its information on the left, the group of the fields of the tab on the right.
   *
   * @param array<string, array{url: string|null, edit_url: string|null, protected: bool}> $links Links of the rows (links())
   *
   * @return FormMapper
   */
  private function entryMapper(array $links): FormMapper
  {
    $entryMapper = new FormMapper('urlParameter', $this->urlParameterClass);
    $entryMapper->setDefaultFieldsetWrapped(false)
      ->addGroup('row', false)
        ->setDirection(Group::DIRECTION_ROW)
        ->addGroup('infos', false)
          ->setDirection(Group::DIRECTION_COLUMN)
          ->setSize(Group::SIZE_COL_4)
          ->add(TemplateField::create('urlParameterInfos', self::TEMPLATE_ROW, [], ['rows' => $links]));

    return $entryMapper;
  }

  /**
   * fieldsGroup
   * The group of the fields of a tab in the row of a URL.
   *
   * @param FormMapper $entryMapper
   *
   * @return Group
   */
  private function fieldsGroup(FormMapper $entryMapper): Group
  {
    return $entryMapper->addGroup('row', false)
      ->addGroup('fields', false)
      ->setDirection(Group::DIRECTION_COLUMN)
      ->setSize(Group::SIZE_COL_8);
  }

  /**
   * links
   * The links of the rows, by id of URL: the absolute URL of the page, its protection (inherited, from the index of the
   * URLs: one read by context), and the form of its object in the first module of its class without variants when the
   * user can edit there, else the form of the URL in the module of the URLs when the user can edit there, else none.
   *
   * @param array<string, UrlParameterInterface<T>> $rows
   * @param Module|null                             $urlModule
   *
   * @return array<string, array{url: string|null, edit_url: string|null, protected: bool}>
   */
  private function links(array $rows, ?Module $urlModule): array
  {
    $urlEditable = null !== $urlModule && $urlModule->isGranted(ModuleAction::EDIT);
    $objectModules = [];
    $links = [];
    foreach ($rows as $id => $urlParameter)
    {
      $objectClass = (string) $urlParameter->getObjectClass();
      if (!\array_key_exists($objectClass, $objectModules))
      {
        $objectModules[$objectClass] = $this->objectModule($objectClass);
      }
      $objectModule = $objectModules[$objectClass];
      $editUrl = null;
      if (null !== $objectModule && null !== $urlParameter->getObjectId())
      {
        $parameters = ['id' => $urlParameter->getObjectId()];
        if (\in_array($urlParameter->getLanguage(), $this->contentLanguages, true))
        {
          $parameters['language'] = $urlParameter->getLanguage();
        }
        $editUrl = $this->adminUrls->module($objectModule, ModuleAction::EDIT, $parameters);
      }
      elseif ($urlEditable)
      {
        $editUrl = $this->adminUrls->object($urlModule, ModuleAction::EDIT, $urlParameter);
      }
      $objectId = $urlParameter->getObjectId();
      $links[$id] = [
        'url' => $this->urlGenerator->generate($urlParameter, [], null, UrlGeneratorInterface::ABSOLUTE_URL),
        'edit_url' => $editUrl,
        'protected' => null !== $objectId && true === $this->urlIndex->find($objectClass, $objectId, $urlParameter->getContext())?->isProtected(),
      ];
    }

    return $links;
  }

  /**
   * objectModule
   * The first entity module of a class without variants (their keys are not known without the object) where the user
   * can edit, null when there is none.
   *
   * @param string $objectClass
   *
   * @return Module|null
   */
  private function objectModule(string $objectClass): ?Module
  {
    if ('' === $objectClass)
    {
      return null;
    }
    foreach ($this->moduleRegistry->findByEntity($objectClass) as $definition)
    {
      if ($definition->hasVariants())
      {
        continue;
      }
      $module = $this->moduleFactory->create($definition);
      if ($module->isGranted(ModuleAction::EDIT))
      {
        return $module;
      }
    }

    return null;
  }

  /**
   * parentPath
   * The path of the parent of a URL with its separator ("services/" for "services/contact"), "" at the root (the same
   * rule as UrlParameterGenerator::parentPath(), private there).
   *
   * @param UrlParameterInterface<T> $urlParameter
   *
   * @return string
   */
  private function parentPath(UrlParameterInterface $urlParameter): string
  {
    $path = $urlParameter->getPath();
    $pathLast = (string) $urlParameter->getPathLast();
    if ('' !== $pathLast && str_ends_with($path, $pathLast))
    {
      return substr($path, 0, -\strlen($pathLast));
    }
    $position = strrpos($path, '/');

    return false !== $position ? substr($path, 0, $position + 1) : '';
  }
}

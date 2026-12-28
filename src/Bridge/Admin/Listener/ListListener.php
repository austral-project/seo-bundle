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

namespace Austral\SeoBundle\Bridge\Admin\Listener;

use Austral\AdminBundle\Event\FilterAdminEvent;
use Austral\AdminBundle\Event\ListAdminEvent;
use Austral\AdminBundle\Module\Module;
use Austral\AdminBundle\Module\ModuleAction;
use Austral\AdminBundle\Page\ListUrlStore;
use Austral\AdminBundle\Routing\AdminUrlGenerator;
use Austral\Contracts\Entity\EntityInterface;
use Austral\Contracts\Enum\PublicationStatus;
use Austral\ListBundle\Column\ChoicesColumn;
use Austral\ListBundle\Column\TemplateColumn;
use Austral\SeoBundle\Bridge\Admin\AdminUrlContexts;
use Austral\SeoBundle\Bridge\Admin\Filter\UrlStatusFilter;
use Austral\SeoBundle\Bridge\Admin\UrlModuleLocator;
use Austral\SeoBundle\Bridge\Admin\UrlParameterFields;
use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Context\UrlContextProviderInterface;
use Austral\SeoBundle\Entity\Interfaces\UrlParameterInterface;
use Austral\SeoBundle\EntityManager\UrlParameterEntityManager;
use Austral\SeoBundle\Index\IndexedUrl;
use Austral\SeoBundle\Index\UrlIndex;
use Austral\SeoBundle\Mapping\UrlObjectRegistry;

/**
 * Austral List Listener.
 *
 * The lists of the objects with a URL, in every module:
 * - austral.admin.list.configure: one column of the status of their URL by context (from the index of the URLs,
 *   without query by row), changed from the list as in 3.1 by the toggle action of the module of the URLs (the
 *   module of the entity of the URLs whose Admin is UrlParameterAdmin, UrlModuleLocator) when the user has its
 *   right, then back to the list where it was changed (ListUrlStore::BACK_PARAMETER); read only when this module
 *   is not found or without the right. In the page of the list of a translated entity with two languages of the
 *   content or more (ListAdminEvent::getLanguagesColumn() of admin-bundle), no column by context: the status of the
 *   URL in each language is given to the column of the languages (LanguagesColumn::setStatus()), changed the same way,
 *   and this column takes the place of the columns of the status. The URL of an object in a language: the one of its
 *   context of this language in the site of the current context (the domain of the admin), else in its first site
 *   (UrlContextProviderInterface::getObjectContexts()). A column of the protection of their URLs (picto of the
 *   protected contexts), always shown;
 * - austral.admin.filter.configure: the filter on the status of their URLs.
 *
 * @template T of object
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ListListener
{
  /**
   * Prefix of the name of the column of the status of the URLs of a context.
   */
  public const string COLUMN_STATUS_PREFIX = 'urlStatus_';

  /**
   * Template of the column of the protection.
   */
  public const string TEMPLATE_ACCESS = '@AustralSeo/admin/url-access-column/url-access-column.html.twig';

  /**
   * ListListener constructor
   *
   * @param UrlObjectRegistry<T>         $urlObjectRegistry
   * @param UrlIndex<T>                  $urlIndex
   * @param UrlContextProviderInterface  $urlContextProvider
   * @param UrlParameterEntityManager<T> $urlParameterEntityManager
   * @param UrlParameterFields           $urlParameterFields
   * @param UrlModuleLocator             $urlModuleLocator
   * @param AdminUrlGenerator            $adminUrls
   * @param AdminUrlContexts             $adminUrlContexts
   */
  public function __construct(
    private readonly UrlObjectRegistry $urlObjectRegistry,
    private readonly UrlIndex $urlIndex,
    private readonly UrlContextProviderInterface $urlContextProvider,
    private readonly UrlParameterEntityManager $urlParameterEntityManager,
    private readonly UrlParameterFields $urlParameterFields,
    private readonly UrlModuleLocator $urlModuleLocator,
    private readonly AdminUrlGenerator $adminUrls,
    private readonly AdminUrlContexts $adminUrlContexts,
  ) {
  }

  /**
   * listConfigure
   * Listener of austral.admin.list.configure.
   *
   * @param ListAdminEvent $event
   *
   * @return void
   */
  public function listConfigure(ListAdminEvent $event): void
  {
    if (!$this->hasUrl($event->getModule()->getEntityClass()))
    {
      return;
    }
    $urlModule = $this->urlModuleLocator->find();
    $granted = null !== $urlModule && $urlModule->isGranted(ModuleAction::TOGGLE);
    $mapper = $event->getMapper();
    // After the toggle, back to this list (page, filters) and not to the list of the URLs
    $back = $event->getRequest()->getRequestUri();
    $languagesColumn = $event->getLanguagesColumn();
    if (null !== $languagesColumn)
    {
      // The context of an object in a language, once by object and language
      $objectContexts = [];
      foreach ($languagesColumn->getLanguages() as $language)
      {
        $context = function (object $item) use ($language, &$objectContexts): ?UrlContext {
          $key = spl_object_id($item).'_'.$language;
          if (!\array_key_exists($key, $objectContexts))
          {
            $objectContexts[$key] = $this->languageContext($item, $language);
          }

          return $objectContexts[$key];
        };
        $languagesColumn->setStatus($language, $this->statusColumn(self::COLUMN_STATUS_PREFIX.$language, 'fields.urlStatus.entitled', $context, $granted ? $urlModule : null, $back));
      }
      // In place of the columns of the status, unless the Admin placed it
      if (!$mapper->has($languagesColumn->getName()))
      {
        $mapper->add($languagesColumn);
      }
    }
    else
    {
      $contexts = $this->adminUrlContexts->all();
      foreach ($contexts as $context)
      {
        // One context: the column of the 3.1
        $label = \count($contexts) > 1 ? $this->urlContextProvider->getLabel($context) : 'fields.urlStatus.entitled';
        $mapper->add($this->statusColumn(self::COLUMN_STATUS_PREFIX.preg_replace('/[^A-Za-z0-9_]/', '_', $context->getKey()), $label, static fn (): UrlContext => $context, $granted ? $urlModule : null, $back));
      }
    }
    $mapper->add(new TemplateColumn('urlAccess', [
      'label' => 'fields.urlAccess.entitled',
      'template' => self::TEMPLATE_ACCESS,
      'getter' => $this->protections(...),
    ]));
  }

  /**
   * filterConfigure
   * Listener of austral.admin.filter.configure.
   *
   * @param FilterAdminEvent $event
   *
   * @return void
   */
  public function filterConfigure(FilterAdminEvent $event): void
  {
    $entityClass = $event->getModule()->getEntityClass();
    if (null === $entityClass || !$this->hasUrl($entityClass))
    {
      return;
    }
    $urlParameterEntityManager = $this->urlParameterEntityManager;
    $event->getMapper()->filter()->add(new UrlStatusFilter('urlStatus', [
      'object_ids' => static fn (array $statuses): array => $urlParameterEntityManager->getRepository()?->selectObjectIdsByStatus($entityClass, $statuses) ?? [],
    ]));
  }

  /**
   * statusColumn
   * The column of the status of the URL of an object in a context (a column of the list, or the status of a language
   * of the column of the languages): its value read in the index of the URLs, changed by the toggle action of the
   * module of the URLs when it is given (the user has its right), for an object with a URL in the context only.
   *
   * @param string                              $name
   * @param string                              $label
   * @param \Closure(object): (UrlContext|null) $context   The context of an object, null when it has none
   * @param Module|null                         $urlModule The module of the URLs, null: read only
   * @param string                              $back      URL of the list where the status is changed
   *
   * @return ChoicesColumn
   */
  private function statusColumn(string $name, string $label, \Closure $context, ?Module $urlModule, string $back): ChoicesColumn
  {
    return new ChoicesColumn($name, [
      'label' => $label,
      'getter' => fn (object $item): ?PublicationStatus => $this->indexedUrl($item, $context($item))?->getStatus(),
      'choices' => $this->urlParameterFields->statusChoices(),
      'url' => null !== $urlModule ? fn (object $item, mixed $value): string => $this->toggleUrl($urlModule, $context($item), $item, $value, $back) : null,
      'granted' => fn (object|array|null $item = null): bool => null !== $urlModule && \is_object($item) && null !== $this->indexedUrl($item, $context($item)),
    ]);
  }

  /**
   * languageContext
   * The context of the URL of an object in a language: among its contexts (getObjectContexts(), every context for an
   * object that is not an entity), the one of the site of the current context, else the first one; null when it has
   * no URL in this language.
   *
   * @param object $item
   * @param string $language
   *
   * @return UrlContext|null
   */
  private function languageContext(object $item, string $language): ?UrlContext
  {
    $contexts = $item instanceof EntityInterface ? $this->urlContextProvider->getObjectContexts($item) : $this->urlContextProvider->getContexts();
    $domainId = $this->urlContextProvider->getCurrentContext()->domainId;
    $found = null;
    foreach ($contexts as $context)
    {
      if ($context->language !== $language)
      {
        continue;
      }
      if ($context->domainId === $domainId)
      {
        return $context;
      }
      $found ??= $context;
    }

    return $found;
  }

  /**
   * indexedUrl
   * The URL of an object in a context, from the index of the URLs; null without context.
   *
   * @param object          $item
   * @param UrlContext|null $context
   *
   * @return IndexedUrl|null
   */
  private function indexedUrl(object $item, ?UrlContext $context): ?IndexedUrl
  {
    return null !== $context ? $this->urlIndex->findByObject($item, $context) : null;
  }

  /**
   * toggleUrl
   * The URL of the toggle action of the module of the URLs that sets the status of the URL of an object in a context
   * ("" without URL: the column is not granted for this object), then back to the list where it was changed.
   *
   * @param Module          $urlModule
   * @param UrlContext|null $context
   * @param object          $item
   * @param mixed           $value
   * @param string          $back      URL of the list where the status is changed
   *
   * @return string
   */
  private function toggleUrl(Module $urlModule, ?UrlContext $context, object $item, mixed $value, string $back): string
  {
    $indexedUrl = $this->indexedUrl($item, $context);

    return null !== $indexedUrl ? $this->adminUrls->toggle($urlModule, $indexedUrl, 'status', $value, [ListUrlStore::BACK_PARAMETER => $back]) : '';
  }

  /**
   * protections
   * The protected URLs of an object, by context.
   *
   * @param object $object
   *
   * @return list<array{label: string}>
   */
  private function protections(object $object): array
  {
    $protections = [];
    foreach ($this->adminUrlContexts->all() as $context)
    {
      if (true === $this->urlIndex->findByObject($object, $context)?->isProtected())
      {
        $protections[] = ['label' => $this->urlContextProvider->getLabel($context)];
      }
    }

    return $protections;
  }

  /**
   * hasUrl
   * Whether the entities of a module have a URL (the URLs themselves excluded).
   *
   * @param string|null $entityClass
   *
   * @return bool
   */
  private function hasUrl(?string $entityClass): bool
  {
    return null !== $entityClass && !is_a($entityClass, UrlParameterInterface::class, true) && $this->urlObjectRegistry->isMapped($entityClass);
  }
}

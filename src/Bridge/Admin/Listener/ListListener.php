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
use Austral\AdminBundle\Module\ModuleFactory;
use Austral\AdminBundle\Module\ModuleRegistry;
use Austral\AdminBundle\Routing\AdminUrlGenerator;
use Austral\Contracts\Enum\PublicationStatus;
use Austral\ListBundle\Column\ChoicesColumn;
use Austral\ListBundle\Column\TemplateColumn;
use Austral\SeoBundle\Bridge\Admin\Filter\UrlStatusFilter;
use Austral\SeoBundle\Bridge\Admin\UrlParameterAdmin;
use Austral\SeoBundle\Bridge\Admin\UrlParameterFields;
use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Context\UrlContextProviderInterface;
use Austral\SeoBundle\Entity\Interfaces\UrlParameterInterface;
use Austral\SeoBundle\EntityManager\UrlParameterEntityManager;
use Austral\SeoBundle\Index\UrlIndex;
use Austral\SeoBundle\Mapping\UrlObjectRegistry;

/**
 * Austral List Listener.
 *
 * The lists of the objects with a URL, in every module:
 * - austral.admin.list.configure: one column of the status of their URL by context (from the index of the URLs,
 *   without query by row), changed from the list as in 3.1 by the toggle action of the module of the URLs (the
 *   module of the entity of the URLs whose Admin is UrlParameterAdmin, whatever its path) when the user has its
 *   right; read only when this module is not found or without the right. A column of the protection of their URLs
 *   (picto of the protected contexts), always shown;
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
   * @param ModuleFactory                $moduleFactory
   * @param ModuleRegistry               $moduleRegistry
   * @param AdminUrlGenerator            $adminUrls
   * @param class-string                 $urlParameterClass         Entity of the URLs of the application
   */
  public function __construct(
    private readonly UrlObjectRegistry $urlObjectRegistry,
    private readonly UrlIndex $urlIndex,
    private readonly UrlContextProviderInterface $urlContextProvider,
    private readonly UrlParameterEntityManager $urlParameterEntityManager,
    private readonly UrlParameterFields $urlParameterFields,
    private readonly ModuleFactory $moduleFactory,
    private readonly ModuleRegistry $moduleRegistry,
    private readonly AdminUrlGenerator $adminUrls,
    private readonly string $urlParameterClass,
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
    $urlModule = $this->urlModule();
    $granted = null !== $urlModule && $urlModule->isGranted(ModuleAction::TOGGLE);
    $contexts = $this->urlContextProvider->getContexts();
    $mapper = $event->getMapper();
    foreach ($contexts as $context)
    {
      $mapper->add(new ChoicesColumn(self::COLUMN_STATUS_PREFIX.preg_replace('/[^A-Za-z0-9_]/', '_', $context->getKey()), [
        // One context: the column of the 3.1
        'label' => \count($contexts) > 1 ? $this->urlContextProvider->getLabel($context) : 'fields.urlStatus.entitled',
        'getter' => fn (object $item): ?PublicationStatus => $this->urlIndex->findByObject($item, $context)?->getStatus(),
        'choices' => $this->urlParameterFields->statusChoices(),
        'url' => $granted ? fn (object $item, mixed $value): string => $this->toggleUrl($urlModule, $context, $item, $value) : null,
        'granted' => fn (object|array|null $item = null): bool => $granted && \is_object($item) && null !== $this->urlIndex->findByObject($item, $context),
      ]));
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
   * urlModule
   * The admin module of the URLs: the first module of the entity of the URLs whose Admin is UrlParameterAdmin, null
   * when there is none (disabled).
   *
   * @return Module|null
   */
  private function urlModule(): ?Module
  {
    foreach ($this->moduleRegistry->findByEntity($this->urlParameterClass) as $definition)
    {
      $adminId = $definition->getAdminId();
      if (null !== $adminId && is_a($adminId, UrlParameterAdmin::class, true))
      {
        return $this->moduleFactory->create($definition);
      }
    }

    return null;
  }

  /**
   * toggleUrl
   * The URL of the toggle action of the module of the URLs that sets the status of the URL of an object in a context
   * ("" without URL: the column is not granted for this object).
   *
   * @param Module     $urlModule
   * @param UrlContext $context
   * @param object     $item
   * @param mixed      $value
   *
   * @return string
   */
  private function toggleUrl(Module $urlModule, UrlContext $context, object $item, mixed $value): string
  {
    $indexedUrl = $this->urlIndex->findByObject($item, $context);

    return null !== $indexedUrl ? $this->adminUrls->toggle($urlModule, $indexedUrl, 'status', $value) : '';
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
    foreach ($this->urlContextProvider->getContexts() as $context)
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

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
use Austral\AdminBundle\Event\FilterAdminEvent;
use Austral\AdminBundle\Event\FormAdminEvent;
use Austral\AdminBundle\Event\ListAdminEvent;
use Austral\AdminBundle\Event\QueryAdminEvent;
use Austral\Contracts\Enum\PublicationStatus;
use Austral\FilterBundle\Filter\EnumFilter;
use Austral\FilterBundle\Filter\SearchFilter;
use Austral\ListBundle\Column\ChoicesColumn;
use Austral\ListBundle\Column\DateColumn;
use Austral\ListBundle\Column\ValueColumn;
use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Context\UrlContextProviderInterface;
use Austral\SeoBundle\Enum\UrlAccess;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\HttpFoundation\Request;

/**
 * Austral Url Parameter Admin.
 *
 * Module seo/url: the tree of the URLs (a flat list when it is filtered), a section by context (domain + language),
 * the status changed from the list,
 * and the form of a URL (SEO, search engines, social networks, protection). The URLs are created and deleted with their
 * objects only: no creation, copy or deletion in the module.
 *
 * @template T of object
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class UrlParameterAdmin extends Admin
{
  /**
   * Parameter of the query holding the filters (option "parameter" of the FilterMapper of filter-bundle, its default
   * value, used by admin-bundle).
   */
  public const string FILTER_PARAMETER = 'filters';

  /**
   * UrlParameterAdmin constructor
   *
   * @param UrlContextProviderInterface $urlContextProvider
   * @param UrlTree<T>                  $urlTree
   * @param UrlParameterFields          $urlParameterFields
   * @param AdminUrlContexts            $adminUrlContexts
   */
  public function __construct(
    private readonly UrlContextProviderInterface $urlContextProvider,
    private readonly UrlTree $urlTree,
    private readonly UrlParameterFields $urlParameterFields,
    private readonly AdminUrlContexts $adminUrlContexts,
  ) {
  }

  /**
   * {@inheritDoc}
   */
  public function configureQuery(QueryAdminEvent $event): void
  {
    // The URLs of the contexts of the user only, whatever the page (list, form, quick edit...)
    $this->adminUrlContexts->restrict($event->getQueryBuilder(), $event->getRootAlias());
    if ($event->is(QueryAdminEvent::CONTEXT_LIST) || $event->is(QueryAdminEvent::CONTEXT_EXPORT))
    {
      $event->getQueryBuilder()->orderBy($event->getRootAlias().'.path', 'ASC');
    }
  }

  /**
   * {@inheritDoc}
   */
  public function configureListMapper(ListAdminEvent $event): void
  {
    // A filter or a search shows the URLs found at every level: a flat list
    $filtered = $this->isFiltered($event->getRequest());
    foreach ($this->adminUrlContexts->all() as $context)
    {
      $event->addSection($this->sectionName($context), $this->urlContextProvider->getLabel($context), function (QueryBuilder $queryBuilder, string $alias) use ($context, $filtered): void {
        $queryBuilder->andWhere("{$alias}.language = :austral_seo_language")->setParameter('austral_seo_language', $context->language);
        if (null === $context->domainId)
        {
          $queryBuilder->andWhere("{$alias}.domainId IS NULL");
        }
        else
        {
          $queryBuilder->andWhere("{$alias}.domainId = :austral_seo_domain_id")->setParameter('austral_seo_domain_id', $context->domainId);
        }
        if (!$filtered)
        {
          $rootIds = $this->urlTree->getRootIds($context);
          $queryBuilder->andWhere("{$alias}.id IN (:austral_seo_root_ids)")->setParameter('austral_seo_root_ids', [] !== $rootIds ? $rootIds : ['']);
        }
      }, 0);
    }
    $toggle = $event->toggle('status');
    $mapper = $event->getMapper();
    if (!$filtered)
    {
      $urlTree = $this->urlTree;
      $mapper->children(static fn (object $urlParameter): array => $urlTree->getChildren($urlParameter));
    }
    $mapper
      ->add(new ValueColumn('name'))
      ->add(new ValueColumn('path', ['label' => 'fields.pathLast.entitled', 'format' => static fn (mixed $path): string => '/'.(\is_string($path) ? $path : '')]))
      ->add(new ChoicesColumn('status', [
        'choices' => $this->urlParameterFields->statusChoices(),
        'url' => $toggle['url'],
        'granted' => $toggle['granted'],
      ]))
      ->add(new ChoicesColumn('access', [
        'label' => 'fields.access.entitled',
        'choices' => [
          UrlAccess::Public->value => 'choices.access.public',
          UrlAccess::Protected->value => ['label' => 'choices.access.protected', 'picto' => 'austral-picto/lock'],
        ],
      ]))
      ->add(new DateColumn('updated', ['date_format' => 'd/m/Y']));
  }

  /**
   * {@inheritDoc}
   */
  public function configureFilterMapper(FilterAdminEvent $event): void
  {
    $event->getMapper()->filter()
      ->add(new SearchFilter('search', ['properties' => ['name', 'path', 'seoTitle']]))
      ->add(new EnumFilter('status', ['label' => 'fields.status.entitled', 'enum' => PublicationStatus::class, 'label_prefix' => 'choices.status.']));
  }

  /**
   * {@inheritDoc}
   */
  public function configureFormMapper(FormAdminEvent $event): void
  {
    $this->urlParameterFields->configure($event->getMapper(), true, false);
  }

  /**
   * isFiltered
   * Whether the list is filtered: a value in the parameter of the filters of filter-bundle (FILTER_PARAMETER).
   *
   * @param Request $request
   *
   * @return bool
   */
  private function isFiltered(Request $request): bool
  {
    $filters = $request->query->all(self::FILTER_PARAMETER);
    $hasValue = static function (mixed $value) use (&$hasValue): bool {
      if (\is_array($value))
      {
        foreach ($value as $one)
        {
          if ($hasValue($one))
          {
            return true;
          }
        }

        return false;
      }

      return null !== $value && '' !== $value;
    };

    return $hasValue($filters);
  }

  /**
   * sectionName
   * The name of the section of a context (letters, digits and "_").
   *
   * @param UrlContext $context
   *
   * @return string
   */
  private function sectionName(UrlContext $context): string
  {
    return 'context_'.preg_replace('/[^A-Za-z0-9_]/', '_', $context->getKey());
  }
}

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
use Austral\FilterBundle\Filter\BooleanFilter;
use Austral\FilterBundle\Filter\SearchFilter;
use Austral\FormBundle\Field\SelectField;
use Austral\FormBundle\Field\SwitcherField;
use Austral\FormBundle\Field\SwitchField;
use Austral\FormBundle\Field\TextField;
use Austral\FormBundle\Layout\Fieldset;
use Austral\ListBundle\Column\SwitchColumn;
use Austral\ListBundle\Column\ValueColumn;
use Austral\SeoBundle\Context\UrlContextProviderInterface;
use Austral\SeoBundle\Entity\Interfaces\RedirectionInterface;
use Austral\SeoBundle\Validator\AllowedDomain;
use Austral\SeoBundle\Validator\UrlDestinationRules;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Austral Redirection Admin.
 *
 * Module seo/redirection: the redirections of a context (domain + language) to a path of the same context or to an
 * absolute URL of an allowed domain (AllowedDomain), never to its own source; only a redirection 410 has no destination.
 * The automatic redirections are created by the generation of the URLs; a root user sees whether a redirection is
 * automatic.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class RedirectionAdmin extends Admin
{
  /**
   * RedirectionAdmin constructor
   *
   * @param AuthorizationCheckerInterface $authorizationChecker
   * @param UrlContextProviderInterface   $urlContextProvider
   * @param AdminUrlContexts              $adminUrlContexts
   */
  public function __construct(
    private readonly AuthorizationCheckerInterface $authorizationChecker,
    private readonly UrlContextProviderInterface $urlContextProvider,
    private readonly AdminUrlContexts $adminUrlContexts,
  ) {
  }

  /**
   * {@inheritDoc}
   */
  public function configureQuery(QueryAdminEvent $event): void
  {
    // The redirections of the contexts of the user only, whatever the page (list, form...)
    $this->adminUrlContexts->restrict($event->getQueryBuilder(), $event->getRootAlias());
    if ($event->is(QueryAdminEvent::CONTEXT_LIST) || $event->is(QueryAdminEvent::CONTEXT_EXPORT))
    {
      $event->getQueryBuilder()->orderBy($event->getRootAlias().'.urlSource', 'ASC');
    }
  }

  /**
   * {@inheritDoc}
   */
  public function configureListMapper(ListAdminEvent $event): void
  {
    $urlContextProvider = $this->urlContextProvider;
    $toggle = $event->toggle('isActive');
    $event->getMapper()
      ->add(new ValueColumn('urlSource'))
      ->add(new ValueColumn('urlDestination'))
      ->add(new ValueColumn('statusCode'))
      ->add(new ValueColumn('context', [
        'label' => 'fields.context.entitled',
        'getter' => static fn (RedirectionInterface $redirection): string => $urlContextProvider->getLabel($redirection->getContext()),
      ]))
      ->add(new SwitchColumn('isActive', ['url' => $toggle['url'], 'granted' => $toggle['granted']]))
      ->add(new SwitchColumn('isAutoGenerate'));
  }

  /**
   * {@inheritDoc}
   */
  public function configureFilterMapper(FilterAdminEvent $event): void
  {
    $event->getMapper()->filter()
      ->add(new SearchFilter('search', ['properties' => ['urlSource', 'urlDestination']]))
      ->add(new BooleanFilter('isActive'));
  }

  /**
   * {@inheritDoc}
   */
  public function configureFormMapper(FormAdminEvent $event): void
  {
    $mapper = $event->getMapper();
    $mapper->addFieldset('right', false, Fieldset::POSITION_RIGHT)
      ->add(SwitcherField::create('isActive', [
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
      ]));

    $mapper->addFieldset('generalInformation', 'fieldset.generalInformation')
      ->add(TextField::create('urlSource', ['required' => true, 'constraints' => [new NotBlank()]]))
      ->add(TextField::create('urlDestination', [
        'constraints' => [
          new AllowedDomain(),
          new Callback(fn (mixed $urlDestination, ExecutionContextInterface $context) => $this->validateDestination($urlDestination, $context, $event)),
        ],
        // The homepage is saved as an empty path: shown "/", not as a destination missing
        'getter' => static fn (RedirectionInterface $redirection): ?string => '' === $redirection->getUrlDestination() ? '/' : $redirection->getUrlDestination(),
        'setter' => static function (RedirectionInterface $redirection, mixed $urlDestination): void {
          $redirection->setUrlDestination(\is_string($urlDestination) ? $urlDestination : null);
        },
      ]))
      ->add(SelectField::create('statusCode', array_combine(
        array_map(strval(...), RedirectionInterface::STATUS_CODES),
        RedirectionInterface::STATUS_CODES,
      ), [
        'required' => true,
        // The codes are shown as they are (not translation keys)
        'form_options' => ['choice_translation_domain' => false],
      ]))
      ->add($this->contextField());

    $isRoot = $this->authorizationChecker->isGranted('ROLE_ROOT');
    $mapper->addFieldset('admin', 'fieldset.admin')
      ->setVisible($isRoot)
      ->add(SwitchField::create('isAutoGenerate', ['visible' => $isRoot]));
  }

  /**
   * validateDestination
   * A destination is required, another path than the source of the redirection, but for a redirection 410 (never
   * followed). The source and the status code are already set on the redirection by the form.
   *
   * @param mixed                     $urlDestination Value of the field
   * @param ExecutionContextInterface $context
   * @param FormAdminEvent            $event
   *
   * @return void
   */
  private function validateDestination(mixed $urlDestination, ExecutionContextInterface $context, FormAdminEvent $event): void
  {
    $redirection = $event->getObject();
    if (!$redirection instanceof RedirectionInterface || RedirectionInterface::STATUS_CODE_GONE === $redirection->getStatusCode())
    {
      return;
    }
    if (!\is_string($urlDestination) || '' === $urlDestination)
    {
      $context->buildViolation('austral_seo.redirection.destination_required')->addViolation();
    }
    elseif (UrlDestinationRules::isSamePath((string) $redirection->getUrlSource(), $urlDestination))
    {
      $context->buildViolation('austral_seo.redirection.same_path')->addViolation();
    }
  }

  /**
   * contextField
   * The context of the redirection (domain + language), chosen among the contexts of the site that the user may see.
   *
   * @return SelectField
   */
  private function contextField(): SelectField
  {
    $contexts = [];
    foreach ($this->adminUrlContexts->all() as $context)
    {
      $contexts[$context->getKey()] = $context;
    }
    $choices = [];
    foreach ($contexts as $key => $context)
    {
      $choices[$this->urlContextProvider->getLabel($context)] = $key;
    }

    return SelectField::create('context', $choices, [
      'label' => 'fields.context.entitled',
      'required' => true,
      'form_options' => ['choice_translation_domain' => false],
      'getter' => static fn (RedirectionInterface $redirection): string => $redirection->getIsCreate() && [] !== $contexts ? (string) array_key_first($contexts) : $redirection->getContext()->getKey(),
      'setter' => static function (RedirectionInterface $redirection, mixed $key) use ($contexts): void {
        $context = \is_string($key) ? ($contexts[$key] ?? null) : null;
        if (null !== $context)
        {
          $redirection->setDomainId($context->domainId)->setLanguage($context->language);
        }
      },
    ]);
  }
}

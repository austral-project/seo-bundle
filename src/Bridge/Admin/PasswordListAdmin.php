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
use Austral\FilterBundle\Filter\SearchFilter;
use Austral\FormBundle\Field\CollectionEmbedField;
use Austral\FormBundle\Field\DateField;
use Austral\FormBundle\Field\PasswordField;
use Austral\FormBundle\Field\SwitchField;
use Austral\FormBundle\Field\TextField;
use Austral\FormBundle\Mapper\FormMapper;
use Austral\ListBundle\Column\DateColumn;
use Austral\ListBundle\Column\ValueColumn;
use Austral\SeoBundle\Entity\Interfaces\PasswordInterface;
use Austral\SeoBundle\Entity\Interfaces\PasswordListInterface;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Austral Password List Admin.
 *
 * Module seo/password-list: the lists of passwords of the protected URLs. A password is saved hashed: the field is
 * empty in the form, a value replaces the password.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class PasswordListAdmin extends Admin
{
  /**
   * PasswordListAdmin constructor
   *
   * @param class-string $passwordClass Entity of the passwords of the application
   */
  public function __construct(private readonly string $passwordClass)
  {
  }

  /**
   * {@inheritDoc}
   */
  public function configureQuery(QueryAdminEvent $event): void
  {
    if ($event->is(QueryAdminEvent::CONTEXT_LIST) || $event->is(QueryAdminEvent::CONTEXT_EXPORT))
    {
      $event->getQueryBuilder()->orderBy($event->getRootAlias().'.name', 'ASC');
    }
  }

  /**
   * {@inheritDoc}
   */
  public function configureListMapper(ListAdminEvent $event): void
  {
    $event->getMapper()
      ->add(new ValueColumn('name', ['label' => 'fields.namePasswordList.entitled']))
      ->add(new ValueColumn('passwords', [
        'label' => 'fields.passwords.entitled',
        'align' => ValueColumn::ALIGN_RIGHT,
        'getter' => static fn (PasswordListInterface $passwordList): int => $passwordList->getPasswords()->count(),
      ]))
      ->add(new DateColumn('updated', ['date_format' => 'd/m/Y']));
  }

  /**
   * {@inheritDoc}
   */
  public function configureFilterMapper(FilterAdminEvent $event): void
  {
    $event->getMapper()->filter()->add(new SearchFilter('search', ['properties' => ['name']]));
  }

  /**
   * {@inheritDoc}
   */
  public function configureFormMapper(FormAdminEvent $event): void
  {
    $passwordMapper = new FormMapper('password', $this->passwordClass);
    $passwordMapper->addFieldset('password', false)
      ->add(TextField::create('label', ['required' => true, 'constraints' => [new NotBlank()], 'form_options' => ['empty_data' => '']]))
      ->add(PasswordField::create('plainPassword', [
        'label' => 'fields.password.entitled',
        'helper' => 'fields.password.information',
        'repeat' => false,
        'match' => null,
        'auto_constraints' => false,
        'getter' => static fn (): ?string => null,
        'setter' => static function (PasswordInterface $password, mixed $value): void {
          $password->setPlainPassword(\is_string($value) ? $value : null);
        },
      ]))
      ->add(SwitchField::create('isActive'))
      ->add(DateField::create('expiresAt'));

    $event->getMapper()->addFieldset('generalInformation', 'fieldset.generalInformation')
      ->add(TextField::create('name', ['label' => 'fields.namePasswordList.entitled', 'required' => true, 'constraints' => [new NotBlank()], 'form_options' => ['empty_data' => '']]))
      ->add(CollectionEmbedField::create('passwords', [
        'button' => 'button.new.password',
        'entry' => ['mapper' => $passwordMapper],
        'allow' => ['child' => false, 'add' => true, 'delete' => true],
        'form_options' => ['by_reference' => false],
      ]));
  }
}

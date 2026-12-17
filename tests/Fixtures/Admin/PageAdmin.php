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

namespace Austral\SeoBundle\Tests\Fixtures\Admin;

use Austral\AdminBundle\Admin\Admin;
use Austral\AdminBundle\Event\FormAdminEvent;
use Austral\AdminBundle\Event\ListAdminEvent;
use Austral\FormBundle\Field\EntityField;
use Austral\FormBundle\Field\TextField;
use Austral\ListBundle\Column\ValueColumn;
use Austral\SeoBundle\Tests\Fixtures\Entity\Page;

/**
 * Admin of the test module "pages": the objects with a URL, whose form gets the SEO of seo-bundle.
 */
final class PageAdmin extends Admin
{
  /**
   * {@inheritDoc}
   */
  public function configureListMapper(ListAdminEvent $event): void
  {
    $event->getMapper()->add(new ValueColumn('name'));
  }

  /**
   * {@inheritDoc}
   */
  public function configureFormMapper(FormAdminEvent $event): void
  {
    $event->getMapper()
      ->add(TextField::create('name', ['required' => true, 'form_options' => ['empty_data' => '']]))
      ->add(EntityField::create('parent', Page::class, ['choice_label' => 'name', 'required' => false]));
  }
}

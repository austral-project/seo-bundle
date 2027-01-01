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
use Austral\AdminBundle\Event\PageAdminEvent;
use Austral\AdminBundle\Module\ModuleAction;
use Austral\AdminBundle\Page\ContentLanguageView;
use Austral\AdminBundle\Page\FormPage;
use Austral\AdminBundle\Routing\AdminUrlGenerator;
use Austral\FormBundle\Handler\FormHandler;
use Austral\FormBundle\Handler\FormResult;
use Austral\SeoBundle\Entity\Interfaces\UrlParameterInterface;
use Austral\SeoBundle\EntityManager\UrlParameterEntityManager;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * Austral Seo Optimization Admin.
 *
 * Page module seo/seo ("SEO optimization", as in 3.1): the titles, the descriptions and the last segments of the paths
 * of the URLs, one context, one class of object and one page at a time, in one form (SeoOptimizationForm) saved by one
 * button: the URLs changed are saved by the entity manager of the URLs, and their last segments made again by the
 * generator in the flush (unique in the context, sub-pages, automatic redirections: DoctrineListener).
 *
 * Rights: the module has the security key of the module of the URLs (its role opens the page); a change needs the
 * right to edit in the module of the URLs, the form is read only without it (no button "save", a POST is refused).
 * A form with errors answers 422. A form cut by max_input_vars (the PHP limit of the values of a request) is refused
 * with a message, before its CSRF token is checked.
 *
 * @template T of object
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class SeoOptimizationAdmin extends Admin
{
  /**
   * Title of the page (domain austral).
   */
  public const string TITLE = 'pages.names.seoSeo.singular';

  /**
   * Message of a form cut by max_input_vars (domain austral).
   */
  public const string MESSAGE_TOO_MANY_FIELDS = 'seoOptimization.flash.tooManyFields';

  /**
   * SeoOptimizationAdmin constructor
   *
   * @param SeoOptimizationForm<T>       $seoOptimizationForm
   * @param UrlParameterEntityManager<T> $urlParameterEntityManager
   * @param UrlModuleLocator             $urlModuleLocator
   * @param FormHandler                  $formHandler
   * @param AdminUrlGenerator            $adminUrls
   */
  public function __construct(
    private readonly SeoOptimizationForm $seoOptimizationForm,
    private readonly UrlParameterEntityManager $urlParameterEntityManager,
    private readonly UrlModuleLocator $urlModuleLocator,
    private readonly FormHandler $formHandler,
    private readonly AdminUrlGenerator $adminUrls,
  ) {
  }

  /**
   * index
   * The page of the module: the form of the URLs of the context, of the class and of the page chosen, saved and
   * redirected to the same page, else rendered by the template of the forms of admin-bundle.
   *
   * @param PageAdminEvent $event
   *
   * @return void
   *
   * @throws AccessDeniedException when the form is sent without the right to edit in the module of the URLs
   */
  public function index(PageAdminEvent $event): void
  {
    $request = $event->getRequest();
    $urlModule = $this->urlModuleLocator->find();
    $editable = null !== $urlModule && $urlModule->isGranted(ModuleAction::EDIT);
    if ($request->isMethod('POST') && !$editable)
    {
      throw new AccessDeniedException('The URLs are changed with the right to edit in the module of the URLs.');
    }
    $selection = $this->seoOptimizationForm->selection($request);
    $pageUrl = $this->seoOptimizationForm->url($event->getModule(), $selection);
    if ($request->isMethod('POST') && $this->isCut($request))
    {
      FormPage::flash($request, 'error', self::MESSAGE_TOO_MANY_FIELDS);
      $event->setResponse(new RedirectResponse($pageUrl));

      return;
    }

    $rows = $this->seoOptimizationForm->rows($selection, $request);
    // The values changed by the form, before it is sent: only the URLs changed are saved
    $snapshot = $this->snapshot($rows);
    $form = $this->seoOptimizationForm->create($event->getModule(), $request, $selection, $rows, $urlModule, $editable);
    $result = $this->formHandler->process($form, $request, function () use ($rows, $snapshot): void {
      $this->save($rows, $snapshot);
    });

    if ($result->isSaved())
    {
      FormPage::flash($request, 'success', 'flash.saved');
      $event->setResponse(new RedirectResponse($pageUrl));

      return;
    }
    if (FormResult::STATUS_INVALID === $result->getStatus())
    {
      FormPage::flash($request, 'error', 'flash.invalid');
      $event->setStatus(Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    $view = $form->createView();
    ContentLanguageView::mark($view, ContentLanguageView::language($selection['context']->language, $request->getLocale()));
    $event->setTemplate(FormPage::TEMPLATE)->addVars([
      'form' => $view,
      'object' => null,
      'create' => false,
      'title' => null,
      'heading' => self::TITLE,
      'actions' => [],
      'cancel_url' => null !== $urlModule ? $this->adminUrls->module($urlModule) : null,
      'save' => $editable,
      'save_back' => false,
      'languages' => false,
    ]);
  }

  /**
   * isCut
   * Whether the values sent reach max_input_vars: PHP dropped the values after the limit (the CSRF token among them).
   *
   * @param Request $request
   *
   * @return bool
   */
  private function isCut(Request $request): bool
  {
    $max = (int) \ini_get('max_input_vars');
    // PHP counts the values, not the arrays holding them
    $count = 0;
    $values = $request->request->all();
    array_walk_recursive($values, static function () use (&$count): void {
      ++$count;
    });

    return $max > 0 && $count >= $max;
  }

  /**
   * snapshot
   * The values of the fields of the page of each URL, by id (values()).
   *
   * @param array<string, UrlParameterInterface<T>> $rows
   *
   * @return array<string, list<?string>>
   */
  private function snapshot(array $rows): array
  {
    return array_map($this->values(...), $rows);
  }

  /**
   * values
   * The values of a URL changed by the page: the title, the description and the last segment of the path.
   *
   * @param UrlParameterInterface<T> $urlParameter
   *
   * @return list<?string>
   */
  private function values(UrlParameterInterface $urlParameter): array
  {
    return [$urlParameter->getSeoTitle(), $urlParameter->getSeoDescription(), $urlParameter->getPathLast()];
  }

  /**
   * save
   * Saves the URLs changed by the form in one flush: the generator makes their paths again in it (DoctrineListener).
   *
   * @param array<string, UrlParameterInterface<T>> $rows
   * @param array<string, list<?string>>            $snapshot Values before the form (snapshot())
   *
   * @return void
   */
  private function save(array $rows, array $snapshot): void
  {
    foreach ($rows as $id => $urlParameter)
    {
      if ($this->values($urlParameter) !== ($snapshot[$id] ?? null))
      {
        $this->urlParameterEntityManager->update($urlParameter, false);
      }
    }
    $this->urlParameterEntityManager->flush();
  }
}

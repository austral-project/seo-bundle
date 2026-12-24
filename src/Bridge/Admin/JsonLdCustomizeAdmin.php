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
use Austral\AdminBundle\Page\FormPage;
use Austral\AdminBundle\Routing\AdminUrlGenerator;
use Austral\AdminBundle\Security\CsrfGuard;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * Austral Json Ld Customize Admin.
 *
 * Action "customize" of the structured data by default (#[JsonLd]) listed by the module "Structured data": a page
 * module child of that module, without navigation nor tile (its button is in the list of the module, on each default
 * not customized yet), with the roles of that module (security_key).
 * - POST only (else 405), CSRF token of the admin checked here (else 403), right "create" of the module "Structured
 *   data" (else 403): copies the default named by the URL (class and type, one of JsonLdDefaults::rows() not
 *   customized) as a mapping of the module for its class and every domain, its texts in the current language, then
 *   opens its form; an unknown or already customized default goes back to the list with a message.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class JsonLdCustomizeAdmin extends Admin
{
  /**
   * Parameter of the URL: the class of the default.
   */
  public const string PARAMETER_CLASS = 'class';

  /**
   * Parameter of the URL: the type of the default.
   */
  public const string PARAMETER_TYPE = 'type';

  /**
   * JsonLdCustomizeAdmin constructor
   *
   * @param JsonLdDefaults      $jsonLdDefaults
   * @param JsonLdModuleLocator $jsonLdModuleLocator
   * @param AdminUrlGenerator   $adminUrls
   * @param CsrfGuard           $csrf
   */
  public function __construct(
    private readonly JsonLdDefaults $jsonLdDefaults,
    private readonly JsonLdModuleLocator $jsonLdModuleLocator,
    private readonly AdminUrlGenerator $adminUrls,
    private readonly CsrfGuard $csrf,
  ) {
  }

  /**
   * index
   * Copies a default as a mapping of the module "Structured data" (POST).
   *
   * @param PageAdminEvent $event
   *
   * @return void
   *
   * @throws AccessDeniedHttpException when the CSRF token of the admin is missing or wrong
   * @throws AccessDeniedException     without the right to create in the module of the structured data
   */
  public function index(PageAdminEvent $event): void
  {
    $request = $event->getRequest();
    if (!$request->isMethod('POST'))
    {
      $event->setResponse(new Response('', Response::HTTP_METHOD_NOT_ALLOWED, ['Allow' => 'POST']));

      return;
    }
    $this->csrf->check($request);
    $module = $this->jsonLdModuleLocator->find();
    if (null === $module || !$module->isGranted(ModuleAction::CREATE))
    {
      throw new AccessDeniedException('A default is customized with the right to create in the module of the structured data.');
    }
    $key = $request->query->getString(self::PARAMETER_CLASS).'|'.$request->query->getString(self::PARAMETER_TYPE);
    $row = $this->jsonLdDefaults->rows()[$key] ?? null;
    if (null === $row || null !== $row['mapping'])
    {
      FormPage::flash($request, 'error', 'json_ld.default.flash.unknown');
      $event->setResponse(new RedirectResponse($this->adminUrls->module($module)));

      return;
    }
    $mapping = $this->jsonLdDefaults->customize($row['class'], $row['row'], $module->getLanguage() ?? $request->getLocale());
    FormPage::flash($request, 'success', 'json_ld.default.flash.customized');
    $event->setResponse(new RedirectResponse($module->isGranted(ModuleAction::EDIT) ? $this->adminUrls->object($module, ModuleAction::EDIT, $mapping) : $this->adminUrls->module($module)));
  }
}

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

namespace Austral\SeoBundle\Bridge\Admin\QuickEdit;

use Austral\AdminBundle\QuickEdit\QuickEditObject;
use Austral\AdminBundle\QuickEdit\QuickEditObjectProviderInterface;
use Austral\SeoBundle\Routing\UrlResolver;
use Symfony\Component\HttpFoundation\Request;

/**
 * Austral Url Quick Edit Object Provider.
 *
 * The object of the URL displayed by a page of the website (UrlResolver::setRequestUrlParameter()), for the button of its
 * quick edit (component Austral:QuickEdit of admin-bundle), in the language of the URL. The URL is given to the form: its
 * SEO is the only one shown (Listener\FormListener::formQuickConfigure()).
 *
 * @template T of object
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class UrlQuickEditObjectProvider implements QuickEditObjectProviderInterface
{
  /**
   * Parameter of the query of the form: the id of the URL displayed.
   */
  public const string PARAMETER_URL = 'url';

  /**
   * UrlQuickEditObjectProvider constructor
   *
   * @param UrlResolver<T> $urlResolver
   */
  public function __construct(private readonly UrlResolver $urlResolver)
  {
  }

  /**
   * {@inheritDoc}
   */
  public function getQuickEditObject(Request $request): ?QuickEditObject
  {
    $urlParameter = $this->urlResolver->getRequestUrlParameter($request);
    $object = null !== $urlParameter ? $this->urlResolver->resolveObject($urlParameter) : null;

    return null !== $object ? new QuickEditObject($object, $urlParameter->getLanguage(), [self::PARAMETER_URL => $urlParameter->getId()]) : null;
  }
}

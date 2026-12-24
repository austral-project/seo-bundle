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

use Austral\AdminBundle\Event\FormAdminEvent;
use Austral\Contracts\Action\Action;
use Austral\Contracts\Entity\EntityInterface;
use Austral\Contracts\Enum\PublicationStatus;
use Austral\FormBundle\Field\CollectionEmbedField;
use Austral\FormBundle\Field\TemplateField;
use Austral\FormBundle\Layout\Fieldset;
use Austral\FormBundle\Mapper\FormMapper;
use Austral\SeoBundle\Bridge\Admin\JsonLdObjectLink;
use Austral\SeoBundle\Bridge\Admin\UrlParameterFields;
use Austral\SeoBundle\Context\UrlContextProviderInterface;
use Austral\SeoBundle\Entity\Interfaces\TreePageInterface;
use Austral\SeoBundle\Entity\Interfaces\UrlParameterInterface;
use Austral\SeoBundle\Generator\UrlParameterGenerator;
use Austral\SeoBundle\Mapping\UrlObjectRegistry;
use Austral\SeoBundle\Routing\UrlGenerator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Austral Form Listener.
 *
 * The SEO of the forms of the objects with a URL, in every module (austral.admin.form.configure), as in 3.1:
 * - the status of the URLs in the column on the right (the global status when the object has several URLs: it
 *   changes all of them, empty when they differ); the parent of the object is checked there (an object of every
 *   domain only belongs to an object of every domain: UrlContextProviderInterface::isAllowedParent()), with an error
 *   in the form, before the generation refuses it;
 * - for an object already saved, a fieldset "Structured data" in the column on the right, once for the object (not
 *   by URL): the link to its structured data in the module "Structured data" and the number of types enabled
 *   (JsonLdObjectLink: the list filtered on the object, only with the right to see that module); the structured data
 *   themselves are only set in the module;
 * - a fieldset by URL (by context): SEO, search engines, social networks, protection (UrlParameterFields);
 * - the keys of the internal links in the configuration of the developers (root);
 * - a button "go to the page" by published URL.
 * The URLs that do not exist yet are prepared by the generator and saved with the object
 * (austral.admin.form.save_before).
 *
 * @template T of object
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class FormListener
{
  /**
   * Template of the keys of the internal links.
   */
  public const string TEMPLATE_LINK_KEYS = '@AustralSeo/admin/link-keys/link-keys.html.twig';

  /**
   * Message of a parent refused by the provider of the URL contexts (domain "validators").
   */
  public const string MESSAGE_PARENT_NOT_ALLOWED = 'austral_seo.tree_page.parent_not_allowed';

  /**
   * FormListener constructor
   *
   * @param UrlParameterGenerator<T>      $urlParameterGenerator
   * @param UrlObjectRegistry<T>          $urlObjectRegistry
   * @param UrlParameterFields            $urlParameterFields
   * @param UrlGenerator<T>               $urlGenerator
   * @param UrlContextProviderInterface   $urlContextProvider
   * @param EntityManagerInterface        $entityManager
   * @param AuthorizationCheckerInterface $authorizationChecker
   * @param class-string                  $urlParameterClass     Entity of the URLs of the application
   * @param JsonLdObjectLink|null         $jsonLdObjectLink      Link to the structured data of the object (none: no link)
   */
  public function __construct(
    private readonly UrlParameterGenerator $urlParameterGenerator,
    private readonly UrlObjectRegistry $urlObjectRegistry,
    private readonly UrlParameterFields $urlParameterFields,
    private readonly UrlGenerator $urlGenerator,
    private readonly UrlContextProviderInterface $urlContextProvider,
    private readonly EntityManagerInterface $entityManager,
    private readonly AuthorizationCheckerInterface $authorizationChecker,
    private readonly string $urlParameterClass,
    private readonly ?JsonLdObjectLink $jsonLdObjectLink = null,
  ) {
  }

  /**
   * formConfigure
   * Listener of austral.admin.form.configure.
   *
   * @param FormAdminEvent $event
   *
   * @return void
   */
  public function formConfigure(FormAdminEvent $event): void
  {
    $object = $event->getObject();
    if (!$object instanceof EntityInterface || $object instanceof UrlParameterInterface || !$this->urlObjectRegistry->isMapped($object))
    {
      return;
    }
    $urlParameters = array_values($this->urlParameterGenerator->prepare($object));
    if ([] === $urlParameters)
    {
      return;
    }
    $isMultiple = \count($urlParameters) > 1;
    $mapper = $event->getMapper();

    $mapper->addDevFieldset()
      ->setVisible($this->authorizationChecker->isGranted('ROLE_ROOT'))
      ->add(TemplateField::create('urlParameterLinks', self::TEMPLATE_LINK_KEYS, [], [
        'linkKey' => $this->urlObjectRegistry->getObjectClass($object).':'.$object->getId(),
        'urlParameters' => $urlParameters,
      ]));

    $mapper->addFieldset('right', false, Fieldset::POSITION_RIGHT)
      ->add($this->urlParameterFields->statusField('urlParameterStatus', [
        'label' => $isMultiple ? 'fields.statusGlobal.entitled' : 'fields.status.entitled',
        'required' => !$isMultiple,
        'getter' => static function () use ($urlParameters): ?PublicationStatus {
          $statuses = array_unique(array_map(static fn (UrlParameterInterface $urlParameter): string => $urlParameter->getStatus()->value, $urlParameters));

          return 1 === \count($statuses) ? PublicationStatus::from((string) reset($statuses)) : null;
        },
        'setter' => static function (object $object, mixed $status) use ($urlParameters): void {
          if ($status instanceof PublicationStatus)
          {
            foreach ($urlParameters as $urlParameter)
            {
              $urlParameter->setStatus($status);
            }
          }
        },
        'constraints' => [new Callback(callback: function (mixed $value, ExecutionContextInterface $context) use ($object): void {
          if (!$this->isAllowedParent($object))
          {
            $context->buildViolation(self::MESSAGE_PARENT_NOT_ALLOWED)->setTranslationDomain('validators')->addViolation();
          }
        })],
      ]), 1000);

    // The structured data of the object: one fieldset in the column on the right, under the status (not by URL)
    if (!$event->isCreate())
    {
      $this->jsonLdObjectLink?->configure($mapper, $this->urlObjectRegistry->getObjectClass($object), (string) $object->getId(), $urlParameters);
    }

    $entryMapper = new FormMapper('urlParameter', $this->urlParameterClass);
    $this->urlParameterFields->configure($entryMapper, $isMultiple, $isMultiple);
    $mapper->addFieldset('urlParameter', false, Fieldset::POSITION_NONE)
      ->add(CollectionEmbedField::create('urlParameters', [
        'entry' => ['mapper' => $entryMapper],
        'allow' => ['child' => false, 'add' => false, 'delete' => false],
        'getter' => static fn (): array => $urlParameters,
        // The URLs are changed in place by the form
        'setter' => static function (): void {
        },
      ]));

    foreach ($urlParameters as $position => $urlParameter)
    {
      if (!$urlParameter->getIsCreate() && $urlParameter->isPublished())
      {
        $mapper->addAction(new Action("goTo_{$urlParameter->getId()}", [
          'label' => 'actions.goTo',
          'url' => $this->urlGenerator->generate($urlParameter, [], null, UrlGeneratorInterface::ABSOLUTE_URL),
          'picto' => 'austral-picto/corner-forward',
          'target' => '_blank',
          'is_internal' => false,
        ]), 99 + $position);
      }
    }
  }

  /**
   * formSaveBefore
   * Listener of austral.admin.form.save_before: the new URLs prepared for the form are saved with the object, and
   * generated with it even when the object did not change.
   *
   * @param FormAdminEvent $event
   *
   * @return void
   */
  public function formSaveBefore(FormAdminEvent $event): void
  {
    $object = $event->getObject();
    if (!$object instanceof EntityInterface)
    {
      return;
    }
    foreach ($this->urlParameterGenerator->getPendingRows($object) as $urlParameter)
    {
      $this->entityManager->persist($urlParameter);
    }
  }

  /**
   * isAllowedParent
   * Whether the parents of an object (TreePageInterface, one by domain) are allowed by the provider of the contexts.
   *
   * @param EntityInterface<T> $object
   *
   * @return bool
   */
  private function isAllowedParent(EntityInterface $object): bool
  {
    if (!$object instanceof TreePageInterface)
    {
      return true;
    }
    $domainIds = [];
    foreach ($this->urlContextProvider->getObjectContexts($object) as $context)
    {
      $domainIds[$context->domainId ?? ''] = $context->domainId;
    }
    foreach ($domainIds as $domainId)
    {
      $parent = $object->getTreePageParent($domainId);
      if (null !== $parent && $parent !== $object && !$this->urlContextProvider->isAllowedParent($object, $parent))
      {
        return false;
      }
    }

    return true;
  }
}

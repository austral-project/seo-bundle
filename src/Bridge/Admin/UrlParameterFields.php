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

use Austral\Contracts\Enum\PublicationStatus;
use Austral\FormBundle\Field\EntityField;
use Austral\FormBundle\Field\SwitcherField;
use Austral\FormBundle\Field\SwitchField;
use Austral\FormBundle\Field\TemplateField;
use Austral\FormBundle\Field\TextareaField;
use Austral\FormBundle\Field\TextField;
use Austral\FormBundle\Field\UploadField;
use Austral\FormBundle\Layout\Fieldset;
use Austral\FormBundle\Layout\Group;
use Austral\FormBundle\Mapper\FormMapper;
use Austral\SeoBundle\Configuration\SeoConfiguration;
use Austral\SeoBundle\Context\UrlContextProviderInterface;
use Austral\SeoBundle\Entity\Interfaces\UrlParameterInterface;
use Austral\SeoBundle\Enum\UrlAccess;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * Austral Url Parameter Fields.
 *
 * The fields of a URL in the forms of the admin, as in 3.1: the SEO of the page (status, preview of the result of
 * Google, last segment of the path, title and description with the counter of their characters), the search engines
 * (index, follow, sitemap, canonical), the sharing on the social networks and the protection (access, password
 * lists: changed only with the role ROLE_SEO_PROTECTION or ROLE_ROOT, read only otherwise). Used by the form of the
 * module of the URLs, by the SEO of the forms of the objects with a URL (FormListener) and by the page "SEO
 * optimization" (SeoOptimizationForm).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class UrlParameterFields
{
  /**
   * Template of the preview of the result of Google.
   */
  public const string TEMPLATE_GOOGLE_PREVIEW = '@AustralSeo/admin/google-preview/google-preview.html.twig';

  /**
   * Template of the counter of the characters of a field (component counter of design-bundle).
   */
  public const string TEMPLATE_COUNTER = '@AustralSeo/admin/character-counter/character-counter.html.twig';

  /**
   * Role of the users who change the protection of a URL (ROLE_ROOT always does).
   */
  public const string ROLE_PROTECTION = 'ROLE_SEO_PROTECTION';

  /**
   * UrlParameterFields constructor
   *
   * @param SeoConfiguration              $seoConfiguration
   * @param UrlContextProviderInterface   $urlContextProvider
   * @param AuthorizationCheckerInterface $authorizationChecker
   * @param class-string                  $passwordListClass    Entity of the password lists of the application
   */
  public function __construct(
    private readonly SeoConfiguration $seoConfiguration,
    private readonly UrlContextProviderInterface $urlContextProvider,
    private readonly AuthorizationCheckerInterface $authorizationChecker,
    private readonly string $passwordListClass,
  ) {
  }

  /**
   * configure
   * Adds the fieldset of the URL to the mapper of a URL.
   *
   * @param FormMapper $mapper
   * @param bool       $withStatus true to add the status of the URL to the fieldset
   * @param bool       $byContext  true for a URL among others: the label is the one of its context, the fieldset is collapsed
   *
   * @return void
   */
  public function configure(FormMapper $mapper, bool $withStatus, bool $byContext): void
  {
    $fieldset = $mapper->addFieldset('seoParameters', $byContext ? 'fieldset.urlParametersConfigurationByDomain' : 'fieldset.urlParametersConfiguration')
      ->setCollapse($byContext);
    if ($byContext)
    {
      $urlContextProvider = $this->urlContextProvider;
      $fieldset->setLabelParametersResolver(static fn (Fieldset $fieldset, ?object $urlParameter): array => [
        '%domainName%' => $urlParameter instanceof UrlParameterInterface ? $urlContextProvider->getLabel($urlParameter->getContext()) : '',
      ]);
    }

    $seo = $fieldset->addGroup('seo', 'groups.seo')->setDirection(Group::DIRECTION_COLUMN);
    if ($withStatus)
    {
      $seo->add($this->statusField('status', ['required' => true]));
    }
    $seo->add(TemplateField::create('googleVisualisation', self::TEMPLATE_GOOGLE_PREVIEW))
      ->add($this->pathLastField())
      ->add($this->seoTitleField())
      ->add($this->seoDescriptionField());

    $fieldset->addGroup('robots', 'groups.robots')
      ->setDirection(Group::DIRECTION_COLUMN)
      ->addGroup('robotsSwitches', false)
        ->setStyle(Group::STYLE_CARD)
        ->add(SwitchField::create('isIndex', ['helper' => 'fields.isIndex.information']))
        ->add(SwitchField::create('isFollow', ['helper' => 'fields.isFollow.information']))
        ->add(SwitchField::create('inSitemap', ['helper' => 'fields.inSitemap.information']))
      ->end()
      ->add(TextField::create('seoCanonical'));

    $fieldset->addGroup('social_network', 'groups.social_network')
      ->setDirection(Group::DIRECTION_COLUMN)
      ->add(TextField::create('socialTitle', ['attr' => ['autocomplete' => 'off']]))
      ->addGroup('social_network_content', false)
        ->addGroup('social_network_content_image', false)
          ->setDirection(Group::DIRECTION_COLUMN)
          ->setSize(Group::SIZE_COL_6)
          ->add(UploadField::create('socialImage'))
        ->end()
        ->addGroup('social_network_content_description', false)
          ->setDirection(Group::DIRECTION_COLUMN)
          ->setSize(Group::SIZE_COL_6)
          ->add(TextareaField::create('socialDescription', TextareaField::HEIGHT_AUTO, ['attr' => ['autocomplete' => 'off']]))
        ->end()
      ->end();

    $this->addProtection($fieldset);
  }

  /**
   * configureQuick
   * Adds the main fields of the URL to the mapper of the quick edit opened from the website (Listener\FormListener): the
   * status, the title and the description, index and follow, and the protection.
   *
   * @param FormMapper $mapper
   *
   * @return void
   */
  public function configureQuick(FormMapper $mapper): void
  {
    $fieldset = $mapper->addFieldset('seoParameters', 'fieldset.urlParametersConfiguration');
    $fieldset->addGroup('seo', 'groups.seo')
      ->setDirection(Group::DIRECTION_COLUMN)
      ->add($this->statusField('status', ['required' => true]))
      ->add(TemplateField::create('googleVisualisation', self::TEMPLATE_GOOGLE_PREVIEW))
      ->add($this->seoTitleField())
      ->add($this->seoDescriptionField());

    $fieldset->addGroup('robots', 'groups.robots')
      ->setDirection(Group::DIRECTION_COLUMN)
      ->addGroup('robotsSwitches', false)
        ->setStyle(Group::STYLE_CARD)
        ->add(SwitchField::create('isIndex', ['helper' => 'fields.isIndex.information']))
        ->add(SwitchField::create('isFollow', ['helper' => 'fields.isFollow.information']));

    $this->addProtection($fieldset);
  }

  /**
   * pathLastField
   * The last segment of the path of a URL.
   *
   * @param array<string, mixed> $options Options added to the field (e.g. the slot "before")
   *
   * @return TextField
   */
  public function pathLastField(array $options = []): TextField
  {
    return TextField::create('pathLast', $options + ['attr' => ['autocomplete' => 'off'], 'auto_constraints' => false, 'form_options' => ['empty_data' => '']]);
  }

  /**
   * seoTitleField
   * The browser title of a URL, with the counter of its characters (nb_characters.ref_title).
   *
   * @return TextField
   */
  public function seoTitleField(): TextField
  {
    return TextField::create('seoTitle', [
      'attr' => ['autocomplete' => 'off'],
      'after' => $this->counter((int) $this->seoConfiguration->get('nb_characters.ref_title', 70)),
    ]);
  }

  /**
   * seoDescriptionField
   * The description of a URL, with the counter of its characters (nb_characters.ref_description).
   *
   * @return TextareaField
   */
  public function seoDescriptionField(): TextareaField
  {
    return TextareaField::create('seoDescription', TextareaField::HEIGHT_AUTO, [
      'attr' => ['autocomplete' => 'off'],
      'after' => $this->counter((int) $this->seoConfiguration->get('nb_characters.ref_description', 150)),
    ]);
  }

  /**
   * canChangeProtection
   * Whether the user changes the protection of the URLs (ROLE_SEO_PROTECTION or ROLE_ROOT).
   *
   * @return bool
   */
  public function canChangeProtection(): bool
  {
    return $this->authorizationChecker->isGranted(self::ROLE_PROTECTION) || $this->authorizationChecker->isGranted('ROLE_ROOT');
  }

  /**
   * statusField
   * The choice of the status of a URL, in the colors of the statuses.
   *
   * @param string               $name
   * @param array<string, mixed> $options
   *
   * @return SwitcherField
   */
  public function statusField(string $name, array $options = []): SwitcherField
  {
    return SwitcherField::create($name, [
      'choices.status.'.PublicationStatus::Unpublished->value => ['value' => PublicationStatus::Unpublished, 'colors' => [
        'backgroundHighlight' => 'var(--color-2-10)',
        'colorChecked' => 'var(--color-2-md)',
        'colorHover' => 'var(--color-2-md)',
      ]],
      'choices.status.'.PublicationStatus::Draft->value => ['value' => PublicationStatus::Draft, 'colors' => [
        'backgroundHighlight' => 'var(--others-info-warning-lg)',
        'colorChecked' => 'var(--others-info-warning-sg)',
        'colorHover' => 'var(--others-info-warning-sg)',
      ]],
      'choices.status.'.PublicationStatus::Published->value => ['value' => PublicationStatus::Published, 'colors' => [
        'backgroundHighlight' => 'var(--others-info-succes-lg)',
        'colorChecked' => 'var(--others-info-succes-sg)',
        'colorHover' => 'var(--others-info-succes-sg)',
      ]],
    ], $options + ['label' => 'fields.status.entitled']);
  }

  /**
   * statusChoices
   * The statuses of a URL for a ChoicesColumn (module of the URLs, lists of the objects with a URL): value => its
   * translation key, its color (published: success, draft: warning, unpublished: neutral) and a confirmation before
   * the URL is unpublished.
   *
   * @return array<string, array{label: string, status: string, confirm: bool}>
   */
  public function statusChoices(): array
  {
    $choices = [];
    foreach (PublicationStatus::cases() as $status)
    {
      $choices[$status->value] = [
        'label' => "choices.status.{$status->value}",
        'status' => match ($status)
        {
          PublicationStatus::Published => 'success',
          PublicationStatus::Draft => 'warning',
          PublicationStatus::Unpublished => 'neutral',
        },
        'confirm' => PublicationStatus::Unpublished === $status,
      ];
    }

    return $choices;
  }

  /**
   * counter
   * The slot of the counter of the characters left of a field (component counter of design-bundle).
   *
   * @param int $max Characters advised
   *
   * @return array{template: string, parameters: array<string, int>}
   */
  public function counter(int $max): array
  {
    return ['template' => self::TEMPLATE_COUNTER, 'parameters' => ['max' => $max]];
  }

  /**
   * addProtection
   * Adds the group of the protection (access, password lists) to the fieldset of the URL.
   *
   * @param Fieldset $fieldset
   *
   * @return void
   */
  private function addProtection(Fieldset $fieldset): void
  {
    // Without the role of the protection, the protection is shown read only
    $readOnly = !$this->canChangeProtection();
    $fieldset->addGroup('protection', 'groups.protection')
      ->setDirection(Group::DIRECTION_COLUMN)
      ->add(SwitcherField::create(
        'access',
        [
          'choices.access.'.UrlAccess::Public->value => ['value' => UrlAccess::Public, 'colors' => [
            'backgroundHighlight' => 'var(--others-info-succes-lg)',
            'colorChecked' => 'var(--others-info-succes-sg)',
            'colorHover' => 'var(--others-info-succes-sg)',
          ]],
          'choices.access.'.UrlAccess::Protected->value => ['value' => UrlAccess::Protected, 'colors' => [
            'backgroundHighlight' => 'var(--others-info-warning-lg)',
            'colorChecked' => 'var(--others-info-warning-sg)',
            'colorHover' => 'var(--others-info-warning-sg)',
          ]],
        ],
        [
          'helper' => 'fields.access.information',
          'form_options' => ['disabled' => $readOnly],
          'attr' => [
            'data-view-by-choices-parent' => '.form-container',
            'data-view-by-choices-children' => '.view-element-by-choices-protection',
            'data-view-by-choices' => (string) json_encode([true => 'protection-enabled']),
          ],
        ]
      ))
      ->add(EntityField::create('passwordLists', $this->passwordListClass, [
        'row_attr' => [
          'class' => 'view-element-by-choices-protection protection-enabled',
        ],
        'helper' => 'fields.passwordLists.information',
        'multiple' => true,
        'choice_label' => 'name',
        'query_builder' => static fn (EntityRepository $repository): QueryBuilder => $repository->createQueryBuilder('root')->orderBy('root.name', 'ASC'),
        'form_options' => ['by_reference' => false, 'disabled' => $readOnly],
      ]));
  }
}

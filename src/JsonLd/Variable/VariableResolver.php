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

namespace Austral\SeoBundle\JsonLd\Variable;

use Austral\Contracts\File\FileInterface;
use Austral\EntityFileBundle\File\Link\Generator as FileLinkGenerator;
use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Context\UrlContextProviderInterface;
use Austral\SeoBundle\Index\UrlIndex;
use Austral\SeoBundle\JsonLd\Mapping\ListSource;
use Austral\SeoBundle\Mapping\UrlObjectRegistry;
use Doctrine\Common\Collections\Criteria;
use Doctrine\Common\Collections\Selectable;
use Symfony\Component\PropertyAccess\PropertyAccess;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Austral Variable Resolver.
 *
 * The values of the variables of the JSON-LD on a page (VariableScope). Only the variables of the closed list of the
 * type of page (VariableCatalog) are read: an unknown name gives null, so a template never reads another field of an
 * object. The fields of the objects are read with PropertyAccess on their path in the list; a field of entity-file
 * gives the absolute URL of its file, on the host of the context of the page. A value that cannot be read (null
 * relation, error of a getter) is null.
 * - value(): the typed value (a date stays a \DateTimeInterface, a collection is a list of objects);
 * - text(): the value as a text for a template (a date in ISO 8601, a list joined with ", ").
 * The objects that are not published are never read: an object with a URL (UrlObjectRegistry) that has no published
 * and public URL in the context of the page (index of the URLs) gives no value as a related object
 * ("%object.<relation>.<field>%") and is left out of a collection. The objects without URL (an answer of a FAQ, a step)
 * have no status known by seo-bundle: they are all read, the application filters them with a getter of the entity
 * added by JsonLdVariablesEvent (a collection of the published answers only). A collection gives at most
 * ListSource::MAX_LIMIT objects: a Doctrine collection not loaded yet is read with a limit (Criteria), never loaded
 * whole.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class VariableResolver
{
  /**
   * @var PropertyAccessorInterface|null created at the first use without the one of the framework
   */
  private ?PropertyAccessorInterface $propertyAccessor;

  /**
   * VariableResolver constructor
   *
   * @param VariableCatalog                  $variableCatalog
   * @param SiteVariables                    $siteVariables
   * @param FileLinkGenerator<object>|null   $fileLinkGenerator  Absolute URLs of the files
   * @param PropertyAccessorInterface|null   $propertyAccessor
   * @param UrlIndex<object>|null            $urlIndex           Publication of the related objects
   * @param UrlObjectRegistry<object>|null   $urlObjectRegistry  Entities with a URL
   * @param UrlContextProviderInterface|null $urlContextProvider Host and scheme of the context of the page
   */
  public function __construct(
    private readonly VariableCatalog $variableCatalog,
    private readonly SiteVariables $siteVariables,
    private readonly ?FileLinkGenerator $fileLinkGenerator = null,
    ?PropertyAccessorInterface $propertyAccessor = null,
    private readonly ?UrlIndex $urlIndex = null,
    private readonly ?UrlObjectRegistry $urlObjectRegistry = null,
    private readonly ?UrlContextProviderInterface $urlContextProvider = null,
  ) {
    $this->propertyAccessor = $propertyAccessor;
  }

  /**
   * value
   * The typed value of a variable on a page, null when it is unknown or empty.
   *
   * @param string        $name  "object.author.name"
   * @param VariableScope $scope
   *
   * @return mixed
   */
  public function value(string $name, VariableScope $scope): mixed
  {
    $variable = $this->variableCatalog->getVariable($name, $scope->objectClass, $scope->itemClass);
    if (null === $variable)
    {
      return null;
    }

    return match ($variable->group)
    {
      VariableGroup::Page => $this->pageValue($name, $scope),
      VariableGroup::Site => $this->siteVariables->getValue($scope->page->urlContext, $name),
      VariableGroup::Object => null !== $scope->object ? $this->objectValue($variable, $scope->object, $scope->page->urlContext) : null,
      VariableGroup::Item => null !== $scope->item ? $this->objectValue($variable, $scope->item, $scope->page->urlContext) : null,
    };
  }

  /**
   * text
   * The value of a variable as a text, null when it is unknown or empty.
   *
   * @param string        $name
   * @param VariableScope $scope
   *
   * @return string|null
   */
  public function text(string $name, VariableScope $scope): ?string
  {
    return $this->toText($this->value($name, $scope));
  }

  /**
   * toText
   * A value as a text: a date in ISO 8601, a boolean "true" / "false", a list joined with ", ", null for an object.
   *
   * @param mixed $value
   *
   * @return string|null
   */
  public function toText(mixed $value): ?string
  {
    $text = match (true)
    {
      null === $value => null,
      \is_bool($value) => $value ? 'true' : 'false',
      \is_scalar($value) => (string) $value,
      $value instanceof \DateTimeInterface => $value->format(\DATE_ATOM),
      $value instanceof \BackedEnum => (string) $value->value,
      $value instanceof \Stringable => (string) $value,
      \is_array($value) => implode(', ', array_filter(array_map($this->toText(...), $value), static fn (?string $one): bool => null !== $one && '' !== $one)),
      default => null,
    };

    return null !== $text && '' !== $text ? $text : null;
  }

  /**
   * pageValue
   *
   * @param string        $name
   * @param VariableScope $scope
   *
   * @return mixed
   */
  private function pageValue(string $name, VariableScope $scope): mixed
  {
    $page = $scope->page;
    $urlParameter = $page->urlParameter;

    return match ($name)
    {
      VariableCatalog::PAGE_URL => $page->url,
      VariableCatalog::PAGE_TITLE => $this->stringOrNull($urlParameter?->getSeoTitle()) ?? $this->stringOrNull($urlParameter?->getName()),
      VariableCatalog::PAGE_DESCRIPTION => $this->stringOrNull($urlParameter?->getSeoDescription()),
      VariableCatalog::PAGE_NAME => $this->stringOrNull($urlParameter?->getName()),
      VariableCatalog::PAGE_LANGUAGE => str_replace('_', '-', $page->urlContext->language),
      VariableCatalog::PAGE_HOMEPAGE_URL => $page->homepageUrl,
      VariableCatalog::PAGE_IMAGE => $urlParameter instanceof FileInterface && null !== $this->stringOrNull($urlParameter->getSocialImage()) ? $this->fileUrl($urlParameter, 'socialImage', true, $page->urlContext) : null,
      default => null,
    };
  }

  /**
   * objectValue
   * The value of a variable of an object (or of an item): the field read on its path, the absolute URL of a file, a
   * collection as a list of objects (the published ones, at most ListSource::MAX_LIMIT); null when the related object
   * of the field is not published in the context.
   *
   * @param Variable   $variable
   * @param object     $object
   * @param UrlContext $context  Context of the page
   *
   * @return mixed
   */
  private function objectValue(Variable $variable, object $object, UrlContext $context): mixed
  {
    $path = $variable->path;
    if (null === $path || '' === $path)
    {
      return null;
    }
    $segments = explode('.', $path);
    $field = (string) array_pop($segments);
    $owner = [] !== $segments ? $this->read($object, implode('.', $segments)) : $object;
    // A field of a related object not published (a draft, a page protected) is not read
    if (!\is_object($owner) || ($owner !== $object && $this->isHidden($owner, $context)))
    {
      return null;
    }
    if ($variable->file)
    {
      return $owner instanceof FileInterface ? $this->fileUrl($owner, $field, VariableType::Image === $variable->type, $context) : null;
    }
    $value = $this->read($owner, $field);
    if (VariableType::Collection === $variable->type)
    {
      return $this->items($value, $context);
    }

    return $value instanceof \BackedEnum ? $value->value : $value;
  }

  /**
   * items
   * The objects of a collection, the ones not published left out, at most ListSource::MAX_LIMIT: a Doctrine
   * collection (Selectable) is read with a limit, so a collection not loaded yet is never loaded whole.
   *
   * @param mixed      $value
   * @param UrlContext $context
   *
   * @return list<object>
   */
  private function items(mixed $value, UrlContext $context): array
  {
    if ($value instanceof Selectable)
    {
      $value = $value->matching(Criteria::create()->setMaxResults(ListSource::MAX_LIMIT));
    }
    $items = [];
    foreach (is_iterable($value) ? $value : [] as $item)
    {
      if (\count($items) >= ListSource::MAX_LIMIT)
      {
        break;
      }
      if (\is_object($item) && !$this->isHidden($item, $context))
      {
        $items[] = $item;
      }
    }

    return $items;
  }

  /**
   * isHidden
   * Whether an object is not published in a context: an entity with a URL without a published and public URL in the
   * context (index of the URLs). An object without URL has no status known by seo-bundle: it is not hidden.
   *
   * @param object     $object
   * @param UrlContext $context
   *
   * @return bool
   */
  private function isHidden(object $object, UrlContext $context): bool
  {
    if (null === $this->urlIndex || null === $this->urlObjectRegistry || !$this->urlObjectRegistry->isMapped($object))
    {
      return false;
    }
    $indexedUrl = $this->urlIndex->findByObject($object, $context);

    return null === $indexedUrl || !$indexedUrl->isPublished() || $indexedUrl->isProtected();
  }

  /**
   * read
   * A value read with PropertyAccess, null when it cannot be read.
   *
   * @param object $object
   * @param string $path
   *
   * @return mixed
   */
  private function read(object $object, string $path): mixed
  {
    $this->propertyAccessor ??= PropertyAccess::createPropertyAccessorBuilder()->disableExceptionOnInvalidPropertyPath()->getPropertyAccessor();
    try
    {
      return $this->propertyAccessor->isReadable($object, $path) ? $this->propertyAccessor->getValue($object, $path) : null;
    }
    catch (\Throwable)
    {
      // A null relation on the path or a getter that fails: no value
      return null;
    }
  }

  /**
   * fileUrl
   * The absolute URL of the file of a field of entity-file on the host of a context (the host of the router when the
   * context has none), null without file.
   *
   * @param FileInterface<object> $object
   * @param string                $field
   * @param bool                  $image   true: URL of the image (original), false: URL of the download
   * @param UrlContext            $context Context of the page
   *
   * @return string|null
   */
  private function fileUrl(FileInterface $object, string $field, bool $image, UrlContext $context): ?string
  {
    if (null === $this->fileLinkGenerator)
    {
      return null;
    }
    $host = null;
    $scheme = null;
    if (null !== $this->urlContextProvider)
    {
      $host = $this->urlContextProvider->getHost($context);
      $scheme = null !== $host && '' !== $host ? $this->urlContextProvider->getScheme($context) : null;
    }
    $parameters = ['urlType' => null !== $scheme ? UrlGeneratorInterface::ABSOLUTE_PATH : UrlGeneratorInterface::ABSOLUTE_URL];
    try
    {
      $url = $image
        ? $this->fileLinkGenerator->image($object, $field, 'original', 'resize', null, null, $parameters)
        : $this->fileLinkGenerator->download($object, $field, $parameters);
    }
    catch (\Throwable)
    {
      // A field without mapping or a file that cannot be found: no URL
      return null;
    }
    if (null === $url || null === $scheme || 1 === preg_match('#^https?://#i', $url))
    {
      return $url;
    }

    return "{$scheme}://{$host}{$url}";
  }

  /**
   * stringOrNull
   *
   * @param string|null $value
   *
   * @return string|null
   */
  private function stringOrNull(?string $value): ?string
  {
    return null !== $value && '' !== trim($value) ? trim($value) : null;
  }
}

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

namespace Austral\SeoBundle\Bridge\EntityFile;

use Austral\Contracts\Translate\TranslateChildInterface;
use Austral\EntityFileBundle\Event\FileOwnerEvent;
use Austral\EntityFileBundle\Security\PrivateFile;
use Austral\EntityFileBundle\Security\PrivateFileVoter;
use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Context\UrlContextProviderInterface;
use Austral\SeoBundle\Index\IndexedUrl;
use Austral\SeoBundle\Index\UrlIndex;
use Austral\SeoBundle\Mapping\UrlObjectRegistry;
use Austral\SeoBundle\Protection\ProtectionChecker;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\CacheableVoterInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Austral File Access Voter.
 *
 * Voter of AUSTRAL_FILE_ACCESS (entity-file-bundle) for the private files of the objects with a URL, in two steps:
 * 1. the entity of the PrivateFile (a private field of the entity itself): granted only when its URL is published
 *    and protected and the visitor opens it (role, password of a list unlocked: ProtectionChecker). A public URL
 *    never opens a private field of the entity itself: the file of a public page stays private (role);
 * 2. otherwise, the objects given by the bundles (FileOwnerEvent of entity-file-bundle: content-block answers with
 *    the object holding the block, or the library / the navigation), the entity itself excluded, with the rules
 *    below.
 *
 * The URL of an owner is searched in the index of the URLs (no query by file; the first use of a context not loaded
 * yet loads it: one query, or the cache):
 * - an owner that is not a translation: its URL in the current context;
 * - a translation (TranslateChildInterface): the URL of its master in the context of the domain of the current
 *   context and of the language of the translation, only when this context is served (getContexts()). The routes of
 *   the files have no language: the current context is the one of the default language, and a translation is never
 *   judged with the URL of another language (a page public in "fr" and protected in "en" keeps the file of its "en"
 *   translation protected). Without this context or without URL in it: nothing.
 *
 * For each owner given by FileOwnerEvent:
 * - URL published and public: granted;
 * - URL published and protected: granted when the visitor opens this URL (role, password of a list unlocked:
 *   ProtectionChecker);
 * - class without URL (no #[UrlParameterObject]) given as public by the bundle that answers
 *   (FileOwnerEvent::addOwner($owner, true): library, navigation...): granted, the file is open as a public file; a
 *   public owner with a URL follows the rules of its URL (the marker never opens a protection);
 * - class without URL not given as public, URL not published (draft, unpublished) or not found: nothing.
 * A file used by several owners is open as soon as one of them opens it. Otherwise (no owner, URLs not published,
 * protection not opened) the voter abstains (it never denies): the default voter of entity-file-bundle (role) and the
 * voters of the application decide.
 *
 * @template T of object
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class FileAccessVoter implements CacheableVoterInterface
{
  /**
   * FileAccessVoter constructor
   *
   * @param UrlIndex<T>                 $urlIndex
   * @param ProtectionChecker<T>        $protectionChecker
   * @param EventDispatcherInterface    $eventDispatcher
   * @param UrlObjectRegistry<T>        $urlObjectRegistry
   * @param UrlContextProviderInterface $urlContextProvider
   */
  public function __construct(
    private readonly UrlIndex $urlIndex,
    private readonly ProtectionChecker $protectionChecker,
    private readonly EventDispatcherInterface $eventDispatcher,
    private readonly UrlObjectRegistry $urlObjectRegistry,
    private readonly UrlContextProviderInterface $urlContextProvider,
  ) {
  }

  /**
   * {@inheritDoc}
   */
  public function supportsAttribute(string $attribute): bool
  {
    return PrivateFileVoter::ATTRIBUTE === $attribute;
  }

  /**
   * {@inheritDoc}
   */
  public function supportsType(string $subjectType): bool
  {
    return is_a($subjectType, PrivateFile::class, true);
  }

  /**
   * {@inheritDoc}
   */
  public function vote(TokenInterface $token, mixed $subject, array $attributes, ?Vote $vote = null): int
  {
    if (!$subject instanceof PrivateFile || !\in_array(PrivateFileVoter::ATTRIBUTE, $attributes, true))
    {
      return self::ACCESS_ABSTAIN;
    }
    // 1. A private field of the entity itself: only the protection of its URL opens it, never a public URL
    [$object, $context] = $this->owner($subject->object);
    $indexedUrl = $this->findUrl($object, $context);
    if (null !== $indexedUrl && $indexedUrl->isPublished() && $indexedUrl->isProtected() && $this->protectionChecker->isGranted($indexedUrl))
    {
      $vote?->addReason(\sprintf('The visitor opens the protected URL "%s" of the entity of the file.', $indexedUrl->path));

      return self::ACCESS_GRANTED;
    }

    // 2. The objects holding the file (blocks of content...), the entity itself excluded
    $entityKey = $this->ownerKey($object, $context);
    /** @var FileOwnerEvent<T> $event */
    $event = $this->eventDispatcher->dispatch(new FileOwnerEvent($subject), FileOwnerEvent::NAME);
    /** @var array<string, array{object, UrlContext|null, bool}> $owners objects holding the file, the context of their URL and whether they are public */
    $owners = [];
    foreach ($event->getOwners() as $given)
    {
      [$owner, $ownerContext] = $this->owner($given);
      $key = $this->ownerKey($owner, $ownerContext);
      if ($key === $entityKey)
      {
        continue;
      }
      // An owner given once as public stays public
      $owners[$key] = [$owner, $ownerContext, $event->isPublicOwner($given) || ($owners[$key][2] ?? false)];
    }
    foreach ($owners as [$owner, $ownerContext, $public])
    {
      if (!$this->urlObjectRegistry->isMapped($owner))
      {
        if ($public)
        {
          $vote?->addReason(\sprintf('The file belongs to the public owner "%s", without URL: it is open as a public file.', $owner::class));

          return self::ACCESS_GRANTED;
        }
        continue;
      }
      $indexedUrl = $this->findUrl($owner, $ownerContext);
      if (null === $indexedUrl || !$indexedUrl->isPublished())
      {
        continue;
      }
      if (!$indexedUrl->isProtected())
      {
        $vote?->addReason(\sprintf('The file belongs to the public URL "%s".', $indexedUrl->path));

        return self::ACCESS_GRANTED;
      }
      if ($this->protectionChecker->isGranted($indexedUrl))
      {
        $vote?->addReason(\sprintf('The visitor opens the protected URL "%s".', $indexedUrl->path));

        return self::ACCESS_GRANTED;
      }
    }
    $vote?->addReason('No published URL opened by the visitor holds the file: the voter of seo-bundle abstains.');

    return self::ACCESS_ABSTAIN;
  }

  /**
   * owner
   * The object holding the URL of an owner and the context of this URL: the master of a translation in the context of
   * the domain of the current context and of the language of the translation (null when this context is not served
   * or the translation has no language), the object itself in the current context otherwise.
   *
   * @param object $object
   *
   * @return array{object, UrlContext|null}
   */
  private function owner(object $object): array
  {
    $current = $this->urlContextProvider->getCurrentContext();
    if (!$object instanceof TranslateChildInterface)
    {
      return [$object, $current];
    }
    $language = $object->getLanguage();
    $context = null;
    if (null !== $language && '' !== $language)
    {
      $wanted = new UrlContext($current->domainId, $language);
      foreach ($this->urlContextProvider->getContexts() as $served)
      {
        if ($served->equals($wanted))
        {
          $context = $served;
          break;
        }
      }
    }

    return [$object->getMaster(), $context];
  }

  /**
   * findUrl
   * The URL of an object in a context, null without context (never the URL of another context).
   *
   * @param object          $object
   * @param UrlContext|null $context
   *
   * @return IndexedUrl|null
   */
  private function findUrl(object $object, ?UrlContext $context): ?IndexedUrl
  {
    return null !== $context ? $this->urlIndex->findByObject($object, $context) : null;
  }

  /**
   * ownerKey
   * The key of an owner in a context: an object in two languages is two owners.
   *
   * @param object          $object
   * @param UrlContext|null $context
   *
   * @return string
   */
  private function ownerKey(object $object, ?UrlContext $context): string
  {
    return spl_object_id($object).'@'.($context?->getKey() ?? '');
  }
}

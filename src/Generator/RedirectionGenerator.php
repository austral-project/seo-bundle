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

namespace Austral\SeoBundle\Generator;

use Austral\SeoBundle\Configuration\SeoConfiguration;
use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Entity\Interfaces\RedirectionInterface;
use Austral\SeoBundle\Entity\Interfaces\UrlParameterInterface;
use Austral\SeoBundle\EntityManager\RedirectionEntityManager;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Austral Redirection Generator.
 *
 * The automatic redirections (austral_seo.redirection.auto), always in the context of the URL (domain + language):
 * - a path changes: "old → new" is created (or the redirection of the old path is reused), only from a path saved
 *   before the flush: a URL moved twice in the same flush (its last segment, then the path of its parent) gets no
 *   redirection from the path it only had in memory;
 * - the redirections "X → old" become "X → new" (no chain of redirections);
 * - an active redirection whose source is the new path is disabled (it is a page again);
 * - never "A → A".
 * A URL is deleted: its active automatic redirections are disabled.
 *
 * The redirections created or changed are kept until the flush (getChanges()): DoctrineListener or the command saves
 * them.
 *
 * @template T of object
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class RedirectionGenerator implements ResetInterface
{
  /**
   * @var array<string, RedirectionInterface<T>> redirections created or changed, by id
   */
  private array $changes = [];

  /**
   * @var array<string, string> path taken in memory by a URL since the last reset, by id of URL (never saved yet)
   */
  private array $movedPaths = [];

  /**
   * RedirectionGenerator constructor
   *
   * @param RedirectionEntityManager<T> $redirectionEntityManager
   * @param SeoConfiguration            $seoConfiguration
   */
  public function __construct(
    private readonly RedirectionEntityManager $redirectionEntityManager,
    private readonly SeoConfiguration $seoConfiguration,
  ) {
  }

  /**
   * isEnabled
   * Whether the automatic redirections are enabled.
   *
   * @return bool
   */
  public function isEnabled(): bool
  {
    return (bool) $this->seoConfiguration->get('redirection.auto', true);
  }

  /**
   * onPathChange
   * The path of a URL changes from $oldPath to $newPath.
   *
   * @param UrlParameterInterface<T> $urlParameter
   * @param string                   $oldPath
   * @param string                   $newPath
   *
   * @return void
   */
  public function onPathChange(UrlParameterInterface $urlParameter, string $oldPath, string $newPath): void
  {
    if (!$this->isEnabled() || $oldPath === $newPath)
    {
      return;
    }
    $context = $urlParameter->getContext();
    $this->disableSource($context, $newPath);

    // X → old becomes X → new, never new → new
    foreach ($this->activeByDestination($context, $oldPath) as $redirection)
    {
      if ($redirection->getUrlSource() === $newPath)
      {
        $this->disable($redirection);
      }
      else
      {
        $redirection->setUrlDestination($newPath);
        $this->keep($redirection);
      }
    }

    // The old path was only taken in memory in this flush: no redirection from it
    $fromMemory = ($this->movedPaths[$urlParameter->getId()] ?? null) === $oldPath;
    $this->movedPaths[$urlParameter->getId()] = $newPath;
    if ($fromMemory)
    {
      return;
    }

    // old → new: the redirection of the old path is reused, the other ones of this source are disabled
    $redirection = null;
    foreach ($this->bySource($context, $oldPath) as $existing)
    {
      if (null === $redirection)
      {
        $redirection = $existing;
      }
      elseif ($existing->getIsActive())
      {
        $this->disable($existing);
      }
    }
    if (null === $redirection)
    {
      $redirection = $this->create($context);
    }
    // A redirection reused becomes a permanent redirection again
    $redirection->setUrlSource($oldPath)
      ->setUrlDestination($newPath)
      ->setStatusCode(RedirectionInterface::STATUS_CODE_MOVED_PERMANENTLY)
      ->setIsActive(true)
      ->setIsAutoGenerate(true)
      ->setUrlParameter($urlParameter);
    $this->keep($redirection);
  }

  /**
   * onNewPath
   * A new URL takes a path: an active redirection of this path is disabled.
   *
   * @param UrlParameterInterface<T> $urlParameter
   *
   * @return void
   */
  public function onNewPath(UrlParameterInterface $urlParameter): void
  {
    if ($this->isEnabled())
    {
      $this->disableSource($urlParameter->getContext(), $urlParameter->getPath());
    }
  }

  /**
   * onRemove
   * A URL is deleted: its active automatic redirections, and the active automatic redirections to its path, are
   * disabled. Nothing else is generated: the path answers 404.
   *
   * @param UrlParameterInterface<T> $urlParameter
   *
   * @return void
   */
  public function onRemove(UrlParameterInterface $urlParameter): void
  {
    $repository = $this->redirectionEntityManager->getRepository();
    $redirections = $repository?->selectActiveAutoByUrlParameters([$urlParameter->getId()]) ?? [];
    foreach ($this->activeByDestination($urlParameter->getContext(), $urlParameter->getPath()) as $redirection)
    {
      if ($redirection->getIsAutoGenerate())
      {
        $redirections[] = $redirection;
      }
    }
    foreach ($this->changes as $redirection)
    {
      if ($redirection->getUrlParameter() === $urlParameter)
      {
        $redirections[] = $redirection;
      }
    }
    foreach ($redirections as $redirection)
    {
      $redirection->setUrlParameter(null);
      $this->disable($redirection);
    }
  }

  /**
   * getChanges
   * The redirections created or changed since the last reset.
   *
   * @return list<RedirectionInterface<T>>
   */
  public function getChanges(): array
  {
    return array_values($this->changes);
  }

  /**
   * {@inheritDoc}
   */
  public function reset(): void
  {
    $this->changes = [];
    $this->movedPaths = [];
  }

  /**
   * disableSource
   * Disables the active redirections of a path of a context.
   *
   * @param UrlContext $context
   * @param string     $path
   *
   * @return void
   */
  private function disableSource(UrlContext $context, string $path): void
  {
    foreach ($this->bySource($context, $path) as $redirection)
    {
      if ($redirection->getIsActive())
      {
        $this->disable($redirection);
      }
    }
  }

  /**
   * bySource
   * The redirections of a path of a context, saved or changed in memory, the active ones first.
   *
   * @param UrlContext $context
   * @param string     $path
   *
   * @return list<RedirectionInterface<T>>
   */
  private function bySource(UrlContext $context, string $path): array
  {
    $redirections = [];
    foreach ($this->redirectionEntityManager->getRepository()?->selectBySource($context, $path) ?? [] as $redirection)
    {
      $redirections[$redirection->getId()] = $redirection;
    }
    foreach ($this->changes as $redirection)
    {
      if ($redirection->getContext()->equals($context))
      {
        $redirections[$redirection->getId()] = $redirection;
      }
    }
    // The values in memory are the true ones
    $redirections = array_filter($redirections, static fn (RedirectionInterface $redirection): bool => $redirection->getUrlSource() === $path);
    usort($redirections, static fn (RedirectionInterface $a, RedirectionInterface $b): int => (int) $b->getIsActive() <=> (int) $a->getIsActive());

    return $redirections;
  }

  /**
   * activeByDestination
   * The active redirections of a context to a path, saved or changed in memory.
   *
   * @param UrlContext $context
   * @param string     $path
   *
   * @return list<RedirectionInterface<T>>
   */
  private function activeByDestination(UrlContext $context, string $path): array
  {
    $redirections = [];
    foreach ($this->redirectionEntityManager->getRepository()?->selectActiveByDestination($context, $path) ?? [] as $redirection)
    {
      $redirections[$redirection->getId()] = $redirection;
    }
    foreach ($this->changes as $redirection)
    {
      if ($redirection->getContext()->equals($context))
      {
        $redirections[$redirection->getId()] = $redirection;
      }
    }

    return array_values(array_filter($redirections, static fn (RedirectionInterface $redirection): bool => $redirection->getIsActive() && $redirection->getUrlDestination() === $path));
  }

  /**
   * create
   * A new automatic redirection of a context (not saved: kept in the changes).
   *
   * @param UrlContext $context
   *
   * @return RedirectionInterface<T>
   */
  private function create(UrlContext $context): RedirectionInterface
  {
    /** @var class-string<RedirectionInterface<T>> $class */
    $class = $this->redirectionEntityManager->getClass();
    $redirection = new $class();
    $redirection->setDomainId($context->domainId)
      ->setLanguage($context->language)
      ->setStatusCode(RedirectionInterface::STATUS_CODE_MOVED_PERMANENTLY)
      ->setIsAutoGenerate(true);

    return $redirection;
  }

  /**
   * disable
   *
   * @param RedirectionInterface<T> $redirection
   *
   * @return void
   */
  private function disable(RedirectionInterface $redirection): void
  {
    $redirection->setIsActive(false);
    $this->keep($redirection);
  }

  /**
   * keep
   *
   * @param RedirectionInterface<T> $redirection
   *
   * @return void
   */
  private function keep(RedirectionInterface $redirection): void
  {
    $this->changes[$redirection->getId()] = $redirection;
  }
}

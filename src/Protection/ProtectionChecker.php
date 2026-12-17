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

namespace Austral\SeoBundle\Protection;

use Austral\SeoBundle\Configuration\SeoConfiguration;
use Austral\SeoBundle\Entity\Interfaces\PasswordInterface;
use Austral\SeoBundle\EntityManager\PasswordListEntityManager;
use Austral\SeoBundle\Index\IndexedUrl;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Austral Protection Checker.
 *
 * Who opens a protected URL (effective access of the index, inherited from the parents):
 * - a user with the role austral_seo.protection.role (ROLE_SEO_PROTECTED_ACCESS by default), or ROLE_ROOT;
 * - without password list: nobody else;
 * - with password lists: a visitor who gave a password of one of them.
 *
 * The session keeps, by list, the password given (its id, a fingerprint of its hash signed with kernel.secret) and the
 * time it was given, never an "unlocked" state: a password opens every URL of its list, and it is checked again at
 * each request: a password disabled, expired, deleted or whose value changed closes the URLs at once. With
 * austral_seo.protection.session_ttl, a password given is valid this number of seconds. The checks rely on
 * isGranted() only (no dependency on security-bundle).
 *
 * @template T of object
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class ProtectionChecker implements ResetInterface
{
  /**
   * Key of the session holding the passwords given, by list.
   */
  public const string SESSION_KEY = 'austral_seo_protection';

  /**
   * Role opening every protected URL.
   */
  public const string ROLE_ROOT = 'ROLE_ROOT';

  /**
   * @var array<string, array<string, PasswordInterface<T>>> valid passwords by list and by id, read once by request
   */
  private array $passwordsByList = [];

  /**
   * ProtectionChecker constructor
   *
   * @param RequestStack                       $requestStack
   * @param PasswordListEntityManager<T>       $passwordListEntityManager
   * @param SeoConfiguration                   $seoConfiguration
   * @param string                             $secret                    kernel.secret, key of the fingerprints of the passwords
   * @param AuthorizationCheckerInterface|null $authorizationChecker      null without SecurityBundle
   */
  public function __construct(
    private readonly RequestStack $requestStack,
    private readonly PasswordListEntityManager $passwordListEntityManager,
    private readonly SeoConfiguration $seoConfiguration,
    #[\SensitiveParameter] private readonly string $secret,
    private readonly ?AuthorizationCheckerInterface $authorizationChecker = null,
  ) {
  }

  /**
   * isGranted
   * Whether the visitor opens a URL.
   *
   * @param IndexedUrl $indexedUrl
   *
   * @return bool
   */
  public function isGranted(IndexedUrl $indexedUrl): bool
  {
    if (!$indexedUrl->isProtected() || $this->hasProtectionRole())
    {
      return true;
    }
    // Without password list, only the users with the role of the protection
    if ([] === $indexedUrl->passwordListIds)
    {
      return false;
    }
    $given = $this->givenPasswords();
    $listIds = array_values(array_intersect($indexedUrl->passwordListIds, array_keys($given)));
    if ([] === $listIds)
    {
      return false;
    }
    $passwords = $this->validPasswords($listIds);
    $ttl = (int) $this->seoConfiguration->get('protection.session_ttl', 0);
    foreach ($listIds as $listId)
    {
      $entry = $given[$listId];
      $password = $passwords[$listId][$entry['password']] ?? null;
      if (null !== $password && hash_equals($this->fingerprint($password), $entry['fingerprint']) && (0 === $ttl || $entry['at'] + $ttl >= time()))
      {
        return true;
      }
    }

    return false;
  }

  /**
   * needsPassword
   * Whether a URL refused to the visitor asks for a password (it has password lists), or for a login.
   *
   * @param IndexedUrl $indexedUrl
   *
   * @return bool
   */
  public function needsPassword(IndexedUrl $indexedUrl): bool
  {
    return $indexedUrl->isProtected() && [] !== $indexedUrl->passwordListIds;
  }

  /**
   * unlock
   * Checks a password given for a URL: when it is a valid password of one of its lists, it is kept in the session
   * for its list.
   *
   * @param IndexedUrl $indexedUrl
   * @param string     $plainPassword
   *
   * @return bool
   */
  public function unlock(IndexedUrl $indexedUrl, string $plainPassword): bool
  {
    $session = $this->session();
    if (null === $session || '' === $plainPassword || !$this->needsPassword($indexedUrl))
    {
      return false;
    }
    foreach ($this->validPasswords($indexedUrl->passwordListIds) as $listId => $passwords)
    {
      foreach ($passwords as $password)
      {
        if ($password->verify($plainPassword))
        {
          $given = $this->givenPasswords();
          $given[$listId] = ['password' => $password->getId(), 'fingerprint' => $this->fingerprint($password), 'at' => time()];
          $session->set(self::SESSION_KEY, $given);
          $session->migrate();

          return true;
        }
      }
    }

    return false;
  }

  /**
   * {@inheritDoc}
   */
  public function reset(): void
  {
    $this->passwordsByList = [];
  }

  /**
   * hasProtectionRole
   * Whether the user has the role of the protection (or ROLE_ROOT).
   *
   * @return bool
   */
  private function hasProtectionRole(): bool
  {
    if (null === $this->authorizationChecker)
    {
      return false;
    }
    $role = $this->seoConfiguration->get('protection.role');

    return $this->authorizationChecker->isGranted(self::ROLE_ROOT) || (\is_string($role) && '' !== $role && $this->authorizationChecker->isGranted($role));
  }

  /**
   * givenPasswords
   * The passwords given in the session: list => password id, fingerprint and time.
   *
   * @return array<string, array{password: string, fingerprint: string, at: int}>
   */
  private function givenPasswords(): array
  {
    $given = [];
    $value = $this->session()?->get(self::SESSION_KEY, []);
    foreach (\is_array($value) ? $value : [] as $listId => $entry)
    {
      if (\is_array($entry) && \is_string($entry['password'] ?? null) && \is_string($entry['fingerprint'] ?? null) && \is_int($entry['at'] ?? null))
      {
        $given[(string) $listId] = ['password' => $entry['password'], 'fingerprint' => $entry['fingerprint'], 'at' => $entry['at']];
      }
    }

    return $given;
  }

  /**
   * validPasswords
   * The valid passwords (active, not expired) of lists, by list and by id: one query for the lists not read yet in
   * the request.
   *
   * @param list<string> $listIds
   *
   * @return array<string, array<string, PasswordInterface<T>>>
   */
  private function validPasswords(array $listIds): array
  {
    $missing = array_values(array_diff($listIds, array_keys($this->passwordsByList)));
    if ([] !== $missing)
    {
      foreach ($missing as $listId)
      {
        $this->passwordsByList[$listId] = [];
      }
      foreach ($this->passwordListEntityManager->getRepository()?->selectWithPasswords($missing) ?? [] as $passwordList)
      {
        foreach ($passwordList->getPasswords() as $password)
        {
          if ($password->isValid())
          {
            $this->passwordsByList[$passwordList->getId()][$password->getId()] = $password;
          }
        }
      }
    }

    return array_intersect_key($this->passwordsByList, array_flip($listIds));
  }

  /**
   * fingerprint
   * The fingerprint of the value of a password kept in the session: its hash signed with kernel.secret. A new value
   * gives a new hash, so another fingerprint.
   *
   * @param PasswordInterface<T> $password
   *
   * @return string
   */
  private function fingerprint(PasswordInterface $password): string
  {
    return hash_hmac('sha256', (string) $password->getHash(), $this->secret);
  }

  /**
   * session
   *
   * @return SessionInterface|null
   */
  private function session(): ?SessionInterface
  {
    $request = $this->requestStack->getMainRequest();

    return null !== $request && $request->hasSession() ? $request->getSession() : null;
  }
}

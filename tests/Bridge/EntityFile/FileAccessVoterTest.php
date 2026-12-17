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

namespace Austral\SeoBundle\Tests\Bridge\EntityFile;

use Austral\Contracts\Enum\PublicationStatus;
use Austral\Contracts\File\FileInterface;
use Austral\EntityFileBundle\Event\FileOwnerEvent;
use Austral\EntityFileBundle\File\Mapping\FieldFileMapping;
use Austral\EntityFileBundle\Security\PrivateFile;
use Austral\EntityFileBundle\Security\PrivateFileVoter;
use Austral\SeoBundle\Bridge\EntityFile\FileAccessVoter;
use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Protection\ProtectionChecker;
use Austral\SeoBundle\Tests\Fixtures\Entity\Article;
use Austral\SeoBundle\Tests\Fixtures\Entity\Document;
use Austral\SeoBundle\Tests\Fixtures\Entity\Page;
use Austral\SeoBundle\Tests\Fixtures\Entity\UrlParameter;
use Austral\SeoBundle\Tests\Fixtures\SeoKit;
use Austral\SeoBundle\Tests\Fixtures\Translate\ArticleTranslate;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

/**
 * AUSTRAL_FILE_ACCESS: a private file is opened by its owners in the current context. The owner is the entity of the
 * file when it has a URL, else the objects given by the other bundles (FileOwnerEvent); a translation follows its
 * master. A published public URL opens the file, a protected one when the visitor opens it, an owner without URL when
 * it is given as public. The voter never refuses: it abstains.
 */
#[CoversClass(FileAccessVoter::class)]
final class FileAccessVoterTest extends TestCase
{
  public function testItVotesOnThePrivateFilesOnly(): void
  {
    $voter = $this->voter(new SeoKit());

    self::assertTrue($voter->supportsAttribute(PrivateFileVoter::ATTRIBUTE));
    self::assertFalse($voter->supportsAttribute('ROLE_USER'));
    self::assertTrue($voter->supportsType(PrivateFile::class));
    self::assertFalse($voter->supportsType(Page::class));
    self::assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote(new NullToken(), new Page('Page'), [PrivateFileVoter::ATTRIBUTE]));
    self::assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote(new NullToken(), $this->file(new Page('Page')), ['OTHER']));
  }

  /**
   * A private field of a public page itself is never opened by its URL: the role of entity-file-bundle decides. The
   * other bundles are asked for the owners.
   */
  public function testThePrivateFieldOfAPublicPage(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('Public');
    $kit->save();
    $dispatched = false;
    $kit->dispatcher->addListener(FileOwnerEvent::NAME, static function () use (&$dispatched): void {
      $dispatched = true;
    });

    self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->vote($kit, $page));
    self::assertTrue($dispatched, 'Its URL does not open the file: the other bundles are asked.');
  }

  /**
   * A listener giving back the page itself: the entity of the file is not one of its owners.
   */
  public function testThePageItselfGivenAsOwnerIsIgnored(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('Public');
    $kit->save();
    $this->owners($kit, $page, [[$page, false], [$page, true]]);

    self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->vote($kit, $page));
  }

  /**
   * The file of a block (an entity without URL) on a published public page: open to everyone.
   */
  public function testTheFileOfABlockOnAPublicPage(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('Public');
    $kit->save();
    $block = new Document();
    $this->owners($kit, $block, [[$page, false]]);
    $vote = new Vote();

    self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($kit, $block, $vote));
    self::assertStringContainsString('public URL', implode(' ', $vote->reasons));
  }

  /**
   * The private field of a protected page not opened yet, but the file is also used by a public page.
   */
  public function testAProtectedPageAlsoUsedByAPublicPage(): void
  {
    $kit = new SeoKit();
    $private = $kit->page('Private');
    $public = $kit->page('Public');
    $kit->save();
    $kit->protect($private, [$kit->passwordList('Customers', ['secret'])]);
    $this->session($kit);
    $this->owners($kit, $private, [[$public, false]]);

    self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($kit, $private));
  }

  /**
   * A protected page in draft: its private field is not opened, even with the password.
   */
  public function testThePrivateFieldOfAProtectedDraft(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('Private');
    $kit->save();
    $kit->protect($page, [$kit->passwordList('Customers', ['secret'])]);
    $this->session($kit);
    $this->unlock($kit, $page, 'secret');
    self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($kit, $page), 'Published: opened with the password.');

    $url = $kit->url($page);
    self::assertInstanceOf(UrlParameter::class, $url);
    $url->setStatus(PublicationStatus::Draft);
    $kit->save();

    self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->vote($kit, $page));
  }

  public function testTheFileOfAProtectedUrlIsOpenOnceTheVisitorOpensIt(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('Private');
    $kit->save();
    $kit->protect($page, [$kit->passwordList('Customers', ['secret'])]);
    $this->session($kit);

    self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->vote($kit, $page), 'Not opened yet.');

    $this->unlock($kit, $page, 'secret');
    $vote = new Vote();
    self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($kit, $page, $vote));
    self::assertStringContainsString('protected URL', implode(' ', $vote->reasons));
  }

  /**
   * The sub-page of a protected page follows its protection.
   */
  public function testTheFileOfASubPageOfAProtectedPage(): void
  {
    $kit = new SeoKit();
    $private = $kit->page('Private');
    $child = $kit->page('Child', $private);
    $kit->save();
    $kit->protect($private, [$kit->passwordList('Customers', ['secret'])]);
    $this->session($kit);

    self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->vote($kit, $child));
    $this->unlock($kit, $private, 'secret');
    self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($kit, $child));
  }

  /**
   * @return iterable<string, array{PublicationStatus}>
   */
  public static function notPublished(): iterable
  {
    yield 'draft' => [PublicationStatus::Draft];
    yield 'unpublished' => [PublicationStatus::Unpublished];
  }

  /**
   * A URL not published opens nothing, even public.
   */
  #[DataProvider('notPublished')]
  public function testTheFileOfAUrlNotPublished(PublicationStatus $status): void
  {
    $kit = new SeoKit();
    $page = $kit->page('Page');
    $kit->save();
    $url = $kit->url($page);
    self::assertInstanceOf(UrlParameter::class, $url);
    $url->setStatus($status);
    $kit->save();

    self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->vote($kit, $page));
  }

  /**
   * An owner without URL (a library of content-block) given as public: open as a public file.
   */
  public function testAnOwnerWithoutUrlGivenAsPublic(): void
  {
    $kit = new SeoKit();
    $document = new Document();
    $this->owners($kit, $document, [[new \stdClass(), true]]);
    $vote = new Vote();

    self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($kit, $document, $vote));
    self::assertStringContainsString('public owner', implode(' ', $vote->reasons));
  }

  public function testAnOwnerWithoutUrlNotGivenAsPublic(): void
  {
    $kit = new SeoKit();
    $document = new Document();
    $this->owners($kit, $document, [[new \stdClass(), false]]);

    self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->vote($kit, $document));
  }

  /**
   * The entity of the file itself, without URL, never opens it: only the owners given as public do.
   */
  public function testTheEntityOfTheFileWithoutUrlAndWithoutOwner(): void
  {
    self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->vote(new SeoKit(), new Document()));
  }

  /**
   * The marker "public" never opens the file of a protected URL.
   */
  public function testAnOwnerWithAUrlGivenAsPublicFollowsItsUrl(): void
  {
    $kit = new SeoKit();
    $page = $kit->page('Private');
    $kit->save();
    $kit->protect($page, [$kit->passwordList('Customers', ['secret'])]);
    $this->session($kit);
    $document = new Document();
    $this->owners($kit, $document, [[$page, true]]);

    self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->vote($kit, $document));
    $this->unlock($kit, $page, 'secret');
    self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($kit, $document));
  }

  /**
   * A translation without URL follows the URL of its master (never the rule of the owners without URL).
   */
  public function testATranslationFollowsItsMaster(): void
  {
    $kit = new SeoKit();
    $article = new Article();
    $translate = new ArticleTranslate('Report', SeoKit::DEFAULT_LANGUAGE);
    $article->addTranslateByLanguage($translate);
    $kit->doctrine->persist($article);
    $kit->doctrine->flush();
    $url = $kit->url($article);
    self::assertInstanceOf(UrlParameter::class, $url);
    self::assertSame('report', $url->getPath());
    $kit->protect($article, [$kit->passwordList('Customers', ['secret'])]);
    $this->session($kit);

    self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->vote($kit, $translate), 'The master is protected.');

    // Given as a public owner by a bundle: the master and its URL decide
    $document = new Document();
    $this->owners($kit, $document, [[$translate, true]]);
    self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->vote($kit, $document));

    $indexedUrl = $kit->index->findByObject($article);
    self::assertNotNull($indexedUrl);
    self::assertTrue($this->checker($kit)->unlock($indexedUrl, 'secret'));
    self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($kit, $translate));
    self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($kit, $document));
  }

  /**
   * A translation given as owner (a block of a translation) is judged in the context of its language, the current
   * context being fr: fr public and en protected.
   */
  public function testATranslationOwnerIsJudgedInItsLanguage(): void
  {
    [$kit, $article, $french, $english] = $this->translatedArticle('en');

    self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voteForOwner($kit, $english), 'en is protected.');
    self::assertSame(VoterInterface::ACCESS_GRANTED, $this->voteForOwner($kit, $french), 'fr is public.');

    $this->unlockArticle($kit, $article, 'en');
    self::assertSame(VoterInterface::ACCESS_GRANTED, $this->voteForOwner($kit, $english), 'en opened.');
  }

  /**
   * fr protected and en public: the English translation never takes the protection of the French URL, nor the
   * reverse.
   */
  public function testATranslationOwnerOfAPublicLanguage(): void
  {
    [$kit, , $french, $english] = $this->translatedArticle('fr');

    self::assertSame(VoterInterface::ACCESS_GRANTED, $this->voteForOwner($kit, $english));
    self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voteForOwner($kit, $french));
  }

  /**
   * The private field of a translation itself: judged in its language, opened only by a protected URL opened by the
   * visitor (a public URL never opens a private field of the page itself).
   */
  public function testThePrivateFieldOfATranslationIsJudgedInItsLanguage(): void
  {
    [$kit, $article, $french, $english] = $this->translatedArticle('en');

    self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->vote($kit, $english), 'en is protected.');
    self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->vote($kit, $french), 'fr is public: the role decides.');
    $this->unlockArticle($kit, $article, 'en');
    self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($kit, $english));

    [$kit, , $french, $english] = $this->translatedArticle('fr');
    self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->vote($kit, $english), 'en is public: the role decides.');
    self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->vote($kit, $french), 'fr is protected, not opened.');
  }

  /**
   * A translation in a language not served (de) never takes the URL of another language.
   */
  public function testATranslationInALanguageNotServed(): void
  {
    [$kit, $article] = $this->translatedArticle(null);
    $german = new ArticleTranslate('Bericht', 'de');
    $german->setMaster($article);

    self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voteForOwner($kit, $german));
    self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->vote($kit, $german));
  }

  /**
   * The master has no URL in the language of the translation.
   */
  public function testATranslationWhoseMasterHasNoUrlInItsLanguage(): void
  {
    $kit = new SeoKit(['languages' => ['fr', 'en']]);
    $kit->requestStack->push(Request::create('/'));
    $kit->httpRequest->setLanguage('fr');
    $article = new Article();
    $article->addTranslateByLanguage(new ArticleTranslate('Rapport', 'fr'));
    $kit->doctrine->persist($article);
    $kit->doctrine->flush();
    self::assertNull($kit->url($article, $kit->context('en')));
    $english = new ArticleTranslate('Report', 'en');
    $english->setMaster($article);

    self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voteForOwner($kit, $english));
  }

  /**
   * Two translations of the same master are two owners: the first one opening the file wins.
   */
  public function testTwoTranslationsOfTheSameMasterAreTwoOwners(): void
  {
    [$kit, , $french, $english] = $this->translatedArticle('fr');
    $block = new Document();
    $this->owners($kit, $block, [[$french, false], [$english, false]]);

    self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($kit, $block));
  }

  /**
   * The URL of another context than the current one does not open the file.
   */
  public function testAUrlOutOfTheCurrentContext(): void
  {
    $kit = new SeoKit(['languages' => ['fr', 'en']]);
    $page = $kit->page('Page');
    $kit->save();
    $kit->requestStack->push(Request::create('/'));
    $kit->httpRequest->setLanguage('fr');
    $french = $kit->url($page, new UrlContext(null, 'fr'));
    self::assertInstanceOf(UrlParameter::class, $french);
    $french->setStatus(PublicationStatus::Unpublished);
    $kit->save();
    $block = new Document();
    $this->owners($kit, $block, [[$page, false]]);

    self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->vote($kit, $block), 'Only the English URL is published.');
    $kit->httpRequest->setLanguage('en');
    self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($kit, $block));
  }

  /**
   * A file used by several owners is opened as soon as one of them opens it; an owner given twice counts once.
   */
  public function testTheFirstOwnerOpeningTheFileWins(): void
  {
    $kit = new SeoKit();
    $private = $kit->page('Private');
    $draft = $kit->page('Draft');
    $public = $kit->page('Public');
    $kit->save();
    $kit->protect($private, [$kit->passwordList('Customers', ['secret'])]);
    $url = $kit->url($draft);
    self::assertInstanceOf(UrlParameter::class, $url);
    $url->setStatus(PublicationStatus::Draft);
    $kit->save();
    $this->session($kit);

    $document = new Document();
    $this->owners($kit, $document, [[$private, false], [$draft, false], [new \stdClass(), false]]);
    self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->vote($kit, $document), 'No owner opens it.');

    $other = new Document();
    $this->owners($kit, $other, [[$private, false], [$draft, false], [$public, false], [$private, false]]);
    self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($kit, $other));
  }

  /**
   * The voter never refuses: another voter (the role of entity-file-bundle) decides.
   */
  public function testTheVoterNeverRefuses(): void
  {
    $kit = new SeoKit();
    $private = $kit->page('Private');
    $kit->save();
    $kit->protect($private);
    $this->session($kit);
    $document = new Document();
    $this->owners($kit, $document, [[$private, true], [new \stdClass(), false]]);

    foreach ([$this->file($private), $this->file($document), $this->file(new Document())] as $file)
    {
      self::assertNotSame(VoterInterface::ACCESS_DENIED, $this->voter($kit)->vote(new NullToken(), $file, [PrivateFileVoter::ATTRIBUTE]));
    }
  }

  /**
   * An article translated in fr and en ("report" in both), the current context fr, the URL of a language protected by
   * the list "Customers" (password "secret").
   *
   * @return array{SeoKit, Article, ArticleTranslate, ArticleTranslate}
   */
  private function translatedArticle(?string $protectedLanguage): array
  {
    $kit = new SeoKit(['languages' => ['fr', 'en']]);
    $this->session($kit);
    $kit->httpRequest->setLanguage('fr');
    $article = new Article();
    $french = new ArticleTranslate('Report', 'fr');
    $english = new ArticleTranslate('Report', 'en');
    $article->addTranslateByLanguage($french)->addTranslateByLanguage($english);
    $kit->doctrine->persist($article);
    $kit->doctrine->flush();
    self::assertSame('report', $kit->url($article, $kit->context('fr'))?->getPath());
    self::assertSame('report', $kit->url($article, $kit->context('en'))?->getPath());
    if (null !== $protectedLanguage)
    {
      $kit->protect($article, [$kit->passwordList('Customers', ['secret'])], $kit->context($protectedLanguage));
    }

    return [$kit, $article, $french, $english];
  }

  /**
   * The visitor gives the password of the URL of the article in a language.
   */
  private function unlockArticle(SeoKit $kit, Article $article, string $language): void
  {
    $indexedUrl = $kit->index->findByObject($article, $kit->context($language));
    self::assertNotNull($indexedUrl);
    self::assertTrue($this->checker($kit)->unlock($indexedUrl, 'secret'));
  }

  /**
   * The vote on the file of a block whose owner (given by the event) is an object.
   */
  private function voteForOwner(SeoKit $kit, object $owner): int
  {
    $block = new Document();
    $this->owners($kit, $block, [[$owner, false]]);

    return $this->vote($kit, $block);
  }

  /**
   * The owners given by the other bundles for the file of an object.
   *
   * @param FileInterface<object>     $object
   * @param list<array{object, bool}> $owners object and public
   */
  private function owners(SeoKit $kit, FileInterface $object, array $owners): void
  {
    $kit->dispatcher->addListener(FileOwnerEvent::NAME, static function (FileOwnerEvent $event) use ($object, $owners): void {
      if ($event->getPrivateFile()->object === $object)
      {
        foreach ($owners as [$owner, $public])
        {
          $event->addOwner($owner, $public);
        }
      }
    });
  }

  /**
   * @param FileInterface<object> $object
   */
  private function vote(SeoKit $kit, FileInterface $object, ?Vote $vote = null): int
  {
    return $this->voter($kit)->vote(new NullToken(), $this->file($object), [PrivateFileVoter::ATTRIBUTE], $vote);
  }

  private function unlock(SeoKit $kit, Page $page, string $password): void
  {
    $indexedUrl = $kit->index->find(Page::class, $page->getId());
    self::assertNotNull($indexedUrl);
    self::assertTrue($this->checker($kit)->unlock($indexedUrl, $password));
  }

  /**
   * @param FileInterface<object> $object
   *
   * @return PrivateFile<object>
   */
  private function file(FileInterface $object): PrivateFile
  {
    return new PrivateFile($object, 'file', new \ReflectionClass(FieldFileMapping::class)->newInstanceWithoutConstructor());
  }

  private function session(SeoKit $kit): void
  {
    $session = new Session(new MockArraySessionStorage());
    $session->start();
    $request = Request::create('/file');
    $request->setSession($session);
    $kit->requestStack->push($request);
  }

  /**
   * @return ProtectionChecker<object>
   */
  private function checker(SeoKit $kit): ProtectionChecker
  {
    return new ProtectionChecker($kit->requestStack, $kit->passwordLists, $kit->configuration, SeoKit::SECRET);
  }

  /**
   * @return FileAccessVoter<object>
   */
  private function voter(SeoKit $kit): FileAccessVoter
  {
    return new FileAccessVoter($kit->index, $this->checker($kit), $kit->dispatcher, $kit->registry, $kit->contextProvider);
  }
}

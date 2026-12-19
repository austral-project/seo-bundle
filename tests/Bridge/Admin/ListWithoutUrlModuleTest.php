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

namespace Austral\SeoBundle\Tests\Bridge\Admin;

use Austral\SeoBundle\Bridge\Admin\UrlModuleLocator;

/**
 * The module of the URLs disabled by the application: the status of the URLs is shown, read only, in the lists of the
 * objects.
 */
final class ListWithoutUrlModuleTest extends AdminWebTestCase
{
  protected static bool $withUrlModule = false;

  public function testTheStatusIsReadOnlyWithoutTheModuleOfTheUrls(): void
  {
    $page = $this->page('About');
    $this->login('root');

    $crawler = $this->client->request('GET', '/austral-admin/pages');

    self::assertResponseIsSuccessful();
    $cell = $crawler->filter("#list-pages-urlStatus_default_en-{$page->getId()}");
    self::assertStringContainsString('Published', $cell->text());
    self::assertCount(0, $cell->filter('form'), 'No toggle without the module of the URLs.');
    self::assertCount(1, $crawler->filter('th.austral-list-header--urlAccess'), 'The access is always shown.');

    // No route of the admin for the module: the path goes to the pages of the site of the test application
    $this->client->request('GET', '/austral-admin/seo/url');
    self::assertSame('page', $this->client->getResponse()->getContent(), 'The module of the URLs is disabled.');
  }

  /**
   * No module of the URLs for UrlModuleLocator.
   */
  public function testTheModuleOfTheUrlsIsNotFound(): void
  {
    $locator = static::getContainer()->get(UrlModuleLocator::class);
    self::assertInstanceOf(UrlModuleLocator::class, $locator);

    self::assertNull($locator->find());
  }
}

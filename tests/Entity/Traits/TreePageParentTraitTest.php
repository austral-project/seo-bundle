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

namespace Austral\SeoBundle\Tests\Entity\Traits;

use Austral\SeoBundle\Tests\Fixtures\TreePageObject;
use PHPUnit\Framework\TestCase;

/**
 * The parents of TreePageParentTrait: one by domain, the parent without domain for the other domains.
 */
final class TreePageParentTraitTest extends TestCase
{
  public function testWithoutParent(): void
  {
    $object = new TreePageObject();

    self::assertNull($object->getTreePageParent());
    self::assertNull($object->getTreePageParent('a'));
  }

  public function testTheParentWithoutDomainIsTheParentOfEveryDomain(): void
  {
    $parent = new TreePageObject();
    $object = new TreePageObject();

    self::assertSame($object, $object->addTreePageParent($parent));
    self::assertSame($parent, $object->getTreePageParent());
    self::assertSame($parent, $object->getTreePageParent('a'));
  }

  public function testTheParentOfADomain(): void
  {
    $parent = new TreePageObject();
    $parentOfA = new TreePageObject();
    $object = new TreePageObject();
    $object->addTreePageParent($parent)->addTreePageParent($parentOfA, 'a');

    self::assertSame($parentOfA, $object->getTreePageParent('a'));
    self::assertSame($parent, $object->getTreePageParent('b'));
    self::assertSame($parent, $object->getTreePageParent());
  }

  public function testAParentOfADomainOnly(): void
  {
    $parentOfA = new TreePageObject();
    $object = new TreePageObject();
    $object->addTreePageParent($parentOfA, 'a');

    self::assertSame($parentOfA, $object->getTreePageParent('a'));
    self::assertNull($object->getTreePageParent('b'));
    self::assertNull($object->getTreePageParent());
  }
}

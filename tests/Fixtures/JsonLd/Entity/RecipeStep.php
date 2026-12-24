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

namespace Austral\SeoBundle\Tests\Fixtures\JsonLd\Entity;

use Austral\EntityBundle\Entity\Entity;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\Uuid;

/**
 * Step of a recipe: an element of a list of the JSON-LD ("%item.text%").
 *
 * @extends Entity<object>
 */
#[ORM\Table(name: 'test_json_ld_recipe_step')]
#[ORM\Entity]
class RecipeStep extends Entity
{
  /**
   * @var string
   */
  #[ORM\Id]
  #[ORM\Column(type: Types::STRING, length: 40)]
  protected string $id;

  /**
   * @var Recipe
   */
  #[ORM\ManyToOne(targetEntity: Recipe::class, inversedBy: 'steps')]
  #[ORM\JoinColumn(name: 'recipe_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
  protected Recipe $recipe;

  /**
   * @var string
   */
  #[ORM\Column(type: Types::TEXT)]
  protected string $text;

  /**
   * @var int
   */
  #[ORM\Column(type: Types::INTEGER)]
  protected int $position;

  /**
   * RecipeStep constructor
   *
   * @param Recipe $recipe
   * @param string $text
   * @param int    $position
   */
  public function __construct(Recipe $recipe, string $text, int $position)
  {
    parent::__construct();
    $this->id = Uuid::uuid4()->toString();
    $this->recipe = $recipe;
    $this->text = $text;
    $this->position = $position;
  }

  /**
   * {@inheritDoc}
   */
  public function getId(): string
  {
    return $this->id;
  }

  /**
   * @return Recipe
   */
  public function getRecipe(): Recipe
  {
    return $this->recipe;
  }

  /**
   * @return string
   */
  public function getText(): string
  {
    return $this->text;
  }

  /**
   * @return int
   */
  public function getPosition(): int
  {
    return $this->position;
  }
}

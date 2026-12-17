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

namespace Austral\SeoBundle\Tests\Fixtures;

use Psr\Log\AbstractLogger;

/**
 * Logger of the logging middleware of DBAL: the SQL queries sent to the database.
 */
final class QueryLogger extends AbstractLogger
{
  /**
   * @var list<string>
   */
  public array $queries = [];

  /**
   * {@inheritDoc}
   *
   * @param mixed                $level
   * @param string|\Stringable   $message
   * @param array<string, mixed> $context
   */
  public function log($level, $message, array $context = []): void
  {
    if (isset($context['sql']) && \is_string($context['sql']))
    {
      $this->queries[] = $context['sql'];
    }
  }

  /**
   * selects
   * The SELECT queries sent since the last call of clear().
   *
   * @return list<string>
   */
  public function selects(): array
  {
    return array_values(array_filter($this->queries, static fn (string $sql): bool => str_starts_with(ltrim($sql), 'SELECT')));
  }

  /**
   * clear
   *
   * @return void
   */
  public function clear(): void
  {
    $this->queries = [];
  }
}

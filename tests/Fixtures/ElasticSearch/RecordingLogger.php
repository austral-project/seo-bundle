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

namespace Austral\SeoBundle\Tests\Fixtures\ElasticSearch;

use Psr\Log\AbstractLogger;

/**
 * Logger of the tests: the messages logged, with their level.
 */
final class RecordingLogger extends AbstractLogger
{
  /**
   * @var list<string> "level: message"
   */
  public array $messages = [];

  /**
   * {@inheritDoc}
   *
   * @param mixed                $level
   * @param string|\Stringable   $message
   * @param array<string, mixed> $context
   */
  public function log($level, $message, array $context = []): void
  {
    $this->messages[] = (\is_scalar($level) ? (string) $level : '').': '.$message;
  }
}

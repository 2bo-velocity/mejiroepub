<?php

declare(strict_types=1);

namespace MejiroEPUB\Tests\Support;

use Psr\Log\AbstractLogger;

/**
 * Collects log records for assertions.
 */
final class RecordingLogger extends AbstractLogger
{
    /** @var list<array{level: string, message: string, context: array<mixed>}> */
    public array $records = [];

    /**
     * @param mixed        $level
     * @param array<mixed> $context
     */
    public function log($level, string|\Stringable $message, array $context = []): void
    {
        $this->records[] = ['level' => (string) $level, 'message' => (string) $message, 'context' => $context];
    }

    /**
     * @return list<array{level: string, message: string, context: array<mixed>}>
     */
    public function at(string $level): array
    {
        return \array_values(\array_filter($this->records, static fn (array $r): bool => $r['level'] === $level));
    }
}

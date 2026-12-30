<?php

namespace Automatio\Bundle\Event;

use Automatio\Markdown;
use Automatio\Task;

/**
 * A task has ended. Look at $task->isCompleted() first: a task can also fail, be stopped, or wait for an answer.
 */
final class TaskFinished
{
    /** @param array<string, scalar|null> $context The values you gave to RunTask */
    public function __construct(public readonly Task $task, public readonly array $context, public readonly string $key)
    {
    }

    /** The answer as escaped HTML, safe to show. */
    public function html(): string
    {
        return Markdown::toHtml((string) $this->task->result);
    }
}

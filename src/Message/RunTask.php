<?php

namespace Automatio\Bundle\Message;

use Automatio\Client;

/**
 * Hand this to the message bus and route it to an async transport. When the task ends, the event
 * TaskFinished is dispatched with the answer and your $context.
 */
final class RunTask
{
    public readonly string $key;

    /**
     * @param array<string, scalar|null>                       $context Your own small values, for example ['product' => 7]
     * @param string|null                                      $key     The same key never starts a second task
     * @param array{conversationId?: string, model?: string}   $options
     */
    public function __construct(
        public readonly string $goal,
        public readonly array $context = [],
        ?string $key = null,
        public readonly array $options = [],
        /** @internal */
        public readonly ?string $taskId = null,
        /** @internal */
        public readonly ?int $since = null,
    ) {
        $this->key = $key ?? Client::newIdempotencyKey();
    }

    /** @internal */
    public function next(string $taskId): self
    {
        return new self($this->goal, $this->context, $this->key, $this->options, $taskId, $this->since ?? time());
    }
}

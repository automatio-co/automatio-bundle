<?php

namespace Automatio\Bundle\MessageHandler;

use Automatio\AutomatioException;
use Automatio\Bundle\Event\TaskFinished;
use Automatio\Bundle\Message\RunTask;
use Automatio\Client;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Starts a task, then looks at it every few seconds in a message of its own until it ends.
 */
final class RunTaskHandler
{
    public function __construct(
        private readonly Client $client,
        private readonly MessageBusInterface $bus,
        private readonly EventDispatcherInterface $events,
        private readonly int $poll,
        private readonly int $giveUpAfter,
    ) {
    }

    public function __invoke(RunTask $message): void
    {
        try {
            // The idempotency key makes a repeated start safe: Automatio answers with the same task.
            $task = null === $message->taskId
                ? $this->client->startTask($message->goal, $message->key, $message->options)
                : $this->client->getTask($message->taskId);
            if (null === $message->taskId && $task->hasEnded()) {
                $task = $this->client->getTask($task->id);
            }
        } catch (AutomatioException $e) {
            // A refusal (a wrong key, no credits) does not get better by trying again.
            if ($e->wasRefused() && 429 !== $e->getStatus()) {
                throw new UnrecoverableMessageHandlingException($e->getMessage(), $e->getStatus(), $e);
            }
            throw $e;
        }

        if ($task->hasEnded()) {
            $this->events->dispatch(new TaskFinished($task, $message->context, $message->key));

            return;
        }
        if (null !== $message->since && time() - $message->since > $this->giveUpAfter * 60) {
            throw new UnrecoverableMessageHandlingException('The task '.$task->id.' still runs. Your app stopped looking at it.');
        }
        $this->bus->dispatch($message->next($task->id), [new DelayStamp($this->poll * 1000)]);
    }
}

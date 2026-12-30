# Automatio for Symfony

Hand research and web tasks to the [Automatio](https://automatio.ai) agent through Messenger and get an event with the answer. The agent searches the web, opens pages, reads and compares them, and answers in Markdown with its sources.

```bash
composer require automatio/automatio-bundle
```

Symfony 6.4, 7 and 8, PHP 8.2 or newer. Without Flex, add `Automatio\Bundle\AutomatioBundle::class => ['all' => true]` to `config/bundles.php`.

## Set up

Make an API key at [automatio.ai/integrations](https://automatio.ai/integrations?tab=api-keys), switch on agent runs for it and give it a credit limit. New accounts start with 1,000 free credits, without a card.

```
# .env.local
AUTOMATIO_API_KEY=aut_...
```

```yaml
# config/packages/messenger.yaml
framework:
    messenger:
        routing:
            Automatio\Bundle\Message\RunTask: async
```

## A task from the queue

```php
use Automatio\Bundle\Message\RunTask;

$bus->dispatch(new RunTask(
    'Find three public reviews of '.$product->getName().' and sum up what buyers praise and criticise. Name your sources.',
    ['product' => $product->getId()],
));
```

When the task ends, your listener gets the answer and your own values:

```php
use Automatio\Bundle\Event\TaskFinished;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener]
final class SaveReviewSummary
{
    public function __construct(private ProductRepository $products, private EntityManagerInterface $em) {}

    public function __invoke(TaskFinished $event): void
    {
        if (!$event->task->isCompleted() || !isset($event->context['product'])) {
            return;
        }
        $this->products->find($event->context['product'])?->setReviewSummary($event->task->result); // Markdown
        $this->em->flush();
        // $event->html() is the answer as escaped HTML, safe to show
    }
}
```

A task takes from ten seconds to many minutes. No worker waits for it: a message looks at the task, and a new one is sent for the next look with a delay (every 15 seconds, for at most two hours). The transport must support delays, as Doctrine, Redis and AMQP do.

Pass your own idempotency key as the third argument, for example `'reviews-'.$id.'-2026-12'`, and the same work is never started twice. A refusal, such as a wrong key or an account without credits, is not tried again and goes to your failure transport.

```yaml
# config/packages/automatio.yaml, the values are the defaults
automatio:
    key: '%env(default::AUTOMATIO_API_KEY)%'
    poll: 15            # seconds between two looks
    give_up_after: 120  # minutes
```

## Search, read, screenshot

Inject `Automatio\Client`, the [PHP client](https://github.com/automatio-co/automatio-php) on top of Symfony's HTTP client:

```php
public function __construct(private Automatio\Client $automatio) {}

$results = $this->automatio->search('open source heat pump controllers', ['country' => 'de']);
$page = $this->automatio->readPage('https://example.com');   // title and Markdown
```

## On the command line

```bash
bin/console automatio:ask "Which PHP versions still get security fixes? Name the source."
```

An AI writes the answers, so check what you publish. Calls spend credits of the key's owner; prices are in the [API documentation](https://automatio.ai/api-docs). Questions: support@automatio.ai.

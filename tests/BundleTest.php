<?php

namespace Automatio\Bundle\Tests;

use Automatio\Bundle\AutomatioBundle;
use Automatio\Bundle\Event\TaskFinished;
use Automatio\Bundle\Message\RunTask;
use Automatio\Client;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Messenger\Exception\HandlerFailedException;

final class BundleTest extends TestCase
{
    /** @var list<array{string, string, array<string, mixed>}> */
    private array $requests = [];

    public function testATaskEndsInAnEventWithTheAnswerAndTheContext(): void
    {
        $kernel = $this->kernel([
            [200, ['jobId' => 'job-1', 'status' => 'running']],
            [200, ['status' => 'running']],
            [200, ['status' => 'completed', 'result' => "# Done\n\n<b>x</b>", 'creditsSpent' => 12]],
        ]);
        $events = [];
        $kernel->getContainer()->get('event_dispatcher')->addListener(TaskFinished::class, function (TaskFinished $event) use (&$events) {
            $events[] = $event;
        });

        // Without an async route every message is handled at once.
        $kernel->getContainer()->get('test.bus')->dispatch($message = new RunTask('Compare the prices.', ['product' => 7]));

        self::assertCount(1, $events);
        self::assertSame(['product' => 7], $events[0]->context);
        self::assertSame($message->key, $events[0]->key);
        self::assertTrue($events[0]->task->isCompleted());
        self::assertSame('job-1', $events[0]->task->id);
        self::assertStringNotContainsString('<b>', $events[0]->html());
        self::assertCount(3, $this->requests);
        self::assertContains('Authorization: Bearer test-key', $this->requests[0][2]['headers']);
        self::assertSame(0, $this->requests[0][2]['max_redirects']);
    }

    public function testARefusalIsNotTriedAgain(): void
    {
        $kernel = $this->kernel([[402, ['error' => 'Insufficient credits']]]);
        try {
            $kernel->getContainer()->get('test.bus')->dispatch(new RunTask('Goal'));
            self::fail('The message was handled.');
        } catch (HandlerFailedException $e) {
            self::assertInstanceOf(\Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException::class, $e->getPrevious());
        }
        self::assertCount(1, $this->requests);
    }

    public function testTheClientAndTheCommand(): void
    {
        $kernel = $this->kernel([
            [200, ['data' => ['results' => [['title' => 'One', 'url' => 'https://example.com']]]]],
            [200, ['jobId' => 'job-2', 'status' => 'completed']],
            [200, ['status' => 'completed', 'result' => 'The <info>answer</info>.']],
        ]);
        self::assertSame('One', $kernel->getContainer()->get('test.client')->search('heat pumps')[0]['title']);

        $tester = new CommandTester((new Application($kernel))->find('automatio:ask'));
        self::assertSame(0, $tester->execute(['goal' => 'A question']));
        self::assertSame("The <info>answer</info>.\n", $tester->getDisplay(true));
    }

    /** @param list<array{int, array<string, mixed>}> $answers */
    private function kernel(array $answers): Kernel
    {
        Responses::$answer = function (string $method, string $url, array $options) use (&$answers) {
            $this->requests[] = [$method, $url, $options];
            [$status, $body] = array_shift($answers);

            return new MockResponse(json_encode($body), ['http_code' => $status]);
        };
        $kernel = new class('test', true) extends Kernel {
            use MicroKernelTrait;

            public function registerBundles(): iterable
            {
                return [new FrameworkBundle(), new AutomatioBundle()];
            }

            protected function configureContainer(ContainerConfigurator $container): void
            {
                $container->extension('framework', ['test' => true, 'secret' => 'test', 'http_method_override' => false, 'http_client' => ['mock_response_factory' => Responses::class], 'messenger' => ['default_bus' => 'messenger.bus.default', 'buses' => ['messenger.bus.default' => null]]]);
                $container->extension('automatio', ['key' => 'test-key']);
                $container->services()
                    ->set(Responses::class)
                    ->alias('test.bus', 'messenger.default_bus')->public()
                    ->alias('test.client', Client::class)->public();
            }

            protected function configureRoutes(): void
            {
            }

            public function getCacheDir(): string
            {
                return sys_get_temp_dir().'/automatio-bundle-'.getmypid();
            }

            public function getLogDir(): string
            {
                return $this->getCacheDir();
            }
        };
        $kernel->boot();

        return $kernel;
    }

    protected function tearDown(): void
    {
        restore_exception_handler();
    }
}

final class Responses
{
    public static \Closure $answer;

    /** @param array<string, mixed> $options */
    public function __invoke(string $method, string $url, array $options): MockResponse
    {
        return (self::$answer)($method, $url, $options);
    }
}

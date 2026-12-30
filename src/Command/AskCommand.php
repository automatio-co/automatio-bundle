<?php

namespace Automatio\Bundle\Command;

use Automatio\AutomatioException;
use Automatio\Client;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('automatio:ask', 'Hands a task to the Automatio agent and prints its answer')]
final class AskCommand extends Command
{
    public function __construct(private readonly Client $client)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('goal', InputArgument::REQUIRED, 'What the agent should do')
            ->addOption('wait', null, InputOption::VALUE_REQUIRED, 'How many seconds to wait at most', '600');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        try {
            $task = $this->client->runTask((string) $input->getArgument('goal'), (int) $input->getOption('wait'));
        } catch (AutomatioException $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }
        if ($task->isCompleted()) {
            $output->writeln((string) $task->result, OutputInterface::OUTPUT_RAW);

            return Command::SUCCESS;
        }
        $io->warning($task->question() ?? 'The task '.$task->id.' has the status '.$task->status.'.');

        return Command::FAILURE;
    }
}

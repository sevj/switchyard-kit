<?php

declare(strict_types=1);

namespace Switchyard\Kit\Command;

use Switchyard\Kit\User\UserStore;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * @internal
 */
#[AsCommand('switchyard:user:setup', 'Create the suite\'s user table when it is missing')]
final class SetupUsersCommand extends Command
{
    public function __construct(private readonly UserStore $store)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('dump-sql', null, InputOption::VALUE_NONE, 'Print the SQL instead of running it, for a migration');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        if (true === $input->getOption('dump-sql')) {
            $output->writeln(array_map(static fn (string $sql): string => $sql.';', $this->store->setupSql()));

            return Command::SUCCESS;
        }

        $io->success([] === $this->store->setup() ? 'The user table already exists.' : 'The user table is created.');

        return Command::SUCCESS;
    }
}

<?php

declare(strict_types=1);

namespace Switchyard\Kit\Command;

use Switchyard\Kit\Partner\PartnerStore;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * @internal
 */
#[AsCommand('switchyard:partner:setup', 'Create the suite\'s partner table when it is missing')]
final class SetupPartnersCommand extends Command
{
    public function __construct(private readonly PartnerStore $store)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('dump-sql', null, InputOption::VALUE_NONE, 'Print the SQL instead of running it, for a migration');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (true === $input->getOption('dump-sql')) {
            $output->writeln(array_map(static fn (string $sql): string => $sql.';', $this->store->setupSql()));

            return Command::SUCCESS;
        }

        new SymfonyStyle($input, $output)->success([] === $this->store->setup() ? 'The partner table already exists.' : 'The partner table is created.');

        return Command::SUCCESS;
    }
}

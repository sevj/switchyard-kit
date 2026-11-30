<?php

declare(strict_types=1);

namespace Switchyard\Kit\Command;

use Switchyard\Kit\Health\HealthReport;
use Switchyard\Kit\Product\ProductInterface;
use Switchyard\Kit\Schema\SchemaHealth;
use Switchyard\Kit\Schema\SchemaProviderInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Creates and updates the tables of every installed Switchyard product (storage-plan-2026-11-30.md, section 3).
 *
 * @internal
 */
#[AsCommand('switchyard:setup', 'Create or update the tables of every installed Switchyard product')]
final class SetupCommand extends Command
{
    /**
     * @param iterable<SchemaProviderInterface> $providers
     * @param iterable<ProductInterface>        $products
     */
    public function __construct(
        private readonly iterable $providers,
        private readonly iterable $products,
        private readonly ?SchemaHealth $health = null,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('dump-sql', null, InputOption::VALUE_NONE, 'Print the SQL instead of running it, for a migration')
            ->addOption('check', null, InputOption::VALUE_NONE, 'Only tell which products are behind; exit code 1 when one is')
            ->addOption('product', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Only these products (their id, such as "flagman"; "switchyard" for the kit)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        /** @var list<string> $only */
        $only = $input->getOption('product');
        $names = $this->names();
        $providers = [];
        foreach ($this->providers as $provider) {
            if ([] === $only || \in_array($provider->product(), $only, true)) {
                $providers[] = $provider;
            }
        }

        $unknown = array_diff($only, array_map(static fn (SchemaProviderInterface $provider): string => $provider->product(), $providers));
        if ([] !== $unknown) {
            $io->error(\sprintf('No tables are declared for %s. Products with tables: %s.', implode(', ', $unknown), implode(', ', array_unique(array_map(static fn (SchemaProviderInterface $provider): string => $provider->product(), iterator_to_array($this->providers, false))))));

            return Command::INVALID;
        }

        if (true === $input->getOption('dump-sql')) {
            $seen = [];
            foreach ($providers as $provider) {
                $sql = array_values(array_filter($provider->pendingSql(), static fn (string $statement): bool => !isset($seen[$statement])));
                if ([] === $sql) {
                    continue;
                }
                $output->writeln('-- '.($names[$provider->product()] ?? $provider->product()));
                foreach ($sql as $statement) {
                    $seen[$statement] = true;
                    $output->writeln($statement.';');
                }
            }

            return Command::SUCCESS;
        }

        $check = true === $input->getOption('check');
        $rows = [];
        $failed = false;
        $behind = false;
        foreach ($providers as $provider) {
            $product = $provider->product();
            $rows[$product] ??= [$names[$product] ?? $product, 0, 0, null];
            $rows[$product][1] += \count($provider->tables());

            try {
                $count = \count($check ? $provider->pendingSql() : $provider->apply());
                $rows[$product][2] += $count;
            } catch (\Throwable $exception) {
                $rows[$product][3] = $exception->getMessage();
                $failed = true;
            }
        }

        $table = [];
        foreach ($rows as [$name, $tables, $count, $error]) {
            $behind = $behind || $count > 0;
            $table[] = [$name, $tables, match (true) {
                null !== $error => '<error>failed</error> '.$error,
                0 === $count => 'up to date',
                $check => \sprintf('<comment>%d %s pending</comment>', $count, 1 === $count ? 'change' : 'changes'),
                default => \sprintf('<info>%d %s applied</info>', $count, 1 === $count ? 'change' : 'changes'),
            }];
        }
        $io->table(['Product', 'Tables', 'State'], $table);

        if (!$check) {
            $this->health?->forget();
        }

        if ($failed) {
            $io->error('Some tables could not be checked or updated.');

            return Command::FAILURE;
        }
        if ($check && $behind) {
            $io->warning('Run bin/console switchyard:setup to bring them up to date.');

            return Command::FAILURE;
        }

        $io->success($check ? 'Every product\'s tables are up to date.' : 'The tables are up to date.');

        return Command::SUCCESS;
    }

    /**
     * @return array<string, string> product names by id, the kit first
     */
    private function names(): array
    {
        $names = [HealthReport::SUITE => 'Switchyard'];
        foreach ($this->products as $product) {
            $names[$product->id()] = $product->name();
        }

        return $names;
    }
}

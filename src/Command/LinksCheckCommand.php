<?php

declare(strict_types=1);

namespace Switchyard\Kit\Command;

use Switchyard\Kit\Link\LinkChecker;
use Switchyard\Kit\Link\LinkProblem;
use Switchyard\Kit\Link\LinkRegistry;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Lists the links the application declares and fails on what makes the map wrong (links.md, section 4).
 */
#[AsCommand('switchyard:links:check', 'List the declared links and check them: ends that resolve, no dead end; with --strict, no undeclared traffic')]
final class LinksCheckCommand extends Command
{
    public function __construct(
        private readonly LinkRegistry $registry,
        private readonly LinkChecker $checker,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('strict', null, InputOption::VALUE_NONE, 'Also fail when traffic in the window was not declared')
            ->addOption('since', null, InputOption::VALUE_REQUIRED, 'The traffic window, as a relative date', '1 hour')
            ->addOption('no-traffic', null, InputOption::VALUE_NONE, 'Check the declarations only, without asking the products what they saw (in CI)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $strict = true === $input->getOption('strict');
        $since = null;
        if (true !== $input->getOption('no-traffic')) {
            $window = $input->getOption('since');
            $window = \is_string($window) ? $window : '1 hour';
            try {
                $since = new \DateTimeImmutable('-'.ltrim($window, '-'));
            } catch (\Exception) {
                $io->error(\sprintf('"%s" is not a relative date, such as "1 hour" or "2 days".', $window));

                return Command::INVALID;
            }
        }

        $links = $this->registry->declared();
        $rows = [];
        foreach ($links as $link) {
            $rows[] = [(string) $link->from, $link->kind->value, (string) $link->to, $link->declaredBy];
        }
        usort($rows, static fn (array $a, array $b): int => $a <=> $b);
        $io->table(['From', 'Kind', 'To', 'Declared by'], $rows);

        $problems = $this->checker->check($strict, $since);
        $errors = array_values(array_filter($problems, static fn (LinkProblem $problem): bool => $problem->error));
        $warnings = array_values(array_filter($problems, static fn (LinkProblem $problem): bool => !$problem->error));

        if ([] !== $warnings) {
            $io->warning(array_map(static fn (LinkProblem $problem): string => $problem->message, $warnings));
        }
        if ([] !== $errors) {
            $io->error(array_map(static fn (LinkProblem $problem): string => $problem->message, $errors));

            return Command::FAILURE;
        }

        $io->success(\sprintf('%d links declared%s.', \count($links), null === $since ? '' : ', traffic checked since '.$since->format('Y-m-d H:i')));

        return Command::SUCCESS;
    }
}

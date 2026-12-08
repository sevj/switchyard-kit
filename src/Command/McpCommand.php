<?php

declare(strict_types=1);

namespace Switchyard\Kit\Command;

use Switchyard\Kit\Mcp\McpServer;
use Switchyard\Kit\User\UserProvider;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Contracts\Translation\LocaleAwareInterface;

/**
 * The suite's MCP server on standard input and output, for an agent that runs next to the application:
 *
 *     php bin/console switchyard:mcp --user=you@example.com
 *
 * Shell access to the host is the authentication; the user says whose access the agent has.
 *
 * @internal
 */
#[AsCommand('switchyard:mcp', 'Serves the suite\'s MCP server on standard input and output, for an agent acting as a user of the suite.')]
final class McpCommand extends Command
{
    public function __construct(
        private readonly McpServer $server,
        private readonly UserProvider $users,
        private readonly TokenStorageInterface $tokens,
        private readonly ?LocaleAwareInterface $translator = null,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('user', null, InputOption::VALUE_REQUIRED, 'The email of the suite user the agent acts as: it sees what this user can open.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        // Nothing but protocol messages may reach standard output: everything else goes to standard error.
        $errors = new SymfonyStyle($input, $output instanceof \Symfony\Component\Console\Output\ConsoleOutputInterface ? $output->getErrorOutput() : $output);
        $email = $input->getOption('user');
        if (!\is_string($email) || '' === trim($email)) {
            $errors->error('Say whose access the agent has: --user=<email of a suite user>.');

            return Command::INVALID;
        }

        try {
            $user = $this->users->loadUserByIdentifier(trim($email));
        } catch (UserNotFoundException) {
            $errors->error(\sprintf('No enabled suite user "%s".', $email));

            return Command::FAILURE;
        }

        $this->tokens->setToken(new UsernamePasswordToken($user, 'switchyard_mcp', $user->getRoles()));
        $this->translator?->setLocale('en');
        $this->server->serve();

        return Command::SUCCESS;
    }
}

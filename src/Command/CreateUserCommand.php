<?php

declare(strict_types=1);

namespace Switchyard\Kit\Command;

use Switchyard\Kit\User\AccessLevel;
use Switchyard\Kit\User\UserManager;
use Switchyard\Kit\User\UserRuleException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @internal
 */
#[AsCommand('switchyard:user:create', 'Create a user of the suite')]
final class CreateUserCommand extends Command
{
    public function __construct(
        private readonly UserManager $users,
        private readonly ?TranslatorInterface $translator = null,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('email', InputArgument::REQUIRED, 'The email, which is the login')
            ->addOption('password', null, InputOption::VALUE_REQUIRED, 'The password; asked when left out')
            ->addOption('name', null, InputOption::VALUE_REQUIRED, 'The display name')
            ->addOption('suite-admin', null, InputOption::VALUE_NONE, 'Give access to the whole suite: every product, users and settings')
            ->addOption('access', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'An access level for one product, as product=viewer or product=operator');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $email = $input->getArgument('email');
        $email = \is_string($email) ? $email : '';
        $password = $input->getOption('password');

        if (!\is_string($password)) {
            $answer = $io->askHidden('Password ('.UserManager::MIN_PASSWORD_LENGTH.' characters at least)');
            $password = \is_string($answer) ? $answer : '';
        }

        $access = [];

        /** @var list<string> $levels */
        $levels = $input->getOption('access');

        foreach ($levels as $item) {
            [$product, $level] = array_pad(explode('=', $item, 2), 2, '');
            $value = AccessLevel::tryFrom($level);

            if ('' === $product || null === $value) {
                $io->error(\sprintf('"%s" is not an access level: write product=viewer or product=operator.', $item));

                return Command::INVALID;
            }

            $access[$product] = $value;
        }

        try {
            $name = $input->getOption('name');
            $user = $this->users->create($email, $password, \is_string($name) ? $name : null, true === $input->getOption('suite-admin'), $access);
        } catch (UserRuleException $exception) {
            $io->error($this->translator?->trans($exception->getMessage(), [], 'switchyard', 'en') ?? $exception->getMessage());

            return Command::FAILURE;
        }

        $io->success(\sprintf('User %s created%s.', $user->email, $user->suiteAdmin ? ', suite admin' : ''));

        return Command::SUCCESS;
    }
}

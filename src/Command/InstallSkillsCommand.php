<?php

declare(strict_types=1);

namespace Switchyard\Kit\Command;

use Composer\InstalledVersions;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;

/**
 * Copies the agent skills the installed Switchyard packages ship (`skills/<name>/SKILL.md` in each package)
 * into the application, so that a coding agent working on it knows how to use them, at the installed version.
 *
 * @internal
 */
#[AsCommand('switchyard:skills:install', 'Copy the coding agent skills of the installed Switchyard packages into the application')]
final class InstallSkillsCommand extends Command
{
    /** Left in each skill the command installed: what it came from, and that it may replace it. */
    public const string MARKER = '.switchyard-skill.json';

    private readonly Filesystem $filesystem;

    /**
     * @param ?\Closure(): array<string, array{path: string, version: string}> $packages the installed packages
     *                                                                                   by name; Composer's by default
     */
    public function __construct(
        private readonly string $projectDir,
        private readonly ?\Closure $packages = null,
    ) {
        parent::__construct();
        $this->filesystem = new Filesystem();
    }

    protected function configure(): void
    {
        $this
            ->addOption('target', null, InputOption::VALUE_REQUIRED, 'Where the skills go, relative to the project directory', '.claude/skills')
            ->addOption('check', null, InputOption::VALUE_NONE, 'Only tell whether the installed skills match the packages; exit code 1 when one is missing or outdated')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Replace a skill of the same name that this command did not install')
            ->setHelp(<<<'HELP'
                Each Switchyard package ships the skills that teach a coding agent (Claude Code and others reading
                <comment>.claude/skills</comment>) to use it. Run this command after installing or updating a package, or add it to
                composer.json so it runs by itself:

                  <info>"scripts": { "post-install-cmd": ["@php bin/console switchyard:skills:install"],
                               "post-update-cmd": ["@php bin/console switchyard:skills:install"] }</info>

                A skill this command installed is replaced at each run; a skill of the same name written by hand is left
                alone unless <comment>--force</comment>. Commit the skills with the application, like any other project file.
                HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        /** @var string $target */
        $target = $input->getOption('target');
        $target = Path::makeAbsolute($target, $this->projectDir);
        $check = true === $input->getOption('check');
        $force = true === $input->getOption('force');

        $rows = [];
        $behind = false;
        $skipped = false;
        foreach ($this->skills() as $name => $skill) {
            $destination = $target.'/'.$name;
            $installed = $this->marker($destination);
            $state = match (true) {
                !is_dir($destination) => 'missing',
                null === $installed && !$force => 'not ours',
                $this->fingerprint($skill['path']) === $this->fingerprint($destination) => 'up to date',
                default => 'outdated',
            };

            if ('not ours' === $state) {
                $skipped = true;
                $rows[] = [$name, $skill['package'], '<comment>left alone</comment>: written by hand, --force replaces it'];
                continue;
            }
            if ('up to date' === $state) {
                $rows[] = [$name, $skill['package'], 'up to date'];
                continue;
            }

            $behind = true;
            if ($check) {
                $rows[] = [$name, $skill['package'], \sprintf('<comment>%s</comment>', $state)];
                continue;
            }

            $this->filesystem->remove($destination);
            $this->filesystem->mirror($skill['path'], $destination);
            $this->filesystem->dumpFile($destination.'/'.self::MARKER, json_encode(['package' => $skill['package'], 'version' => $skill['version']], \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR)."\n");
            $rows[] = [$name, $skill['package'], 'missing' === $state ? '<info>installed</info>' : '<info>updated</info>'];
        }

        if ([] === $rows) {
            $io->note('No installed Switchyard package ships a skill.');

            return Command::SUCCESS;
        }

        $io->table(['Skill', 'From', 'State'], $rows);
        $where = Path::makeRelative($target, $this->projectDir);

        if ($check) {
            if ($behind) {
                $io->warning('Run bin/console switchyard:skills:install to bring them up to date.');

                return Command::FAILURE;
            }
            $io->success(\sprintf('The skills in %s match the installed packages.', $where));

            return Command::SUCCESS;
        }

        $io->success(\sprintf('The skills are in %s.%s', $where, $skipped ? ' Some were left alone: see above.' : ''));

        return Command::SUCCESS;
    }

    /**
     * @return array<string, array{path: string, package: string, version: string}> by skill name
     */
    private function skills(): array
    {
        $skills = [];
        $packages = ($this->packages ?? self::installedPackages(...))();
        ksort($packages);
        foreach ($packages as $package => $installed) {
            foreach (glob($installed['path'].'/skills/*/SKILL.md') ?: [] as $file) {
                $skills[basename(\dirname($file))] = ['path' => \dirname($file), 'package' => $package, 'version' => $installed['version']];
            }
        }

        return $skills;
    }

    /**
     * @return array<string, array{path: string, version: string}>
     */
    private static function installedPackages(): array
    {
        $packages = [];
        foreach (InstalledVersions::getInstalledPackages() as $package) {
            $path = str_starts_with($package, 'sevj/') ? InstalledVersions::getInstallPath($package) : null;
            if (null !== $path && is_dir($path)) {
                $packages[$package] = ['path' => $path, 'version' => InstalledVersions::getPrettyVersion($package) ?? 'unknown'];
            }
        }

        return $packages;
    }

    /**
     * @return ?array{package?: string, version?: string}
     */
    private function marker(string $directory): ?array
    {
        $file = $directory.'/'.self::MARKER;
        if (!is_file($file)) {
            return null;
        }

        $marker = json_decode((string) file_get_contents($file), true);

        /** @var array{package?: string, version?: string} */
        return \is_array($marker) ? $marker : [];
    }

    /**
     * The files of a skill and their content, the marker left out.
     */
    private function fingerprint(string $directory): string
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if (!$file instanceof \SplFileInfo || !$file->isFile() || self::MARKER === $file->getFilename()) {
                continue;
            }
            $files[Path::makeRelative($file->getPathname(), $directory)] = hash_file('xxh128', $file->getPathname());
        }
        ksort($files);

        return hash('xxh128', serialize($files));
    }
}

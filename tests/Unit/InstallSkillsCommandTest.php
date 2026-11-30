<?php

declare(strict_types=1);

namespace Switchyard\Kit\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Switchyard\Kit\Command\InstallSkillsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

final class InstallSkillsCommandTest extends TestCase
{
    private string $root;
    private Filesystem $filesystem;

    protected function setUp(): void
    {
        $this->filesystem = new Filesystem();
        $this->root = sys_get_temp_dir().'/switchyard-kit-skills-'.bin2hex(random_bytes(4));
        $this->filesystem->dumpFile($this->root.'/vendor/sevj/fluxx/skills/fluxx/SKILL.md', "---\nname: fluxx\n---\nv1\n");
        $this->filesystem->dumpFile($this->root.'/vendor/sevj/fluxx/skills/fluxx/references/workflows.md', "steps\n");
        $this->filesystem->dumpFile($this->root.'/vendor/sevj/switchyard-kit/skills/switchyard/SKILL.md', "---\nname: switchyard\n---\n");
        $this->filesystem->mkdir($this->root.'/vendor/sevj/switchyard-ui');
        $this->filesystem->mkdir($this->root.'/app');
    }

    protected function tearDown(): void
    {
        $this->filesystem->remove($this->root);
    }

    public function testCopiesEverySkillWithItsReferencesAndThenFindsThemUpToDate(): void
    {
        $install = $this->tester();
        self::assertSame(Command::SUCCESS, $install->execute([]));
        self::assertFileExists($this->root.'/app/.claude/skills/fluxx/references/workflows.md');
        self::assertFileExists($this->root.'/app/.claude/skills/switchyard/SKILL.md');
        self::assertStringContainsString('"version": "2.8.0"', (string) file_get_contents($this->root.'/app/.claude/skills/fluxx/'.InstallSkillsCommand::MARKER));

        $check = $this->tester();
        self::assertSame(Command::SUCCESS, $check->execute(['--check' => true]));
        self::assertStringContainsString('up to date', $check->getDisplay());
    }

    public function testReplacesWhatItInstalledWhenThePackageChanges(): void
    {
        $this->tester()->execute([]);
        $this->filesystem->dumpFile($this->root.'/vendor/sevj/fluxx/skills/fluxx/SKILL.md', "---\nname: fluxx\n---\nv2\n");
        $this->filesystem->remove($this->root.'/vendor/sevj/fluxx/skills/fluxx/references');

        $check = $this->tester();
        self::assertSame(Command::FAILURE, $check->execute(['--check' => true]), 'The check says the skill is outdated…');
        self::assertStringContainsString('v1', (string) file_get_contents($this->root.'/app/.claude/skills/fluxx/SKILL.md'), '…and changes nothing.');

        self::assertSame(Command::SUCCESS, $this->tester()->execute([]));
        self::assertStringContainsString('v2', (string) file_get_contents($this->root.'/app/.claude/skills/fluxx/SKILL.md'));
        self::assertDirectoryDoesNotExist($this->root.'/app/.claude/skills/fluxx/references', 'A file the package dropped goes too.');
    }

    public function testLeavesASkillWrittenByHandAloneUnlessForced(): void
    {
        $this->filesystem->dumpFile($this->root.'/app/.claude/skills/fluxx/SKILL.md', "my own notes\n");

        $install = $this->tester();
        self::assertSame(Command::SUCCESS, $install->execute([]));
        self::assertStringContainsString('left alone', $install->getDisplay());
        self::assertSame("my own notes\n", file_get_contents($this->root.'/app/.claude/skills/fluxx/SKILL.md'));
        self::assertFileExists($this->root.'/app/.claude/skills/switchyard/SKILL.md');

        self::assertSame(Command::SUCCESS, $this->tester()->execute(['--force' => true]));
        self::assertStringContainsString('v1', (string) file_get_contents($this->root.'/app/.claude/skills/fluxx/SKILL.md'));
    }

    public function testInstallsWhereItIsTold(): void
    {
        self::assertSame(Command::SUCCESS, $this->tester()->execute(['--target' => 'tools/agents']));
        self::assertFileExists($this->root.'/app/tools/agents/switchyard/SKILL.md');
    }

    private function tester(): CommandTester
    {
        $vendor = $this->root.'/vendor/sevj';

        return new CommandTester(new InstallSkillsCommand($this->root.'/app', static fn (): array => [
            'sevj/fluxx' => ['path' => $vendor.'/fluxx', 'version' => '2.8.0'],
            'sevj/switchyard-kit' => ['path' => $vendor.'/switchyard-kit', 'version' => '1.4.0'],
            'sevj/switchyard-ui' => ['path' => $vendor.'/switchyard-ui', 'version' => '1.4.0'],
        ]));
    }
}

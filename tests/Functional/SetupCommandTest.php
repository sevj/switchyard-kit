<?php

declare(strict_types=1);

namespace Switchyard\Kit\Tests\Functional;

use PHPUnit\Framework\TestCase;
use Switchyard\Kit\Health\HealthCheck;
use Switchyard\Kit\Health\HealthStatus;
use Switchyard\Kit\Schema\SchemaHealth;
use Switchyard\Kit\Tests\Fixtures\UsersKernel;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DependencyInjection\ContainerInterface;

final class SetupCommandTest extends TestCase
{
    private UsersKernel $kernel;

    protected function setUp(): void
    {
        @mkdir(\dirname(UsersKernel::database()), 0777, true);
        @unlink(UsersKernel::database());
        $this->kernel = new UsersKernel();
        $this->kernel->boot();
        // The answer of an earlier test, on another database, may still be cached.
        $this->health()->forget();
    }

    protected function tearDown(): void
    {
        $this->kernel->shutdown();
    }

    public function testCreatesTheKitsTablesAndThenReportsThemUpToDate(): void
    {
        $check = $this->tester();
        self::assertSame(Command::FAILURE, $check->execute(['--check' => true]), 'Nothing exists yet.');
        self::assertStringContainsString('pending', $check->getDisplay());
        self::assertSame(HealthStatus::Warning, $this->healthStatus());

        $dump = $this->tester();
        $dump->execute(['--dump-sql' => true]);
        self::assertStringContainsString('CREATE TABLE switchyard_user', $dump->getDisplay());
        self::assertStringContainsString('CREATE TABLE switchyard_partner', $dump->getDisplay());
        self::assertFalse(UsersKernel::connection()->createSchemaManager()->tablesExist(['switchyard_user']), '--dump-sql runs nothing.');

        $setup = $this->tester();
        self::assertSame(Command::SUCCESS, $setup->execute([]));
        self::assertTrue(UsersKernel::connection()->createSchemaManager()->tablesExist(['switchyard_user', 'switchyard_partner']));

        $again = $this->tester();
        self::assertSame(Command::SUCCESS, $again->execute(['--check' => true]));
        self::assertStringContainsString('up to date', $again->getDisplay());
        self::assertSame(HealthStatus::Ok, $this->healthStatus(), 'The setup forgets the cached answer.');
    }

    public function testRefusesAProductWithoutTables(): void
    {
        $tester = $this->tester();

        self::assertSame(Command::INVALID, $tester->execute(['--product' => ['nope']]));
        self::assertStringContainsString('switchyard', $tester->getDisplay());
    }

    private function tester(): CommandTester
    {
        return new CommandTester(new Application($this->kernel)->find('switchyard:setup'));
    }

    private function health(): SchemaHealth
    {
        $container = $this->kernel->getContainer()->get('test.service_container');
        self::assertInstanceOf(ContainerInterface::class, $container);
        $health = $container->get('switchyard_kit.schema_health');
        self::assertInstanceOf(SchemaHealth::class, $health);

        return $health;
    }

    private function healthStatus(): HealthStatus
    {
        $checks = [...$this->health()->checks()];
        self::assertCount(1, $checks);
        self::assertInstanceOf(HealthCheck::class, $checks[0]);

        return $checks[0]->status;
    }
}

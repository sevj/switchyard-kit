<?php

declare(strict_types=1);

namespace Switchyard\Kit\Tests\Fixtures;

use Switchyard\Contracts\Correlation\CausedFact;
use Switchyard\Contracts\Correlation\CausedFactsProviderInterface;
use Switchyard\Contracts\Reference\ObjectReference;
use Switchyard\Contracts\Reference\Tone as ContractTone;
use Switchyard\Kit\Account\AccountSection;
use Switchyard\Kit\Account\AccountSectionProviderInterface;
use Switchyard\Kit\Activity\ActivityEntry;
use Switchyard\Kit\Activity\ActivityProviderInterface;
use Switchyard\Kit\Attention\AttentionItem;
use Switchyard\Kit\Attention\AttentionProviderInterface;
use Switchyard\Kit\Health\HealthCheck;
use Switchyard\Kit\Health\HealthCheckProviderInterface;
use Switchyard\Kit\Health\HealthStatus;
use Switchyard\Kit\Navigation\Tone;
use Switchyard\Kit\Search\SearchProviderInterface;
use Switchyard\Kit\Search\SearchQuery;
use Switchyard\Kit\Search\SearchResult;
use Switchyard\Kit\Summary\ProductSummary;
use Switchyard\Kit\Summary\ProductSummaryProviderInterface;
use Switchyard\Kit\Summary\SummaryFigure;
use Switchyard\Kit\Summary\SummaryLine;

/**
 * Alpha answers everything; beta's health is critical and its search runs past its budget.
 */
final class AlphaHealth implements HealthCheckProviderInterface
{
    public function product(): string
    {
        return 'alpha';
    }

    public function checks(): iterable
    {
        yield new HealthCheck('workers', 'workers', HealthStatus::Ok, '2 alive', durationMs: 1.25);
        yield new HealthCheck('failed_runs', 'failed runs', HealthStatus::Warning, 'sync failed twice', '/alpha/items');
    }
}

final class BetaHealth implements HealthCheckProviderInterface
{
    public function product(): string
    {
        return 'beta';
    }

    public function checks(): iterable
    {
        yield new HealthCheck('storage', 'storage', HealthStatus::Critical, 'the database does not answer');
    }
}

final class AlphaSummary implements ProductSummaryProviderInterface
{
    public function product(): string
    {
        return 'alpha';
    }

    public function summary(): ProductSummary
    {
        return new ProductSummary(
            [new SummaryFigure('Runs today', '128'), new SummaryFigure('Failed', '3', Tone::Bad), new SummaryFigure('Running', '1'), new SummaryFigure('Ignored', '9')],
            [new SummaryLine('Next run', Tone::Waiting, null, new \DateTimeImmutable('2026-11-28 14:00'))],
        );
    }
}

final class BetaSummary implements ProductSummaryProviderInterface
{
    public function product(): string
    {
        return 'beta';
    }

    public function summary(): ProductSummary
    {
        return new ProductSummary([], [new SummaryLine('Endpoint orders failing', Tone::Bad)]);
    }
}

final class AlphaActivity implements ActivityProviderInterface
{
    public function product(): string
    {
        return 'alpha';
    }

    public function recent(int $limit): iterable
    {
        yield new ActivityEntry(new \DateTimeImmutable('-1 minute'), 'sync completed', Tone::Ok, '/alpha/items/1', 'cron', new ObjectReference('alpha', 'run', '1'));
        yield new ActivityEntry(new \DateTimeImmutable('-10 minutes'), 'sync failed', Tone::Bad);
    }
}

final class BetaActivity implements ActivityProviderInterface
{
    public function product(): string
    {
        return 'beta';
    }

    public function recent(int $limit): iterable
    {
        yield new ActivityEntry(new \DateTimeImmutable('-5 minutes'), 'key rotated', null, null, 'admin@example.com');
        yield new ActivityEntry(new \DateTimeImmutable('-2 minutes'), 'problem opened during the sync', Tone::Bad, '/beta/problems/7', causedBy: new ObjectReference('alpha', 'run', '1'));
    }
}

/**
 * What beta knows alpha's run caused, for the activity page.
 */
final class BetaCausedFacts implements CausedFactsProviderInterface
{
    public function product(): string
    {
        return 'beta';
    }

    public function factsFor(ObjectReference $work): array
    {
        return 'alpha:run:1' === (string) $work ? [new CausedFact('beta 3 sends', ContractTone::Warning, '/beta/sends')] : [];
    }
}

final class AlphaSearch implements SearchProviderInterface
{
    public function product(): string
    {
        return 'alpha';
    }

    public function search(SearchQuery $query): iterable
    {
        for ($i = 1; $i <= 10; ++$i) {
            yield new SearchResult('Items', str_repeat('item '.$query->text.' ', $i > 1 ? 1 : 20), '/alpha/items/'.$i, "first line\nsecond line", Tone::Ok);
        }

        // Comes after ten items: the per-type limit must still let it through.
        yield new SearchResult('Keys', 'key '.$query->text, '/alpha/keys/1');
    }
}

final class SlowSearch implements SearchProviderInterface
{
    public function product(): string
    {
        return 'beta';
    }

    public function search(SearchQuery $query): iterable
    {
        while (!$query->expired()) {
            usleep(5000);
        }

        yield new SearchResult('Keys', 'too late', '/beta');
    }
}

final class AlphaAttention implements AttentionProviderInterface
{
    public function product(): string
    {
        return 'alpha';
    }

    public function attention(): iterable
    {
        yield new AttentionItem('critical', '2 critical', 2, Tone::Bad, '/alpha/items');
        yield new AttentionItem('warning', '0 warnings', 0, Tone::Warning, '/alpha/items');
    }
}

final class BetaAttention implements AttentionProviderInterface
{
    public function product(): string
    {
        return 'beta';
    }

    public function attention(): iterable
    {
        yield new AttentionItem('warning', '1 beta warning', 1, Tone::Warning);
    }
}

final class AlphaAccountSection implements AccountSectionProviderInterface
{
    public function product(): string
    {
        return 'alpha';
    }

    public function sections(): iterable
    {
        yield new AccountSection('notifications', 'My notifications', '/alpha/items', 'What alpha tells you about.');
    }
}

final class BetaAccountSection implements AccountSectionProviderInterface
{
    public function product(): string
    {
        return 'beta';
    }

    public function sections(): iterable
    {
        yield new AccountSection('beta_alerts', 'Beta alerts', '/beta');
    }
}

final class AlphaDetails implements \Switchyard\Kit\Health\ProductHealthDetailsProviderInterface
{
    public function product(): string
    {
        return 'alpha';
    }

    public function headline(): array
    {
        return ['2 workers', 'queue empty', 'one too many'];
    }

    public function facts(): array
    {
        return [new \Switchyard\Kit\Health\HealthFact('storage', 'doctrine · default')];
    }

    public function probes(): array
    {
        return [new \Switchyard\Kit\Health\HealthProbe('GET', '/alpha/health/ready', '503 only when critical')];
    }
}

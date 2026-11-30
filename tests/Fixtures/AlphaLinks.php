<?php

declare(strict_types=1);

namespace Switchyard\Kit\Tests\Fixtures;

use Switchyard\Contracts\Link\Link;
use Switchyard\Contracts\Link\LinkActivity;
use Switchyard\Contracts\Link\LinkActivityProviderInterface;
use Switchyard\Contracts\Link\LinkEnd;
use Switchyard\Contracts\Link\LinkKind;
use Switchyard\Contracts\Link\LinkProviderInterface;
use Switchyard\Contracts\Reference\ObjectReference;
use Switchyard\Contracts\Reference\ObjectReferenceResolverInterface;
use Switchyard\Contracts\Reference\ResolvedReference;
use Switchyard\Kit\Link\LinkCauseResolverInterface;
use Switchyard\Kit\Link\LinkOriginProviderInterface;

/**
 * Alpha receives orders from the partner acme on a source that starts beta's import job; beta's CRM client
 * sends to the partner crm. The job runs PushStep, whose #[Link] attributes say it calls that client and
 * the host's legacy ERP. What alpha saw: acme's last delivery failed, and the job called a partner nobody
 * declared.
 */
final class AlphaLinks implements LinkProviderInterface, LinkActivityProviderInterface, LinkOriginProviderInterface, LinkCauseResolverInterface, ObjectReferenceResolverInterface
{
    public function origin(ObjectReference $cause): ?LinkEnd
    {
        return 'beta' === $cause->product && 'execution' === $cause->type ? LinkEnd::fromString('beta:job:import') : null;
    }

    public function links(): iterable
    {
        yield new Link(LinkEnd::partner('acme'), LinkEnd::fromString('alpha:source:orders'), LinkKind::Delivers, 'alpha');
        yield new Link(LinkEnd::fromString('alpha:source:orders'), LinkEnd::fromString('beta:job:import'), LinkKind::Starts, 'alpha');
        yield new Link(LinkEnd::fromString('beta:client:crm'), LinkEnd::partner('crm'), LinkKind::Sends, 'beta');
        // The same link twice counts once.
        yield new Link(LinkEnd::partner('acme'), LinkEnd::fromString('alpha:source:orders'), LinkKind::Delivers, 'beta');
    }

    public function activity(\DateTimeImmutable $since): iterable
    {
        $at = new \DateTimeImmutable('-10 minutes');
        yield new LinkActivity(new Link(LinkEnd::partner('acme'), LinkEnd::fromString('alpha:source:orders'), LinkKind::Delivers, 'alpha'), 4, 1, $at, new \DateTimeImmutable('-2 minutes'));
        yield new LinkActivity(new Link(LinkEnd::fromString('alpha:source:orders'), LinkEnd::fromString('beta:job:import'), LinkKind::Starts, 'alpha'), 3, 0, new \DateTimeImmutable('-1 minute'));
        // Recorded with the run as its cause: counted on the job it belongs to (origin()).
        yield new LinkActivity(new Link(LinkEnd::fromString('beta:execution:42'), LinkEnd::partner('ghost'), LinkKind::Calls, 'beta'), 2, 0, $at);
        yield new LinkActivity(new Link(LinkEnd::fromString('beta:execution:43'), LinkEnd::fromString('beta:client:crm'), LinkKind::Calls, 'beta'), 1, 0, $at);
    }

    public function origins(string $class): iterable
    {
        if (PushStep::class === $class) {
            yield LinkEnd::fromString('beta:job:import');
        }
    }

    public function resolve(ObjectReference $reference): ?ResolvedReference
    {
        return \in_array($reference->product, ['alpha', 'beta'], true) && 'missing' !== $reference->id
            // Beta's calls "same-…" all read alike, as calls to one endpoint do.
            ? new ResolvedReference($reference, '/'.$reference->product.'/items/'.$reference->id, str_starts_with($reference->id, 'same-') ? 'PUT /stock · 200' : $reference->id)
            : null;
    }
}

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
use Switchyard\Kit\Link\LinkOriginProviderInterface;

/**
 * Alpha receives orders from the partner acme on a source that starts beta's import job; beta's CRM client
 * sends to the partner crm. The job runs PushStep, whose #[Link] attributes say it calls that client and
 * the host's legacy ERP. What alpha saw: acme's last delivery failed, and the job called a partner nobody
 * declared.
 */
final class AlphaLinks implements LinkProviderInterface, LinkActivityProviderInterface, LinkOriginProviderInterface, ObjectReferenceResolverInterface
{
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
        yield new LinkActivity(new Link(LinkEnd::fromString('beta:job:import'), LinkEnd::partner('ghost'), LinkKind::Calls, 'beta'), 2, 0, $at);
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
            ? new ResolvedReference($reference, '/'.$reference->product.'/items/'.$reference->id, $reference->id)
            : null;
    }
}

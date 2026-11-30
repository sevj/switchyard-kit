<?php

declare(strict_types=1);

namespace Switchyard\Kit\Tests\Fixtures;

use Switchyard\Contracts\Link\Attribute\Link;

/**
 * A step of the host that makes its exchanges itself: the job that runs it (AlphaLinks::origins()) calls
 * beta's CRM client and the host's legacy ERP.
 */
#[Link(to: 'beta:client:crm')]
#[Link(to: 'system:legacy_erp', label: 'nightly')]
final class PushStep
{
}

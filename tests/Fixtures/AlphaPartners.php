<?php

declare(strict_types=1);

namespace Switchyard\Kit\Tests\Fixtures;

use Switchyard\Contracts\Partner\PartnerFact;
use Switchyard\Contracts\Partner\PartnerIssue;
use Switchyard\Contracts\Partner\PartnerSection;
use Switchyard\Contracts\Partner\PartnerSectionProviderInterface;
use Switchyard\Contracts\Partner\PartnerTone;

final class AlphaPartners implements PartnerSectionProviderInterface
{
    public function product(): string
    {
        return 'alpha';
    }

    public function partnerKeys(): iterable
    {
        return ['carrier', 'bank', 'Not A Key'];
    }

    public function section(string $partnerKey): ?PartnerSection
    {
        return match ($partnerKey) {
            'carrier' => new PartnerSection('Inbound', PartnerTone::Critical, [new PartnerFact('Last file', '4 min ago')], [new PartnerIssue('No ack file since 08:00', PartnerTone::Critical, since: new \DateTimeImmutable('2026-11-29 08:30'))], '/alpha/items/carrier', [1, 4, 2, 6]),
            'bank' => new PartnerSection('Payments', PartnerTone::Ok, [new PartnerFact('Events today', '112')]),
            default => null,
        };
    }
}

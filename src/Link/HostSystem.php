<?php

declare(strict_types=1);

namespace Switchyard\Kit\Link;

/**
 * A system of the host the suite does not know (the ERP's database, a shared folder, the accounting tool),
 * declared under switchyard.systems so links can name it as "system:<key>" and the map draws it as a station.
 */
final readonly class HostSystem
{
    public const array KINDS = ['database', 'service', 'folder', 'queue', 'other'];

    public function __construct(
        public string $key,
        public string $name,
        public string $kind = 'other',
    ) {
    }
}

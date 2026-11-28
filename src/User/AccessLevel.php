<?php

declare(strict_types=1);

namespace Switchyard\Kit\User;

/**
 * A user's access to one product (suite.md 5.4). No entry means no access.
 */
enum AccessLevel: string
{
    case Viewer = 'viewer';
    case Operator = 'operator';

    /**
     * @return list<string>
     */
    public function roles(string $product): array
    {
        $prefix = 'ROLE_'.strtoupper($product).'_';

        return match ($this) {
            self::Viewer => [$prefix.'VIEWER'],
            self::Operator => [$prefix.'VIEWER', $prefix.'OPERATOR'],
        };
    }
}

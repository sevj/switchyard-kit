<?php

declare(strict_types=1);

namespace Switchyard\Kit\Link;

/**
 * Something switchyard:links:check reports. An error fails the check; a warning is only listed.
 */
final readonly class LinkProblem
{
    public const string ATTRIBUTE = 'attribute';
    public const string UNRESOLVED = 'unresolved';
    public const string UNKNOWN_SYSTEM = 'unknown_system';
    public const string UNKNOWN_PARTNER = 'unknown_partner';
    public const string DEAD_END = 'dead_end';
    public const string UNDECLARED = 'undeclared';

    public function __construct(
        public string $code,
        public string $message,
        public bool $error = true,
    ) {
    }
}

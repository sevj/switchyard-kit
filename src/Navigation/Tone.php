<?php

declare(strict_types=1);

namespace Switchyard\Kit\Navigation;

/**
 * The status tones of the suite, shared by every product (suite.md 2.2).
 */
enum Tone: string
{
    case Ok = 'ok';
    case Running = 'running';
    case Waiting = 'waiting';
    case Warning = 'warning';
    case Bad = 'bad';
    case Neutral = 'neutral';
    case Info = 'info';
    case Off = 'off';
}

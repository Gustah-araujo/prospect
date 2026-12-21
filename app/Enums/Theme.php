<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Interface theme preference. `system` delegates the choice to the OS
 * (`prefers-color-scheme`) via an inline script in the root Blade view.
 */
enum Theme: string
{
    case System = 'system';
    case Light = 'light';
    case Dark = 'dark';
}

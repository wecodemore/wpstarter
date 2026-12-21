<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Util;

/**
 * How `WpConfigSectionEditor` edits a section.
 */
enum WpConfigEditMode: string
{
    case Append = 'A';
    case Prepend = 'P';
    case Replace = 'R';
}

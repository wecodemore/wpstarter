<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Env;

/**
 * Types that env variables can be filtered to.
 *
 * Values are the type names to use in the `WP_STARTER_ENV_TO_CONST` variable.
 *
 * @see Filters
 */
enum FilterType: string
{
    case Bool = 'bool';
    case Int = 'int';
    case Float = 'float';
    case IntOrBool = 'int_or_bool';
    case StringOrBool = 'string_or_bool';
    case String = 'string';
    case RawString = 'raw_string';
    case OctalMod = 'octal_mod';
    case TablePrefix = 'table_prefix';
    case Path = 'path';
    case Url = 'url';
    case Host = 'host';
}

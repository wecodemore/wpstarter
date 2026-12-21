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
 * What triggered WP Starter
 */
enum RunMode
{
    case GenericCommand;
    case SelectedStepsCommand;
    case ComposerInstall;
    case ComposerUpdate;

    /**
     * @return bool
     */
    public function isCommand(): bool
    {
        return match ($this) {
            self::GenericCommand, self::SelectedStepsCommand => true,
            self::ComposerInstall, self::ComposerUpdate => false,
        };
    }

    /**
     * @return bool
     */
    public function isComposer(): bool
    {
        return match ($this) {
            self::GenericCommand, self::SelectedStepsCommand => false,
            self::ComposerInstall, self::ComposerUpdate => true,
        };
    }

    /**
     * @return bool
     */
    public function isGenericCommand(): bool
    {
        return match ($this) {
            self::GenericCommand => true,
            default => false,
        };
    }

    /**
     * @return bool
     */
    public function isSelectedStepsCommand(): bool
    {
        return match ($this) {
            self::SelectedStepsCommand => true,
            default => false,
        };
    }

    /**
     * @return bool
     */
    public function isComposerInstall(): bool
    {
        return match ($this) {
            self::ComposerInstall => true,
            default => false,
        };
    }

    /**
     * @return bool
     */
    public function isComposerUpdate(): bool
    {
        return match ($this) {
            self::ComposerUpdate => true,
            default => false,
        };
    }
}

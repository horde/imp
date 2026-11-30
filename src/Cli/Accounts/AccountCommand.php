<?php

declare(strict_types=1);

/**
 * Copyright 2026 Horde LLC (http://www.horde.org/)
 *
 * See the enclosed file LICENSE for license information (GPL). If you
 * did not receive this file, see http://www.horde.org/licenses/gpl.
 *
 * @category  Horde
 * @copyright 2026 Horde LLC
 * @license   http://www.horde.org/licenses/gpl GPL
 * @package   IMP
 */

namespace Horde\Imp\Cli\Accounts;

use Horde\Argv\Values;
use Horde\Cli\Modular\Module;
use Horde\Cli\Modular\ModuleUsage;

/**
 * Abstract subcommand of the account tool. A command may add its own options as
 * an option group and runs for a single, explicit owner.
 */
abstract class AccountCommand implements Module, ModuleUsage
{
    /**
     * @param list<string> $args Positional arguments after the command name.
     *
     * @return int Exit code.
     */
    abstract public function run(CommandContext $context, Values $options, array $args): int;

    public function getBaseOptions(): iterable
    {
        return [];
    }

    public function hasOptionGroup(): bool
    {
        return [...$this->getOptionGroupOptions()] !== [];
    }

    public function getOptionGroupTitle(): string
    {
        return 'Options of "' . $this->getTitle() . '"';
    }

    public function getOptionGroupDescription(): string
    {
        return '';
    }

    public function getOptionGroupOptions(): iterable
    {
        return [];
    }
}

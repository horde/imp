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

namespace Horde\Imp\Cli\Accounts\Command;

use Horde\Argv\Values;
use Horde\Imp\Cli\Accounts\AccountCommand;
use Horde\Imp\Cli\Accounts\CommandContext;

final class RenameCommand extends AccountCommand
{
    public function getTitle(): string
    {
        return 'rename';
    }

    public function getUsage(): string
    {
        return 'rename NAME NEWNAME: change the display name of an account.';
    }

    public function run(CommandContext $context, Values $options, array $args): int
    {
        if (count($args) !== 2) {
            $context->cli->writeln($context->cli->red('Usage: rename NAME NEWNAME'));
            return 2;
        }
        $account = $context->accounts->rename($context->userId, $args[0], $args[1]);
        $context->cli->writeln($context->cli->green('Account is now named "' . $account->getLabel() . '".'));

        return 0;
    }
}

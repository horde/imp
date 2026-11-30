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

final class SetUsernameCommand extends AccountCommand
{
    public function getTitle(): string
    {
        return 'set-username';
    }

    public function getUsage(): string
    {
        return 'set-username NAME LOGIN: Change the login name of an account.';
    }

    public function run(CommandContext $context, Values $options, array $args): int
    {
        if (count($args) !== 2) {
            $context->cli->writeln($context->cli->red('Usage: set-username NAME LOGIN'));
            return 2;
        }
        $context->accounts->setUsername($context->userId, $args[0], $args[1]);
        $context->cli->writeln($context->cli->green('Username updated. The secret is transferred to the new name.'));

        return 0;
    }
}

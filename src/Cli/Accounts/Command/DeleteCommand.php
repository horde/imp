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

use Horde\Argv\Option;
use Horde\Argv\Values;
use Horde\Imp\Cli\Accounts\AccountCommand;
use Horde\Imp\Cli\Accounts\CommandContext;

final class DeleteCommand extends AccountCommand
{
    public function getTitle(): string
    {
        return 'delete';
    }

    public function getUsage(): string
    {
        return 'delete NAME [--yes]: remove an account and its stored login.';
    }

    public function getOptionGroupOptions(): iterable
    {
        return [new Option('--yes', ['action' => 'store_true', 'dest' => 'yes', 'help' => 'Do not ask for confirmation'])];
    }

    public function run(CommandContext $context, Values $options, array $args): int
    {
        if (count($args) !== 1) {
            $context->cli->writeln($context->cli->red('Usage: delete NAME [--yes]'));
            return 2;
        }
        if (empty($options->yes)
            && $context->cli->prompt('Delete account "' . $args[0] . '" and its stored login?', ['y' => 'Yes', 'n' => 'No'], 'n') !== 'y') {
            $context->cli->writeln('Aborted.');
            return 1;
        }
        $account = $context->accounts->delete($context->userId, $args[0]);
        $context->cli->writeln($context->cli->green('Deleted account "' . $account->getLabel() . '".'));

        return 0;
    }
}

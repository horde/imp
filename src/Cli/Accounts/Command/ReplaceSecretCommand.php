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

/**
 * The "set-password" command.
 */
final class ReplaceSecretCommand extends AccountCommand
{
    public function getTitle(): string
    {
        return 'set-password';
    }

    public function getUsage(): string
    {
        return 'set-password NAME: Change the password of an account (prompted or --password-stdin).';
    }

    public function run(CommandContext $context, Values $options, array $args): int
    {
        if (count($args) !== 1) {
            $context->cli->writeln($context->cli->red('Usage: set-password NAME'));
            return 2;
        }
        $secret = ($context->readSecret)('New password for "' . $args[0] . '": ');
        $context->accounts->setPassword($context->userId, $args[0], $secret);
        $context->cli->writeln($context->cli->green('Password updated.'));

        return 0;
    }
}

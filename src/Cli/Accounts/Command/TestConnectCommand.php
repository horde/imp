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

final class TestConnectCommand extends AccountCommand
{
    public function getTitle(): string
    {
        return 'test-connect';
    }

    public function getUsage(): string
    {
        return 'test-connect NAME [--ask-password]: Log in with the stored login and report the result.';
    }

    public function getOptionGroupOptions(): iterable
    {
        return [new Option('--ask-password', ['action' => 'store_true', 'dest' => 'ask_password', 'help' => 'Password prompt instead of the stored password'])];
    }

    public function run(CommandContext $context, Values $options, array $args): int
    {
        if (count($args) !== 1) {
            $context->cli->writeln($context->cli->red('Usage: test-connect NAME [--ask-password]'));
            return 2;
        }
        $secret = empty($options->ask_password)
            ? null
            : ($context->readSecret)('Password for "' . $args[0] . '": ');
        $account = $context->accounts->testConnect($context->userId, $args[0], $secret);
        $context->cli->writeln($context->cli->green('Login to "' . $account->getLabel() . '" succeeded.'));

        return 0;
    }
}

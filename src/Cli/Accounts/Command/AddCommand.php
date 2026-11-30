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
use Horde\Imp\Mailbox\UserAccount\StoredLogin;

final class AddCommand extends AccountCommand
{
    public function getTitle(): string
    {
        return 'add';
    }

    public function getUsage(): string
    {
        return 'add NAME --host=HOST --username=LOGIN [options]: add an account. The secret is prompted, or read with --password-stdin.';
    }

    public function getOptionGroupOptions(): iterable
    {
        return [
            new Option('--host', ['type' => 'string', 'dest' => 'host', 'metavar' => 'HOST', 'help' => 'Server name']),
            new Option('--port', ['type' => 'int', 'dest' => 'port', 'metavar' => 'PORT', 'help' => 'Server port (default: the protocol default)']),
            new Option('--secure', ['type' => 'choice', 'choices' => ['tls', 'ssl', 'none'], 'default' => 'tls', 'dest' => 'secure', 'help' => 'Transport security (default: tls)']),
            new Option('--protocol', ['type' => 'choice', 'choices' => ['imap', 'pop3'], 'default' => 'imap', 'dest' => 'protocol', 'help' => 'imap (default) or pop3']),
            new Option('--username', ['type' => 'string', 'dest' => 'username', 'metavar' => 'LOGIN', 'help' => 'Login name on the server']),
        ];
    }

    public function run(CommandContext $context, Values $options, array $args): int
    {
        if (count($args) !== 1 || empty($options->host) || empty($options->username)) {
            $context->cli->writeln($context->cli->red('Usage: add NAME --host=HOST --username=LOGIN [--port --secure --protocol]'));
            return 2;
        }
        $secret = ($context->readSecret)('Password for ' . $options->username . '@' . $options->host . ': ');
        $account = $context->accounts->add(
            $context->userId,
            $args[0],
            (string) $options->host,
            $options->port !== null ? (int) $options->port : null,
            $options->secure === 'none' ? false : (string) $options->secure,
            (string) $options->protocol,
            new StoredLogin((string) $options->username, $secret)
        );
        $context->cli->writeln($context->cli->green('Added account "' . $account->getLabel() . '" (' . $account->getKey() . ').'));

        return 0;
    }
}

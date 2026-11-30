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

use Closure;
use Horde\Argv\Option;
use Horde\Cli\Cli;
use Horde\Cli\Modular\ModularCli;
use Horde\Cli\Modular\Modules;
use Horde\Cli\Modular\ParserProvider;
use Horde\Imp\Mailbox\UserAccount\Legacy\LegacyRemoteAccountImporter;
use Horde\Imp\Mailbox\UserAccount\UserAccountException;
use Horde\Imp\Mailbox\UserAccount\UserMailboxAccounts;

/**
 * Modular command line tool for the mailbox accounts of one Horde user.
 *
 * Based on Horde\Cli\Modular:
 *
 * Every command is a module with its own option
 * group. The global options are --user (required, the owner) and
 * --password-stdin. Secrets are never taken from the argument list.
 */
final class AccountsCli
{
    /** @var list<AccountCommand> */
    private readonly array $commands;

    /**
     * @param ?Closure(string): string $readSecret Replaces the prompt/stdin
     *                                             reader (for tests).
     */
    public function __construct(
        private readonly Cli $cli,
        private readonly UserMailboxAccounts $accounts,
        private readonly ?Closure $readSecret = null,
        ?array $commands = null,
        private readonly ?LegacyRemoteAccountImporter $importer = null,
    ) {
        $this->commands = $commands ?? [
            new Command\ListCommand(),
            new Command\AddCommand(),
            new Command\DeleteCommand(),
            new Command\RenameCommand(),
            new Command\SetUsernameCommand(),
            new Command\ReplaceSecretCommand(),
            new Command\TestConnectCommand(),
            new Command\MigrateLegacyCommand(),
        ];
    }

    /**
     * @param list<string> $argv Arguments without the script name.
     *
     * @return int Exit code: 0 success, 1 failure, 2 usage error.
     */
    public function run(array $argv): int
    {
        $modular = new ModularCli(
            $this->cli,
            new Modules($this->commands),
            new ParserProvider(),
            "[options] COMMAND [ARGUMENTS]\n\nCommands:\n"
        );
        $parser = $modular->getParser();
        $parser->addOption(new Option('--user', [
            'type' => 'string',
            'dest' => 'user',
            'metavar' => 'UID',
            'help' => 'Horde user who owns the accounts (required)',
        ]));
        $parser->addOption(new Option('--password-stdin', [
            'action' => 'store_true',
            'dest' => 'password_stdin',
            'help' => 'Read secrets from standard input instead of prompting',
        ]));
        $parser->allowInterspersedArgs = true;

        [$options, $args] = $parser->parseArgs($argv);

        $name = array_shift($args);
        $command = null;
        foreach ($this->commands as $candidate) {
            if ($candidate->getTitle() === $name) {
                $command = $candidate;
            }
        }
        if ($command === null || empty($options->user)) {
            $this->cli->writeln($this->cli->red(
                $command === null ? 'Choose a command.' : '--user is required.'
            ));
            $this->cli->writeln($parser->formatHelp());
            return 2;
        }

        $readSecret = $this->readSecret ?? function (string $prompt) use ($options): string {
            if (!empty($options->password_stdin)) {
                return rtrim($this->cli->readStdin(), "\r\n");
            }
            return $this->cli->passwordPrompt($prompt);
        };

        try {
            return $command->run(
                new CommandContext($this->cli, $this->accounts, (string) $options->user, $readSecret, $this->importer),
                $options,
                $args
            );
        } catch (UserAccountException $e) {
            $this->cli->writeln($this->cli->red($e->getMessage()));
            return 1;
        }
    }
}

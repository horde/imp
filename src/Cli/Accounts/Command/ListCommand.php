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

final class ListCommand extends AccountCommand
{
    public function getTitle(): string
    {
        return 'list';
    }

    public function getUsage(): string
    {
        return 'List the mailbox accounts of the user.';
    }

    public function run(CommandContext $context, Values $options, array $args): int
    {
        $rows = $context->accounts->list($context->userId);
        if ($rows === []) {
            $context->cli->writeln('No accounts for user "' . $context->userId . '".');
            return 0;
        }
        foreach ($rows as $row) {
            $a = $row['account'];
            $context->cli->writeln(sprintf(
                '%s  %s  %s://%s%s  login: %s',
                $a->getKey(),
                $context->cli->bold($a->getLabel()),
                $a->getProtocol(),
                $a->getHostspec(),
                $a->getPort() !== null ? ':' . $a->getPort() : '',
                $row['username'] ?? '(none stored)'
            ));
        }

        return 0;
    }
}

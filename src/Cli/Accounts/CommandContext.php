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
use Horde\Cli\Cli;
use Horde\Imp\Mailbox\UserAccount\Legacy\LegacyRemoteAccountImporter;
use Horde\Imp\Mailbox\UserAccount\UserMailboxAccounts;

/**
 * Context for a command:
 *
 * The output writer, the mailbox service, the owning userId and a way
 * to obtain a secret without it ever appearing in the argument list.
 */
final class CommandContext
{
    /** @param Closure(string): string $readSecret Takes the prompt text. */
    public function __construct(
        public readonly Cli $cli,
        public readonly UserMailboxAccounts $accounts,
        public readonly string $userId,
        public readonly Closure $readSecret,
        public readonly ?LegacyRemoteAccountImporter $importer = null,
    ) {}
}

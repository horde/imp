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

namespace Horde\Imp\Mailbox\UserAccount;

use Horde\Injector\Attribute\Factory;

/**
 * Encrypted storage of the logins of a user's accounts.
 */
#[Factory(factory: UserAccountFactory::class, method: 'vault')]
interface MailboxCredentialVault
{
    public function get(string $userId, string $accountKey): ?StoredLogin;

    /** Inserts or replaces the login of the account. */
    public function put(string $userId, string $accountKey, StoredLogin $login): void;

    public function delete(string $userId, string $accountKey): void;
}

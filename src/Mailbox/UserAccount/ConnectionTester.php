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
 * Tries to log in to an account with a given login.
 */
#[Factory(factory: UserAccountFactory::class, method: 'tester')]
interface ConnectionTester
{
    /** @throws UserAccountException With the reason when the login fails. */
    public function test(string $userId, UserMailboxAccount $account, StoredLogin $login): void;
}

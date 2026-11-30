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
 * Non-secret account records of a user.
 */
#[Factory(factory: UserAccountFactory::class, method: 'repository')]
interface UserMailboxAccountRepository
{
    /** @return list<UserMailboxAccount> */
    public function list(string $userId): array;

    public function find(string $userId, string $key): ?UserMailboxAccount;

    /** Inserts or replaces the record with the same key. */
    public function save(string $userId, UserMailboxAccount $account): void;

    public function delete(string $userId, string $key): void;
}

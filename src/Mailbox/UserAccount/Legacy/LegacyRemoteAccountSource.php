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

namespace Horde\Imp\Mailbox\UserAccount\Legacy;

use Horde\Imp\Mailbox\UserAccount\UserAccountFactory;
use Horde\Injector\Attribute\Factory;

/**
 * Reads the accounts a user configured in the legacy "remote" preference.
 */
#[Factory(factory: UserAccountFactory::class, method: 'legacySource')]
interface LegacyRemoteAccountSource
{
    /** @return list<LegacyRemoteAccount> */
    public function read(string $userId): array;
}

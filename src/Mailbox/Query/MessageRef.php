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

namespace Horde\Imp\Mailbox\Query;

/**
 * Points at one message: account, mailbox and UID (stable while the
 * mailbox's UIDVALIDITY is unchanged).
 */
final readonly class MessageRef
{
    public function __construct(
        public string $accountId,
        public string $mailbox,
        public int|string $uid,
    ) {}

    public function target(): MailboxTarget
    {
        return new MailboxTarget($this->accountId, $this->mailbox);
    }
}

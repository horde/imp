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
 * One mailbox of one account.
 */
final readonly class MailboxTarget
{
    public function __construct(public string $accountId, public string $mailbox) {}

    public function key(): string
    {
        return $this->accountId . "\0" . $this->mailbox;
    }
}

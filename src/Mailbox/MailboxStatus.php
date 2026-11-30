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

namespace Horde\Imp\Mailbox;

/**
 * Message counts of one mailbox. A count the server did not report is null.
 */
final readonly class MailboxStatus
{
    public function __construct(
        public ?int $messages = null,
        public ?int $recent = null,
        public ?int $unseen = null,
        public ?int $uidNext = null,
        public int|float|null $uidValidity = null,
    ) {}

    /**
     * From the status object of Horde\Imap\Client\MailboxProtocol::status().
     */
    public static function fromProtocol(object $status): self
    {
        $int = static fn(string $key): ?int => isset($status->$key) && is_numeric($status->$key)
            ? (int) $status->$key
            : null;

        return new self(
            $int('messages'),
            $int('recent'),
            $int('unseen'),
            $int('uidnext'),
            isset($status->uidvalidity) && is_numeric($status->uidvalidity) ? $status->uidvalidity + 0 : null,
        );
    }
}

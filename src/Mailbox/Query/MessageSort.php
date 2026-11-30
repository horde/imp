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

use Horde\Imap\Client\SortCriteria;

/**
 * Message order: a criterion and a direction.
 */
final readonly class MessageSort
{
    public function __construct(
        public SortCriteria $by = SortCriteria::Arrival,
        public bool $descending = true,
    ) {}

    /**
     * Criteria in the form ImapClient::search() takes them.
     *
     * @return list<SortCriteria>
     */
    public function toCriteria(): array
    {
        return $this->descending ? [SortCriteria::Reverse, $this->by] : [$this->by];
    }

    /**
     * Can messages from several mailboxes be merged in this order?
     * Only orders that need no more than the cheap per-message metadata can.
     */
    public function mergeable(): bool
    {
        return $this->by === SortCriteria::Arrival || $this->by === SortCriteria::Size;
    }
}

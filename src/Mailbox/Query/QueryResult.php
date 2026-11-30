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
 * The answer to a MailboxQuery: the requested page of messages in order,
 * the number of matches overall, and the mailboxes that could not be read.
 */
final readonly class QueryResult
{
    /**
     * @param list<MessageRef>      $messages The page, in query order.
     * @param array<string, string> $errors   Reason by MailboxTarget::key().
     */
    public function __construct(
        public MailboxQuery $query,
        public int $total,
        public array $messages,
        public array $errors = [],
    ) {}

    public function hasMore(): bool
    {
        return $this->query->offset + count($this->messages) < $this->total;
    }

    public function isComplete(): bool
    {
        return $this->errors === [];
    }
}

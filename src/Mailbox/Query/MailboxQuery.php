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

use Horde\Imap\Client\ImapSearchQuery;
use InvalidArgumentException;

/**
 * Which messages to list, in what order, and which page of them.
 *
 * A pure description: it names mailboxes by account and name and holds no
 * connection. MailboxQueryRunner answers it. With several targets (a
 * virtual folder) the messages of all of them are merged into one list.
 */
final readonly class MailboxQuery
{
    /**
     * @param list<MailboxTarget> $targets
     * @param ImapSearchQuery|null $filter Null matches every message.
     * @param int|null $limit Null means all remaining.
     */
    public function __construct(
        public array $targets,
        public ?ImapSearchQuery $filter = null,
        public MessageSort $sort = new MessageSort(),
        public int $offset = 0,
        public ?int $limit = null,
    ) {
        if ($targets === []) {
            throw new InvalidArgumentException('A query needs at least one mailbox');
        }
        if ($offset < 0 || ($limit !== null && $limit < 0)) {
            throw new InvalidArgumentException('Offset and limit cannot be negative');
        }
    }

    public function page(int $offset, ?int $limit): self
    {
        return new self($this->targets, $this->filter, $this->sort, $offset, $limit);
    }

    public function sortedBy(MessageSort $sort): self
    {
        return new self($this->targets, $this->filter, $sort, $this->offset, $this->limit);
    }

    public function filteredBy(?ImapSearchQuery $filter): self
    {
        return new self($this->targets, $filter, $this->sort, $this->offset, $this->limit);
    }
}

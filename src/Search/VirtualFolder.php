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

namespace Horde\Imp\Search;

use Horde\Imap\Client\ImapSearchQuery;

/**
 * A saved search shown in the folder tree like a mailbox.
 *
 * A pure definition: it neither runs the search nor knows the tree. All
 * criteria must match (AND). Use VirtualFolderResolver to find the mailboxes
 * to run it against.
 */
final readonly class VirtualFolder
{
    /**
     * @param list<FlagCriterion> $criteria
     * @param list<string>        $mailboxes Node IDs, for MailboxScope::Explicit.
     * @param bool                $editable  False for built-in folders.
     */
    public function __construct(
        public string $id,
        public string $label,
        public MailboxScope $scope,
        public array $criteria = [],
        public array $mailboxes = [],
        public bool $editable = true,
        public bool $enabled = true,
    ) {}

    public function toQuery(): ImapSearchQuery
    {
        $query = new ImapSearchQuery();
        foreach ($this->criteria as $criterion) {
            $query = $criterion->applyTo($query);
        }

        return $query;
    }

    public function withEnabled(bool $enabled): self
    {
        return new self($this->id, $this->label, $this->scope, $this->criteria, $this->mailboxes, $this->editable, $enabled);
    }
}

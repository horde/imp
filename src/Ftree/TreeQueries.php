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

namespace Horde\Imp\Ftree;

use Horde\Imap\Client\ImapSearchQuery;
use Horde\Imp\Mailbox\Query\MailboxQuery;
use Horde\Imp\Mailbox\Query\MailboxTarget;
use Horde\Imp\Mailbox\Query\MessageSort;
use Horde\Imp\Search\VirtualFolder;
use Horde\Imp\Search\VirtualFolderResolver;
use InvalidArgumentException;

/**
 * Builds the MailboxQuery that lists what a tree row stands for.
 */
final readonly class TreeQueries
{
    public function __construct(private VirtualFolderResolver $resolver = new VirtualFolderResolver()) {}

    /**
     * The messages of one folder.
     *
     * @throws InvalidArgumentException If the node is not a selectable folder.
     */
    public function forNode(Tree $tree, string $nodeId, ?ImapSearchQuery $filter = null, MessageSort $sort = new MessageSort()): MailboxQuery
    {
        $node = $tree->get($nodeId);
        if ($node === null || $node->kind !== NodeKind::Mailbox || !$node->selectable || $node->mailbox === null) {
            throw new InvalidArgumentException('Not a folder with messages');
        }

        return new MailboxQuery([new MailboxTarget($node->accountId, $node->mailbox)], $filter, $sort);
    }

    /**
     * The messages a virtual folder matches, across its mailboxes. The
     * folder's own criteria apply.
     *
     * @throws InvalidArgumentException If the folder covers no mailbox.
     */
    public function forVirtualFolder(Tree $tree, VirtualFolder $folder, MessageSort $sort = new MessageSort()): MailboxQuery
    {
        $targets = [];
        foreach ($this->resolver->mailboxes($folder, $tree) as $id) {
            $node = $tree->get($id);
            if ($node?->mailbox !== null) {
                $targets[] = new MailboxTarget($node->accountId, $node->mailbox);
            }
        }
        if ($targets === []) {
            throw new InvalidArgumentException('The virtual folder covers no mailbox');
        }

        return new MailboxQuery($targets, $folder->toQuery(), $sort);
    }
}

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

namespace Horde\Imp\Ftree\Operation;

use Horde\Imp\Ftree\NodeId;
use Horde\Imp\Ftree\Tree;
use Horde\Imp\Mailbox\Folder\FolderListMode;
use Horde\Imp\Mailbox\Folder\FolderOperationException;
use Horde\Imp\Mailbox\Folder\Folders;
use Horde\Imp\Mailbox\Folder\SpecialFolders;

/**
 * Create a folder by its full mailbox name and subscribe to it.
 */
final readonly class CreateFolder implements FolderOperation
{
    public string $mailbox;

    public function __construct(public string $account, string $mailbox)
    {
        $this->mailbox = NodeId::normalizeMailbox($mailbox);
    }

    public function accountId(Tree $tree): string
    {
        return $this->account;
    }

    public function check(Tree $tree, ?SpecialFolders $special = null): void
    {
        if ($this->mailbox === '') {
            throw new FolderOperationException('A folder needs a name');
        }
        if ($tree->get(NodeId::mailbox($this->account, $this->mailbox))?->selectable) {
            throw new FolderOperationException(sprintf('Folder "%s" already exists', $this->mailbox));
        }
    }

    public function run(Tree $tree, Folders $folders): FolderOperationResult
    {
        $folders->create($this->mailbox);
        $folders->subscribe($this->mailbox);

        // Re-read so the node carries the server's own prefix and delimiter.
        foreach ($folders->list(FolderListMode::All) as $entry) {
            if (NodeId::normalizeMailbox($entry->mailbox()) === $this->mailbox) {
                $tree->addEntries($this->account, [$entry]);
                break;
            }
        }
        $id = NodeId::mailbox($this->account, $this->mailbox);
        if (!$tree->has($id)) {
            throw new FolderOperationException(sprintf('Folder "%s" was created but is not listed', $this->mailbox));
        }

        return new FolderOperationResult($id);
    }
}

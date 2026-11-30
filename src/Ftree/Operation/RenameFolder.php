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
use Horde\Imp\Mailbox\Folder\FolderOperationException;
use Horde\Imp\Mailbox\Folder\Folders;
use Horde\Imp\Mailbox\Folder\SpecialFolders;

/**
 * Rename (or move) a folder, with everything below it. The new name is a
 * full mailbox name.
 */
final readonly class RenameFolder extends ExistingFolderOperation
{
    public string $newMailbox;

    public function __construct(string $nodeId, string $newMailbox)
    {
        parent::__construct($nodeId);
        $this->newMailbox = NodeId::normalizeMailbox($newMailbox);
    }

    public function check(Tree $tree, ?SpecialFolders $special = null): void
    {
        $node = $this->protectedNode($tree, $special);
        $target = NodeId::mailbox($node->accountId, $this->newMailbox);
        if ($this->newMailbox === '' || ($target !== $this->nodeId && $tree->get($target)?->selectable)) {
            throw new FolderOperationException(sprintf('Cannot rename to "%s"', $this->newMailbox));
        }
    }

    public function run(Tree $tree, Folders $folders): FolderOperationResult
    {
        $folders->rename((string) $this->node($tree)->mailbox, $this->newMailbox);

        return new FolderOperationResult($tree->rename($this->nodeId, $this->newMailbox));
    }
}

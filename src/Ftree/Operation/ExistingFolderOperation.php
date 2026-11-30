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

use Horde\Imp\Ftree\Node;
use Horde\Imp\Ftree\NodeKind;
use Horde\Imp\Ftree\Tree;
use Horde\Imp\Mailbox\Folder\FolderOperationException;
use Horde\Imp\Mailbox\Folder\SpecialFolders;

/**
 * Shared rules of operations on a folder that exists in the tree.
 */
abstract readonly class ExistingFolderOperation implements FolderOperation
{
    public function __construct(public string $nodeId) {}

    public function accountId(Tree $tree): string
    {
        return $this->node($tree)->accountId;
    }

    /**
     * The target as a real, selectable folder.
     *
     * @throws FolderOperationException
     */
    protected function node(Tree $tree): Node
    {
        $node = $tree->get($this->nodeId);
        if ($node === null || $node->kind !== NodeKind::Mailbox || !$node->selectable || $node->mailbox === null) {
            throw new FolderOperationException('Not a folder');
        }

        return $node;
    }

    /**
     * As node(), but also not INBOX and not a special folder.
     *
     * @throws FolderOperationException
     */
    protected function protectedNode(Tree $tree, ?SpecialFolders $special): Node
    {
        $node = $this->node($tree);
        if ($node->isInbox()) {
            throw new FolderOperationException('INBOX cannot be renamed or deleted');
        }
        if ($special?->isSpecial((string) $node->mailbox)) {
            throw new FolderOperationException(sprintf('Special folder "%s" cannot be renamed or deleted', $node->mailbox));
        }

        return $node;
    }
}

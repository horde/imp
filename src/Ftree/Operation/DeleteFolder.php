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
use Horde\Imp\Ftree\Tree;
use Horde\Imp\Mailbox\Folder\FolderOperationException;
use Horde\Imp\Mailbox\Folder\Folders;
use Horde\Imp\Mailbox\Folder\SpecialFolders;

/**
 * Delete a folder. With $recursive its subfolders go first, deepest first,
 * so servers that refuse non-leaf deletion work too. Without it, a folder
 * with children stays in the tree as a placeholder.
 */
final readonly class DeleteFolder extends ExistingFolderOperation
{
    public function __construct(string $nodeId, public bool $recursive = false)
    {
        parent::__construct($nodeId);
    }

    public function check(Tree $tree, ?SpecialFolders $special = null): void
    {
        $this->protectedNode($tree, $special);
        if ($this->recursive) {
            foreach ($this->below($tree, $this->nodeId) as $child) {
                if ($special?->isSpecial((string) $child->mailbox)) {
                    throw new FolderOperationException(sprintf('Special folder "%s" cannot be deleted', $child->mailbox));
                }
            }
        }
    }

    public function run(Tree $tree, Folders $folders): FolderOperationResult
    {
        $node = $this->node($tree);
        if ($this->recursive) {
            foreach (array_reverse($this->below($tree, $this->nodeId)) as $child) {
                $folders->delete((string) $child->mailbox);
            }
        }
        $folders->delete((string) $node->mailbox);
        $tree->delete($this->nodeId, $this->recursive);

        return new FolderOperationResult();
    }

    /**
     * @return list<Node> Selectable descendants, parents before children.
     */
    private function below(Tree $tree, string $id): array
    {
        $found = [];
        foreach ($tree->children($id) as $child) {
            if ($child->selectable) {
                $found[] = $child;
            }
            array_push($found, ...$this->below($tree, $child->id));
        }

        return $found;
    }
}

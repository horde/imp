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

use Horde\Imp\Ftree\Tree;
use Horde\Imp\Mailbox\Folder\Folders;
use Horde\Imp\Mailbox\Folder\SpecialFolders;

/**
 * Subscribe to or unsubscribe from a folder. Allowed on special folders.
 */
final readonly class SetSubscription extends ExistingFolderOperation
{
    public function __construct(string $nodeId, public bool $subscribed)
    {
        parent::__construct($nodeId);
    }

    public function check(Tree $tree, ?SpecialFolders $special = null): void
    {
        $this->node($tree);
    }

    public function run(Tree $tree, Folders $folders): FolderOperationResult
    {
        $folders->subscribe((string) $this->node($tree)->mailbox, $this->subscribed);
        $this->subscribed ? $tree->subscribe($this->nodeId) : $tree->unsubscribe($this->nodeId);

        return new FolderOperationResult();
    }
}

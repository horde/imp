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
use Horde\Imp\Mailbox\Folder\FolderOperationException;
use Horde\Imp\Mailbox\Folder\Folders;
use Horde\Imp\Mailbox\Folder\SpecialFolders;

/**
 * One change to the folders of one account, as a plain value.
 *
 * An operation holds only what the caller asked for (node IDs, names), so
 * it can be built from a request, logged, queued or tested without a
 * connection. FolderOperations runs it.
 */
interface FolderOperation
{
    /**
     * The account the operation applies to.
     *
     * @throws FolderOperationException If it names no known folder.
     */
    public function accountId(Tree $tree): string;

    /**
     * Validate against the current tree. No server contact, no change.
     *
     * @throws FolderOperationException
     */
    public function check(Tree $tree, ?SpecialFolders $special = null): void;

    /**
     * Do it: on the server first, then in the tree. The tree is only
     * changed once the server accepted. Does not re-run check().
     *
     * @throws FolderOperationException
     */
    public function run(Tree $tree, Folders $folders): FolderOperationResult;
}

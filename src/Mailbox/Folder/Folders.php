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

namespace Horde\Imp\Mailbox\Folder;

/**
 * The folders of one mailbox account, as reported by its connection.
 */
interface Folders
{
    /**
     * @return list<FolderEntry>
     */
    public function list(FolderListMode $mode): array;

    /**
     * Create a folder by its full mailbox name.
     *
     * @throws FolderOperationException If unsupported or refused.
     */
    public function create(string $mailbox): void;

    /**
     * @throws FolderOperationException If unsupported or refused.
     */
    public function rename(string $mailbox, string $newMailbox): void;

    /**
     * Delete one folder; folders below it are not touched.
     *
     * @throws FolderOperationException If unsupported or refused.
     */
    public function delete(string $mailbox): void;

    /**
     * @throws FolderOperationException If unsupported or refused.
     */
    public function subscribe(string $mailbox, bool $subscribe = true): void;
}

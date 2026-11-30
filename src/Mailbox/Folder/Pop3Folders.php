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
 * Source for accounts without folder support (e.g. POP3): INBOX only.
 */
final class Pop3Folders implements Folders
{
    public function list(FolderListMode $mode): array
    {
        return $mode === FolderListMode::Unsubscribed
            ? []
            : [new FolderEntry(['INBOX'], subscribed: true)];
    }

    public function create(string $mailbox): void
    {
        throw $this->unsupported();
    }

    public function rename(string $mailbox, string $newMailbox): void
    {
        throw $this->unsupported();
    }

    public function delete(string $mailbox): void
    {
        throw $this->unsupported();
    }

    public function subscribe(string $mailbox, bool $subscribe = true): void
    {
        throw $this->unsupported();
    }

    private function unsupported(): FolderOperationException
    {
        return new FolderOperationException('This account has no folders to manage');
    }
}

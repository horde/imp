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

use Horde\Imap\Client\SystemFlag;

/**
 * The virtual folders IMP ships with. Labels are passed in so the caller
 * can translate them; no gettext or global state is used here.
 */
final class BuiltinVirtualFolders
{
    public const INBOX = 'vinbox';
    public const TRASH = 'vtrash';

    private function __construct() {}

    /** Unread, undeleted messages of all polled mailboxes. */
    public static function inbox(string $label = 'Virtual Inbox', bool $enabled = true): VirtualFolder
    {
        return new VirtualFolder(
            self::INBOX,
            $label,
            MailboxScope::Polled,
            [new FlagCriterion(SystemFlag::Seen, false), new FlagCriterion(SystemFlag::Deleted, false)],
            editable: false,
            enabled: $enabled,
        );
    }

    /** Messages flagged deleted in any mailbox. */
    public static function trash(string $label = 'Virtual Trash', bool $enabled = true): VirtualFolder
    {
        return new VirtualFolder(
            self::TRASH,
            $label,
            MailboxScope::All,
            [new FlagCriterion(SystemFlag::Deleted, true)],
            editable: false,
            enabled: $enabled,
        );
    }
}

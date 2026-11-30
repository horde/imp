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
 * The roles a folder can have for the user (the legacy IMP_Mailbox::SPECIAL_*).
 */
enum SpecialUse: string
{
    case Drafts = 'drafts';
    case Sent = 'sent';
    case Spam = 'spam';
    case Templates = 'composetemplates';
    case Trash = 'trash';
    case User = 'userspecial';

    /**
     * Folders that hold outgoing mail (legacy "special_outgoing").
     */
    public function isOutgoing(): bool
    {
        return match ($this) {
            self::Drafts, self::Sent, self::Templates => true,
            default => false,
        };
    }
}

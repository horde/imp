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
 * Which folders a Folders should report.
 */
enum FolderListMode
{
    /** Only subscribed folders that exist. */
    case Subscribed;

    /** Only folders that are not subscribed. */
    case Unsubscribed;

    /** Every folder, flagged with its subscription state. */
    case All;
}

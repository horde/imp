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

/**
 * Which mailboxes a virtual folder searches.
 */
enum MailboxScope: string
{
    /** The mailboxes marked for polling. */
    case Polled = 'polled';

    /** Every selectable mailbox of every account. */
    case All = 'all';

    /** The explicit list of node IDs of the virtual folder. */
    case Explicit = 'explicit';
}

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

namespace Horde\Imp\Ftree;

/**
 * The kind of a folder tree node.
 */
enum NodeKind: string
{
    /** Root of one mailbox account. */
    case Account = 'account';

    /** A folder on the server (selectable or a pure hierarchy placeholder). */
    case Mailbox = 'mailbox';

    /** A synthetic grouping node (e.g. the "other users" namespace). */
    case Container = 'container';

    /** A virtual folder: a saved search shown like a mailbox (rows only, never a tree Node). */
    case Virtual = 'virtual';
}

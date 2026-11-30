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

use Horde\Imp\Ftree\NodeKind;
use Horde\Imp\Ftree\Tree;

/**
 * Finds the mailboxes a virtual folder searches, as node IDs of a tree.
 */
final readonly class VirtualFolderResolver
{
    /**
     * @return list<string> Node IDs of selectable mailboxes, in tree order.
     */
    public function mailboxes(VirtualFolder $folder, Tree $tree): array
    {
        if ($folder->scope === MailboxScope::Explicit) {
            return array_values(array_filter(
                $folder->mailboxes,
                static fn(string $id): bool => ($node = $tree->get($id)) !== null
                    && $node->kind === NodeKind::Mailbox && $node->selectable
            ));
        }

        $ids = [];
        foreach ($tree as $node) {
            if ($node->kind !== NodeKind::Mailbox || !$node->selectable) {
                continue;
            }
            if ($folder->scope === MailboxScope::All || $tree->isPolled($node->id)) {
                $ids[] = $node->id;
            }
        }

        return $ids;
    }
}

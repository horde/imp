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

use Horde\Imp\Mailbox\Folder\SpecialFolders;

/**
 * Turns a TreeView into presentable rows.
 *
 * Special folders are resolved per account, unseen counts come from a
 * caller-supplied lookup (poll data lives elsewhere), and the view decides
 * which nodes appear.
 */
final class TreeRows
{
    /**
     * @param array<string, SpecialFolders>          $special Per account ID.
     * @param (callable(Node): ?int)|null            $unseen  Unseen count of a node.
     *
     * @return list<TreeRow>
     */
    public static function build(Tree $tree, TreeView $view, array $special = [], ?callable $unseen = null): array
    {
        $rows = [];
        foreach ($view as $node) {
            $rows[] = new TreeRow(
                nodeId: $node->id,
                accountId: $node->accountId,
                kind: $node->kind,
                label: $node->label,
                depth: self::depth($tree, $node),
                selectable: $node->kind === NodeKind::Mailbox && $node->selectable,
                open: $tree->isOpen($node->id),
                hasChildren: $tree->hasChildren($node->id),
                subscribed: $node->subscribed,
                special: $node->mailbox === null ? null : ($special[$node->accountId] ?? null)?->useOf($node->mailbox),
                unseen: $unseen === null ? null : $unseen($node),
            );
        }

        return $rows;
    }

    private static function depth(Tree $tree, Node $node): int
    {
        $depth = 0;
        for ($parent = $tree->parent($node->id); $parent !== null; $parent = $tree->parent($parent->id)) {
            $depth++;
        }

        return $depth;
    }
}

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

use Horde\Imp\Search\VirtualFolder;

/**
 * Presents virtual folders as rows, to be shown before or after the rows of
 * the real tree. Disabled folders are skipped.
 */
final class VirtualFolderRows
{
    /**
     * @param iterable<VirtualFolder>     $folders
     * @param (callable(VirtualFolder): ?int)|null $unseen
     *
     * @return list<TreeRow>
     */
    public static function build(iterable $folders, ?callable $unseen = null): array
    {
        $rows = [];
        foreach ($folders as $folder) {
            if (!$folder->enabled) {
                continue;
            }
            $rows[] = new TreeRow(
                nodeId: $folder->id,
                accountId: '',
                kind: NodeKind::Virtual,
                label: $folder->label,
                depth: 0,
                selectable: true,
                open: false,
                hasChildren: false,
                subscribed: true,
                unseen: $unseen === null ? null : $unseen($folder),
            );
        }

        return $rows;
    }
}

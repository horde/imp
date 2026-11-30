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

use Horde\Imp\Mailbox\Folder\SpecialUse;

/**
 * One presentable line of a tree: everything a renderer needs, already
 * resolved, so renderers need no access to the tree, prefs or globals.
 * Labels are plain text; renderers escape them for their output format.
 */
final readonly class TreeRow
{
    public function __construct(
        public string $nodeId,
        public string $accountId,
        public NodeKind $kind,
        public string $label,
        public int $depth,
        public bool $selectable,
        public bool $open,
        public bool $hasChildren,
        public bool $subscribed,
        public ?SpecialUse $special = null,
        public ?int $unseen = null,
    ) {}

    /**
     * Form/URL safe identifier, see NodeId::toToken().
     */
    public function token(): string
    {
        return NodeId::toToken($this->nodeId);
    }

    /**
     * Data for a client-side tree. Contains no markup.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->token(),
            'account' => $this->accountId,
            'kind' => $this->kind->name,
            'label' => $this->label,
            'depth' => $this->depth,
            'selectable' => $this->selectable,
            'open' => $this->open,
            'children' => $this->hasChildren,
            'subscribed' => $this->subscribed,
            'special' => $this->special?->value,
            'unseen' => $this->unseen,
        ];
    }
}

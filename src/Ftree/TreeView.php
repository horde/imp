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

use Closure;
use Horde\Imp\Mailbox\Folder\SpecialFolders;
use IteratorAggregate;
use Traversable;

/**
 * An immutable, composable view onto a Tree.
 *
 * Replaces the bit mask of the legacy IMP_Ftree_IteratorFilter with named
 * methods; every method returns a new view. Two kinds of restriction exist,
 * mirroring the legacy filters:
 *
 * - Pruning ones (onlyOpen, withoutChildren, withoutAccounts, listing by
 *   subscription) also drop everything below a skipped node.
 * - Flat ones (withoutContainers, onlyPolled, excluding, where) drop single
 *   nodes only; their descendants are still visited.
 *
 * By default the view honours the subscription settings, like the legacy
 * default filter.
 *
 * @implements IteratorAggregate<string, Node>
 */
final class TreeView implements IteratorAggregate
{
    /** @var list<Closure(Node, Tree): bool> */
    private array $predicates = [];

    private function __construct(
        private readonly Tree $tree,
        private readonly ?string $below = null,
        private readonly bool $open = false,
        private readonly bool $nested = true,
        private readonly bool $unsubscribed = false,
        private readonly bool $accounts = true,
        array $predicates = [],
    ) {
        $this->predicates = $predicates;
    }

    /**
     * The whole tree, account roots included.
     */
    public static function of(Tree $tree): self
    {
        return new self($tree);
    }

    /**
     * Only the descendants of a node (the node itself is not listed).
     */
    public function below(string $nodeId): self
    {
        return $this->with(below: $nodeId);
    }

    /**
     * Descend only into open nodes (legacy EXPANDED).
     */
    public function onlyOpen(): self
    {
        return $this->with(open: true);
    }

    /**
     * Do not descend at all: only the first level (legacy CHILDREN).
     */
    public function withoutChildren(): self
    {
        return $this->with(nested: false);
    }

    /**
     * Ignore the subscription settings (legacy UNSUB removed).
     */
    public function includeUnsubscribed(): self
    {
        return $this->with(unsubscribed: true);
    }

    /**
     * Skip the account roots; the folders of all accounts are still listed.
     */
    public function withoutAccounts(): self
    {
        return $this->with(accounts: false);
    }

    /**
     * Skip everything that is not a selectable mailbox: accounts,
     * namespace containers and placeholder folders (legacy CONTAINERS).
     */
    public function withoutContainers(): self
    {
        return $this->where(
            static fn(Node $n): bool => $n->kind === NodeKind::Mailbox && $n->selectable
        );
    }

    /**
     * Only mailboxes that are polled for new mail (legacy POLLED).
     */
    public function onlyPolled(): self
    {
        return $this->where(
            static fn(Node $n, Tree $t): bool => $n->kind === NodeKind::Mailbox && $t->isPolled($n->id)
        );
    }

    /**
     * Skip the special folders such as drafts and trash (legacy SPECIALMBOXES).
     */
    public function withoutSpecial(SpecialFolders $special): self
    {
        return $this->where(
            static fn(Node $n): bool => $n->mailbox === null || !$special->isSpecial($n->mailbox)
        );
    }

    /**
     * Skip the given node IDs (legacy Mailboxes filter).
     *
     * @param list<string> $nodeIds
     */
    public function excluding(array $nodeIds): self
    {
        $skip = array_fill_keys($nodeIds, true);

        return $this->where(static fn(Node $n): bool => !isset($skip[$n->id]));
    }

    /**
     * Keep only nodes the predicate accepts (flat; descendants still visited).
     * Use for criteria the tree does not know, e.g. special folders.
     *
     * @param Closure(Node, Tree): bool $predicate
     */
    public function where(Closure $predicate): self
    {
        return $this->with(predicates: [...$this->predicates, $predicate]);
    }

    /**
     * @return Traversable<string, Node>
     */
    public function getIterator(): Traversable
    {
        if ($this->below !== null) {
            yield from $this->descend($this->below);

            return;
        }
        foreach ($this->tree->accountIds() as $accountId) {
            $root = $this->tree->get(NodeId::account($accountId));
            if ($root === null) {
                continue;
            }
            if ($this->accepts($root) && $this->accounts) {
                yield $root->id => $root;
            }
            yield from $this->descend($root->id);
        }
    }

    /**
     * @return list<Node>
     */
    public function toList(): array
    {
        return array_values(iterator_to_array($this, false));
    }

    /**
     * @return Traversable<string, Node>
     */
    private function descend(string $parentId): Traversable
    {
        foreach ($this->tree->children($parentId) as $child) {
            if (!$this->unsubscribed && !$this->tree->isListed($child)) {
                continue;
            }
            if ($this->accepts($child)) {
                yield $child->id => $child;
            }
            if ($this->nested && (!$this->open || $this->tree->isOpen($child->id))) {
                yield from $this->descend($child->id);
            }
        }
    }

    private function accepts(Node $node): bool
    {
        foreach ($this->predicates as $predicate) {
            if (!$predicate($node, $this->tree)) {
                return false;
            }
        }

        return true;
    }

    private function with(
        ?string $below = null,
        ?bool $open = null,
        ?bool $nested = null,
        ?bool $unsubscribed = null,
        ?bool $accounts = null,
        ?array $predicates = null,
    ): self {
        return new self(
            $this->tree,
            $below ?? $this->below,
            $open ?? $this->open,
            $nested ?? $this->nested,
            $unsubscribed ?? $this->unsubscribed,
            $accounts ?? $this->accounts,
            $predicates ?? $this->predicates,
        );
    }
}

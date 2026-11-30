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

use ArrayIterator;
use Countable;
use Generator;
use InvalidArgumentException;
use IteratorAggregate;
use Horde\Imp\Mailbox\Folder\ContainerKey;
use Horde\Imp\Mailbox\Folder\FolderEntry;
use LogicException;
use RuntimeException;
use Traversable;

/**
 * The folder tree of all mailbox accounts.
 *
 * Main and additional accounts are handled identically: every account is a
 * root node, every folder is keyed "{accountId}\0{mailbox}" (see NodeId).
 *
 * The tree is a model only. It performs no IMAP I/O; callers apply changes
 * on the server and then mirror them here (delete(), rename(), subscribe()).
 * Open/polled state is delegated to TreePreferences.
 *
 * @implements IteratorAggregate<string, Node>
 */
final class Tree implements Countable, IteratorAggregate
{
    private const FORMAT_VERSION = 1;

    /** @var array<string, Node> */
    private array $nodes = [];

    /** @var array<string, list<string>> Parent ID => child IDs. */
    private array $children = [];

    /** @var array<string, true> Parents whose child list is sorted. */
    private array $sorted = [];

    /** @var list<string> */
    private array $accountOrder = [];

    /** @var array<string, string> */
    private array $accountErrors = [];

    /** @var array<string, true> */
    private array $added = [];

    /** @var array<string, true> */
    private array $changed = [];

    /** @var array<string, true> */
    private array $deleted = [];

    public function __construct(private readonly TreePreferences $preferences) {}

    /* Accounts */

    public function addAccount(string $accountId, string $label): Node
    {
        if (isset($this->nodes[NodeId::account($accountId)])) {
            throw new InvalidArgumentException(sprintf('Account %s already exists', $accountId));
        }
        $node = new Node(
            id: NodeId::account($accountId),
            accountId: $accountId,
            kind: NodeKind::Account,
            label: $label,
            parentId: null,
            selectable: false,
        );
        $this->nodes[$node->id] = $node;
        $this->children[$node->id] = [];
        $this->accountOrder[] = $accountId;
        $this->markAdded($node->id);

        return $node;
    }

    public function removeAccount(string $accountId): void
    {
        $id = NodeId::account($accountId);
        if (!isset($this->nodes[$id])) {
            return;
        }
        $this->removeSubtree($id);
        $this->accountOrder = array_values(array_diff($this->accountOrder, [$accountId]));
        unset($this->accountErrors[$accountId]);
    }

    /**
     * @return list<string>
     */
    public function accountIds(): array
    {
        return $this->accountOrder;
    }

    public function setAccountError(string $accountId, ?string $message): void
    {
        if ($message === null) {
            unset($this->accountErrors[$accountId]);
        } else {
            $this->accountErrors[$accountId] = $message;
        }
        $this->markChanged(NodeId::account($accountId));
    }

    /**
     * @return array<string, string>  Account ID => error message.
     */
    public function accountErrors(): array
    {
        return $this->accountErrors;
    }

    /* Population */

    /**
     * @param iterable<FolderEntry> $entries
     */
    public function addEntries(string $accountId, iterable $entries): void
    {
        $root = NodeId::account($accountId);
        if (!isset($this->nodes[$root])) {
            throw new InvalidArgumentException(sprintf('Unknown account %s', $accountId));
        }
        foreach ($entries as $entry) {
            $this->insertEntry($accountId, $entry);
        }
    }

    /* Lookup */

    public function has(string $id): bool
    {
        return isset($this->nodes[$id]);
    }

    public function get(string $id): ?Node
    {
        return $this->nodes[$id] ?? null;
    }

    public function parent(string $id): ?Node
    {
        $parentId = ($this->nodes[$id] ?? null)?->parentId;

        return $parentId === null ? null : ($this->nodes[$parentId] ?? null);
    }

    public function hasChildren(string $id): bool
    {
        return ($this->children[$id] ?? []) !== [];
    }

    /**
     * Children in display order: INBOX first, then folders by natural
     * case-insensitive label, containers last.
     *
     * @return list<Node>
     */
    public function children(string $id): array
    {
        if (!isset($this->children[$id])) {
            return [];
        }
        if (!isset($this->sorted[$id])) {
            usort($this->children[$id], $this->compare(...));
            $this->sorted[$id] = true;
        }

        return array_map(fn(string $childId): Node => $this->nodes[$childId], $this->children[$id]);
    }

    public function count(): int
    {
        return count($this->nodes);
    }

    /**
     * All nodes depth-first in display order, keyed by node ID.
     *
     * @return Traversable<string, Node>
     */
    public function getIterator(): Traversable
    {
        return new ArrayIterator(iterator_to_array($this->walk(false), true));
    }

    /**
     * The nodes a UI would show: depth-first, descending only into open
     * nodes, honouring the subscription settings. Account roots are always
     * listed and always descended into.
     *
     * @return Generator<string, Node>
     */
    public function visible(): Generator
    {
        yield from $this->walk(true);
    }

    /* Open / poll state */

    public function isOpen(string $id): bool
    {
        return $this->preferences->isExpanded($id);
    }

    /**
     * @param string|list<string> $ids
     */
    public function expand(string|array $ids, bool $recursive = false): void
    {
        foreach ((array) $ids as $id) {
            if (!$this->hasChildren($id)) {
                continue;
            }
            $this->preferences->setExpanded($id, true);
            if ($recursive) {
                $this->expand($this->children[$id], true);
            }
        }
    }

    public function expandAll(): void
    {
        foreach (array_keys($this->nodes) as $id) {
            $this->expand($id);
        }
    }

    /**
     * @param string|list<string> $ids
     */
    public function collapse(string|array $ids): void
    {
        foreach ((array) $ids as $id) {
            $this->preferences->setExpanded($id, false);
        }
    }

    public function collapseAll(): void
    {
        $this->collapse(array_keys($this->nodes));
    }

    /**
     * INBOX is always polled.
     */
    public function isPolled(string $id): bool
    {
        $node = $this->nodes[$id] ?? null;

        return $node !== null
            && ($node->isInbox() || $this->preferences->isPolled($id));
    }

    public function setPolled(string $id, bool $polled): void
    {
        if (isset($this->nodes[$id]) && $this->nodes[$id]->kind === NodeKind::Mailbox) {
            $this->preferences->setPolled($id, $polled);
        }
    }

    /* Mutation */

    public function subscribe(string $id): void
    {
        $this->setSubscribed($id, true);
    }

    public function unsubscribe(string $id): void
    {
        $this->setSubscribed($id, false);
    }

    /**
     * Remove a folder from the tree.
     *
     * A folder that still has children is kept as a non-selectable hierarchy
     * placeholder unless $recursive is set. Ancestors that become empty
     * placeholders are pruned.
     *
     * @return bool  False if the node does not exist or may not be removed
     *               (INBOX, accounts, containers).
     */
    public function delete(string $id, bool $recursive = false): bool
    {
        $node = $this->nodes[$id] ?? null;
        if ($node === null || $node->kind !== NodeKind::Mailbox || $node->isInbox()) {
            return false;
        }

        if (!$recursive && $this->hasChildren($id)) {
            $this->nodes[$id] = $node->withFlags(false, false, $node->noInferiors);
            $this->markChanged($id);

            return true;
        }

        $parentId = $node->parentId;
        $this->removeSubtree($id);
        $this->pruneEmptyAncestors($parentId);

        return true;
    }

    /**
     * Rename a folder and everything below it.
     *
     * The new name is a full mailbox name using the node's delimiter. Missing
     * ancestors are created as placeholders.
     *
     * @return string  The new node ID.
     * @throws LogicException         The node is not a renameable folder.
     * @throws RuntimeException       The target already exists.
     */
    public function rename(string $id, string $newMailbox): string
    {
        $node = $this->nodes[$id] ?? null;
        if ($node === null || $node->kind !== NodeKind::Mailbox || $node->isInbox()) {
            throw new LogicException('Only existing, non-INBOX folders can be renamed');
        }

        $old = (string) $node->mailbox;
        $new = NodeId::normalizeMailbox($newMailbox);
        $delimiter = (string) $node->delimiter;
        $prefix = ($node->prefix !== '' && str_starts_with($new, $node->prefix)) ? $node->prefix : '';

        $subtree = $this->subtreeIds($id);
        $targetId = NodeId::mailbox($node->accountId, $new);
        if ($targetId !== $id && isset($this->nodes[$targetId]) && !in_array($targetId, $subtree, true)) {
            throw new RuntimeException(sprintf('Folder %s already exists', $new));
        }

        $oldParent = $node->parentId;
        $base = $this->baseParent($node);
        $moved = array_map(fn(string $sid): Node => $this->nodes[$sid], $subtree);
        $state = [];
        foreach ($subtree as $sid) {
            $state[$sid] = [$this->preferences->isExpanded($sid), $this->preferences->isPolled($sid)];
        }
        $this->removeSubtree($id);

        $segments = $this->split(substr($new, strlen($prefix)), $delimiter);
        $newParent = $this->ensureAncestors($node->accountId, $base, $prefix, array_slice($segments, 0, -1), $delimiter, $node->namespace);
        $newIds = [];
        foreach ($moved as $item) {
            $mailbox = $new . substr((string) $item->mailbox, strlen($old));
            $isRoot = $item->id === $id;
            $parentId = $isRoot
                ? $newParent
                : ($newIds[$item->parentId] ?? $newParent);
            $label = $isRoot ? (string) end($segments) : $item->label;
            $relocated = $item->relocated($mailbox, $label, $parentId);
            $newIds[$item->id] = $relocated->id;
            $this->attach($relocated);
            $this->preferences->setExpanded($relocated->id, $state[$item->id][0]);
            $this->preferences->setPolled($relocated->id, $state[$item->id][1]);
        }
        $this->pruneEmptyAncestors($oldParent);

        return $newIds[$id];
    }

    /* Persistence */

    /**
     * Everything needed to rebuild the tree, as plain scalars/arrays.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $nodes = [];
        foreach ($this->nodes as $node) {
            $nodes[] = $node->toArray();
        }

        return [
            'v' => self::FORMAT_VERSION,
            'accounts' => $this->accountOrder,
            'errors' => $this->accountErrors,
            'nodes' => $nodes,
        ];
    }

    /**
     * @param array<string, mixed> $data  As returned by toArray().
     */
    public static function fromArray(array $data, TreePreferences $preferences): self
    {
        if (($data['v'] ?? null) !== self::FORMAT_VERSION) {
            throw new InvalidArgumentException('Unsupported tree format');
        }
        $tree = new self($preferences);
        $tree->accountOrder = array_map('strval', $data['accounts'] ?? []);
        $tree->accountErrors = array_map('strval', $data['errors'] ?? []);
        foreach ($data['nodes'] ?? [] as $raw) {
            $node = Node::fromArray($raw);
            $tree->nodes[$node->id] = $node;
            $tree->children[$node->id] ??= [];
            if ($node->parentId !== null) {
                $tree->children[$node->parentId][] = $node->id;
            }
        }

        return $tree;
    }

    /* Change tracking */

    public function pullChanges(): TreeChanges
    {
        $changes = new TreeChanges(
            array_keys($this->added),
            array_keys($this->changed),
            array_keys($this->deleted),
        );
        $this->added = $this->changed = $this->deleted = [];

        return $changes;
    }

    /* Internals */

    private function insertEntry(string $accountId, FolderEntry $entry): void
    {
        $parentId = NodeId::account($accountId);

        if ($entry->namespace !== null && $this->preferences->usesNamespaceContainers()) {
            $parentId = $this->ensureContainer($accountId, $entry->namespace);
        }

        $delimiter = $entry->delimiter ?? '';
        $last = count($entry->parts);
        for ($level = 1; $level <= $last; ++$level) {
            $mailbox = NodeId::normalizeMailbox(
                $entry->prefix . implode($delimiter, array_slice($entry->parts, 0, $level))
            );
            $id = NodeId::mailbox($accountId, $mailbox);
            $isLeaf = $level === $last;
            $existing = $this->nodes[$id] ?? null;

            if ($existing === null) {
                $this->attach(new Node(
                    id: $id,
                    accountId: $accountId,
                    kind: NodeKind::Mailbox,
                    label: $entry->parts[$level - 1],
                    parentId: $parentId,
                    mailbox: $mailbox,
                    delimiter: $entry->delimiter,
                    prefix: $entry->prefix,
                    selectable: $isLeaf && $entry->selectable,
                    subscribed: $isLeaf && $entry->subscribed,
                    noInferiors: $isLeaf && $entry->noInferiors,
                    namespace: $entry->namespace,
                ));
            } elseif ($isLeaf && $entry->selectable) {
                $this->nodes[$id] = $existing->withFlags(true, $entry->subscribed, $entry->noInferiors);
                $this->markChanged($id);
            }
            $parentId = $id;
        }
    }

    private function ensureContainer(string $accountId, ContainerKey $key): string
    {
        $id = NodeId::container($accountId, $key);
        if (!isset($this->nodes[$id])) {
            $this->attach(new Node(
                id: $id,
                accountId: $accountId,
                kind: NodeKind::Container,
                label: $key->value,
                parentId: NodeId::account($accountId),
                selectable: false,
                namespace: $key,
            ));
        }

        return $id;
    }

    /**
     * Make sure the placeholder folders for the given path segments exist.
     *
     * @param list<string> $segments
     *
     * @return string  ID of the deepest ancestor (or $base for no segments).
     */
    private function ensureAncestors(
        string $accountId,
        string $base,
        string $prefix,
        array $segments,
        string $delimiter,
        ?ContainerKey $namespace,
    ): string {
        $parentId = $base;
        foreach (array_keys($segments) as $index) {
            $mailbox = NodeId::normalizeMailbox(
                $prefix . implode($delimiter, array_slice($segments, 0, $index + 1))
            );
            $id = NodeId::mailbox($accountId, $mailbox);
            if (!isset($this->nodes[$id])) {
                $this->attach(new Node(
                    id: $id,
                    accountId: $accountId,
                    kind: NodeKind::Mailbox,
                    label: $segments[$index],
                    parentId: $parentId,
                    mailbox: $mailbox,
                    delimiter: $delimiter,
                    prefix: $prefix,
                    selectable: false,
                    namespace: $namespace,
                ));
            }
            $parentId = $id;
        }

        return $parentId;
    }

    /**
     * The account root or namespace container a top-level folder hangs from.
     */
    private function baseParent(Node $node): string
    {
        $parent = $node;
        while ($parent->parentId !== null) {
            $parent = $this->nodes[$parent->parentId];
            if ($parent->kind !== NodeKind::Mailbox) {
                return $parent->id;
            }
        }

        return NodeId::account($node->accountId);
    }

    /**
     * @return list<string>
     */
    private function split(string $name, string $delimiter): array
    {
        return $delimiter === '' ? [$name] : explode($delimiter, $name);
    }

    private function attach(Node $node): void
    {
        $this->nodes[$node->id] = $node;
        $this->children[$node->id] ??= [];
        if ($node->parentId !== null) {
            $this->children[$node->parentId][] = $node->id;
            unset($this->sorted[$node->parentId]);
        }
        $this->markAdded($node->id);
    }

    private function setSubscribed(string $id, bool $subscribed): void
    {
        $node = $this->nodes[$id] ?? null;
        if ($node === null || $node->kind !== NodeKind::Mailbox || $node->subscribed === $subscribed) {
            return;
        }
        $this->nodes[$id] = $node->withSubscribed($subscribed);
        $this->markChanged($id);
    }

    /**
     * @return list<string>
     */
    private function subtreeIds(string $id): array
    {
        $ids = [$id];
        foreach ($this->children[$id] ?? [] as $childId) {
            array_push($ids, ...$this->subtreeIds($childId));
        }

        return $ids;
    }

    private function removeSubtree(string $id): void
    {
        $parentId = $this->nodes[$id]->parentId ?? null;
        foreach ($this->subtreeIds($id) as $removeId) {
            unset($this->nodes[$removeId], $this->children[$removeId], $this->sorted[$removeId]);
            $this->preferences->setExpanded($removeId, false);
            $this->preferences->setPolled($removeId, false);
            $this->markDeleted($removeId);
        }
        if ($parentId !== null && isset($this->children[$parentId])) {
            $this->children[$parentId] = array_values(array_diff($this->children[$parentId], [$id]));
            unset($this->sorted[$parentId]);
        }
    }

    private function pruneEmptyAncestors(?string $id): void
    {
        while ($id !== null && isset($this->nodes[$id])) {
            $node = $this->nodes[$id];
            if ($node->kind !== NodeKind::Mailbox || $node->selectable || $this->hasChildren($id)) {
                return;
            }
            $parentId = $node->parentId;
            $this->removeSubtree($id);
            $id = $parentId;
        }
    }

    private function markAdded(string $id): void
    {
        unset($this->deleted[$id]);
        $this->added[$id] = true;
    }

    private function markChanged(string $id): void
    {
        if (!isset($this->added[$id])) {
            $this->changed[$id] = true;
        }
    }

    private function markDeleted(string $id): void
    {
        if (isset($this->added[$id])) {
            unset($this->added[$id]);
        } else {
            $this->deleted[$id] = true;
        }
        unset($this->changed[$id]);
    }

    private function compare(string $a, string $b): int
    {
        $left = $this->nodes[$a];
        $right = $this->nodes[$b];

        return $this->rank($left) <=> $this->rank($right)
            ?: strnatcasecmp($left->label, $right->label)
            ?: strcmp($left->id, $right->id);
    }

    private function rank(Node $node): int
    {
        return match (true) {
            $node->isInbox() => 0,
            $node->kind === NodeKind::Container => 2,
            default => 1,
        };
    }

    /**
     * @return Generator<string, Node>
     */
    private function walk(bool $visibleOnly): Generator
    {
        foreach ($this->accountOrder as $accountId) {
            $rootId = NodeId::account($accountId);
            if (isset($this->nodes[$rootId])) {
                yield $rootId => $this->nodes[$rootId];
                yield from $this->walkChildren($rootId, $visibleOnly);
            }
        }
    }

    /**
     * @return Generator<string, Node>
     */
    private function walkChildren(string $parentId, bool $visibleOnly): Generator
    {
        foreach ($this->children($parentId) as $child) {
            if ($visibleOnly && !$this->isListed($child)) {
                continue;
            }
            yield $child->id => $child;
            if (!$visibleOnly || $this->isOpen($child->id)) {
                yield from $this->walkChildren($child->id, $visibleOnly);
            }
        }
    }

    /**
     * Folder visibility according to the subscription settings: unless
     * unsubscribed folders are shown, a folder is listed if it is subscribed
     * or leads to a subscribed one.
     */
    public function isListed(Node $node): bool
    {
        if ($node->kind !== NodeKind::Mailbox
            || !$this->preferences->usesSubscriptions()
            || $this->preferences->showUnsubscribed()
        ) {
            return true;
        }
        if ($node->subscribed && $node->selectable) {
            return true;
        }
        foreach ($this->children($node->id) as $child) {
            if ($this->isListed($child)) {
                return true;
            }
        }

        return false;
    }
}

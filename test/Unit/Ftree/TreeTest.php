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

namespace Horde\IMP\Test\Unit\Ftree;

use Horde\Imp\Mailbox\Folder\ContainerKey;
use Horde\Imp\Mailbox\Folder\FolderEntry;
use Horde\Imp\Ftree\InMemoryTreePreferences;
use Horde\Imp\Ftree\NodeId;
use Horde\Imp\Ftree\NodeKind;
use Horde\Imp\Ftree\Tree;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(Tree::class)]
class TreeTest extends TestCase
{
    private function entry(string $mailbox, string $delimiter = '/'): FolderEntry
    {
        return new FolderEntry(explode($delimiter, $mailbox), $delimiter, subscribed: true);
    }

    private function tree(?InMemoryTreePreferences $prefs = null, string ...$mailboxes): Tree
    {
        $tree = new Tree($prefs ?? new InMemoryTreePreferences());
        $tree->addAccount('a', 'Main');
        $tree->addEntries('a', array_map(fn(string $m): FolderEntry => $this->entry($m), $mailboxes));

        return $tree;
    }

    /** @return list<string> */
    private function mailboxes(Tree $tree): array
    {
        $out = [];
        foreach ($tree as $node) {
            if ($node->kind === NodeKind::Mailbox) {
                $out[] = $node->mailbox;
            }
        }

        return $out;
    }

    public function testIntermediateFoldersAreCreatedAsPlaceholders(): void
    {
        $tree = $this->tree(null, 'INBOX', 'Work/Projects/Alpha');

        $work = $tree->get(NodeId::mailbox('a', 'Work'));
        $this->assertNotNull($work);
        $this->assertFalse($work->selectable);
        $this->assertSame('Work', $work->label);
        $alpha = $tree->get(NodeId::mailbox('a', 'Work/Projects/Alpha'));
        $this->assertTrue($alpha->selectable);
        $this->assertSame('Alpha', $alpha->label);
        $this->assertSame(NodeId::mailbox('a', 'Work/Projects'), $alpha->parentId);
    }

    public function testDisplayOrderPutsInboxFirstThenNaturalCaseInsensitive(): void
    {
        $tree = $this->tree(null, 'zeta', 'Folder10', 'folder2', 'INBOX', 'Alpha');

        $this->assertSame(['INBOX', 'Alpha', 'folder2', 'Folder10', 'zeta'], $this->mailboxes($tree));
    }

    public function testInboxIsNormalizedCaseInsensitively(): void
    {
        $tree = $this->tree(null, 'inbox');

        $this->assertTrue($tree->has(NodeId::mailbox('a', 'INBOX')));
        $this->assertTrue($tree->get(NodeId::mailbox('a', 'Inbox'))->isInbox());
    }

    public function testAccountsAreEqualAndKeepInsertionOrder(): void
    {
        $tree = new Tree(new InMemoryTreePreferences());
        $tree->addAccount('z', 'Z');
        $tree->addAccount('b', 'B');
        $tree->addEntries('z', [$this->entry('INBOX')]);
        $tree->addEntries('b', [$this->entry('INBOX')]);

        $this->assertSame(['z', 'b'], $tree->accountIds());
        $this->assertSame(
            [NodeId::mailbox('z', 'INBOX'), NodeId::mailbox('b', 'INBOX')],
            array_values(array_filter(
                array_keys(iterator_to_array($tree)),
                fn(string $id): bool => str_contains($id, "\0")
            ))
        );
    }

    public function testPlaceholderBecomesSelectableWhenRealEntryArrives(): void
    {
        $tree = $this->tree(null, 'A/B');
        $this->assertFalse($tree->get(NodeId::mailbox('a', 'A'))->selectable);

        $tree->addEntries('a', [$this->entry('A')]);

        $this->assertTrue($tree->get(NodeId::mailbox('a', 'A'))->selectable);
    }

    public function testNamespaceContainersGroupOtherUsersWhenEnabled(): void
    {
        $prefs = new InMemoryTreePreferences(namespaceContainers: true);
        $tree = new Tree($prefs);
        $tree->addAccount('a', 'Main');
        $tree->addEntries('a', [new FolderEntry(['user', 'bob', 'Sent'], '/', namespace: ContainerKey::Other)]);

        $container = $tree->get(NodeId::container('a', ContainerKey::Other));
        $this->assertSame(NodeKind::Container, $container->kind);
        $this->assertSame($container->id, $tree->get(NodeId::mailbox('a', 'user'))->parentId);

        $flat = new Tree(new InMemoryTreePreferences());
        $flat->addAccount('a', 'Main');
        $flat->addEntries('a', [new FolderEntry(['user', 'bob'], '/', namespace: ContainerKey::Other)]);
        $this->assertFalse($flat->has(NodeId::container('a', ContainerKey::Other)));
    }

    public function testPersonalNamespacePrefixDoesNotAddALevel(): void
    {
        $tree = new Tree(new InMemoryTreePreferences());
        $tree->addAccount('a', 'Main');
        $tree->addEntries('a', [new FolderEntry(['a', 'b'], '.', prefix: 'INBOX.')]);

        $top = $tree->get(NodeId::mailbox('a', 'INBOX.a'));
        $this->assertSame('a', $top->label);
        $this->assertSame('a', $top->parentId);
        $this->assertTrue($tree->has(NodeId::mailbox('a', 'INBOX.a.b')));
    }

    public function testExpandOnlyAffectsNodesWithChildrenAndRecurses(): void
    {
        $prefs = new InMemoryTreePreferences();
        $tree = $this->tree($prefs, 'A/B/C', 'Leaf');
        $a = NodeId::mailbox('a', 'A');
        $b = NodeId::mailbox('a', 'A/B');

        $tree->expand(NodeId::mailbox('a', 'Leaf'));
        $this->assertFalse($tree->isOpen(NodeId::mailbox('a', 'Leaf')));

        $tree->expand($a, recursive: true);
        $this->assertTrue($tree->isOpen($a));
        $this->assertTrue($tree->isOpen($b));

        $tree->collapseAll();
        $this->assertFalse($tree->isOpen($a));
        $tree->expandAll();
        $this->assertTrue($tree->isOpen($b));
    }

    public function testVisibleDescendsOnlyIntoOpenNodes(): void
    {
        $tree = $this->tree(null, 'A/B', 'Leaf');
        $ids = fn(): array => array_map(fn($n) => $n->label, iterator_to_array($tree->visible(), false));

        $this->assertSame(['Main', 'A', 'Leaf'], $ids());
        $tree->expand(NodeId::mailbox('a', 'A'));
        $this->assertSame(['Main', 'A', 'B', 'Leaf'], $ids());
    }

    public function testVisibleHidesUnsubscribedBranchesUnlessConfigured(): void
    {
        $build = function (InMemoryTreePreferences $prefs): Tree {
            $tree = new Tree($prefs);
            $tree->addAccount('a', 'Main');
            $tree->addEntries('a', [
                new FolderEntry(['Sub'], '/', subscribed: true),
                new FolderEntry(['Unsub'], '/'),
                new FolderEntry(['Mixed', 'Child'], '/', subscribed: true),
            ]);
            $tree->expandAll();

            return $tree;
        };
        $labels = fn(Tree $t): array => array_map(fn($n) => $n->label, iterator_to_array($t->visible(), false));

        $this->assertSame(['Main', 'Mixed', 'Child', 'Sub'], $labels($build(new InMemoryTreePreferences())));
        $this->assertContains('Unsub', $labels($build(new InMemoryTreePreferences(showUnsubscribed: true))));
        $this->assertContains('Unsub', $labels($build(new InMemoryTreePreferences(subscriptions: false))));
    }

    public function testInboxIsAlwaysPolledOthersFollowPreferences(): void
    {
        $tree = $this->tree(null, 'INBOX', 'Lists');
        $lists = NodeId::mailbox('a', 'Lists');

        $this->assertTrue($tree->isPolled(NodeId::mailbox('a', 'INBOX')));
        $this->assertFalse($tree->isPolled($lists));
        $tree->setPolled($lists, true);
        $this->assertTrue($tree->isPolled($lists));
    }

    public function testSubscribeAndUnsubscribeTrackChanges(): void
    {
        $tree = $this->tree(null, 'Lists');
        $tree->pullChanges();
        $id = NodeId::mailbox('a', 'Lists');

        $tree->unsubscribe($id);
        $this->assertFalse($tree->get($id)->subscribed);
        $this->assertSame([$id], $tree->pullChanges()->changed);

        $tree->unsubscribe($id);
        $this->assertTrue($tree->pullChanges()->isEmpty());
    }

    public function testDeleteLeafPrunesEmptyPlaceholders(): void
    {
        $tree = $this->tree(null, 'A/B/C', 'A/Keep');

        $this->assertTrue($tree->delete(NodeId::mailbox('a', 'A/B/C')));

        $this->assertFalse($tree->has(NodeId::mailbox('a', 'A/B')));
        $this->assertTrue($tree->has(NodeId::mailbox('a', 'A')));
        $this->assertTrue($tree->has(NodeId::mailbox('a', 'A/Keep')));
    }

    public function testDeleteWithChildrenKeepsPlaceholderUnlessRecursive(): void
    {
        $tree = $this->tree(null, 'A', 'A/B');
        $a = NodeId::mailbox('a', 'A');

        $tree->delete($a);
        $this->assertFalse($tree->get($a)->selectable);
        $this->assertTrue($tree->has(NodeId::mailbox('a', 'A/B')));

        $tree->delete($a, recursive: true);
        $this->assertFalse($tree->has($a));
        $this->assertFalse($tree->has(NodeId::mailbox('a', 'A/B')));
    }

    public function testInboxAccountsAndUnknownNodesCannotBeDeleted(): void
    {
        $tree = $this->tree(null, 'INBOX');

        $this->assertFalse($tree->delete(NodeId::mailbox('a', 'INBOX')));
        $this->assertFalse($tree->delete('a'));
        $this->assertFalse($tree->delete('nope'));
    }

    public function testRenameMovesSubtreeAndKeepsOpenState(): void
    {
        $prefs = new InMemoryTreePreferences();
        $tree = $this->tree($prefs, 'Old', 'Old/Child', 'Other');
        $tree->expand(NodeId::mailbox('a', 'Old'));

        $newId = $tree->rename(NodeId::mailbox('a', 'Old'), 'Other/New');

        $this->assertSame(NodeId::mailbox('a', 'Other/New'), $newId);
        $this->assertFalse($tree->has(NodeId::mailbox('a', 'Old')));
        $this->assertFalse($tree->has(NodeId::mailbox('a', 'Old/Child')));
        $child = $tree->get(NodeId::mailbox('a', 'Other/New/Child'));
        $this->assertSame($newId, $child->parentId);
        $this->assertSame('New', $tree->get($newId)->label);
        $this->assertSame(NodeId::mailbox('a', 'Other'), $tree->get($newId)->parentId);
        $this->assertTrue($tree->isOpen($newId));
        $this->assertFalse($prefs->isExpanded(NodeId::mailbox('a', 'Old')));
    }

    public function testRenameCreatesMissingAncestorsAndPrunesOldOnes(): void
    {
        $tree = $this->tree(null, 'A/B');

        $tree->rename(NodeId::mailbox('a', 'A/B'), 'X/Y');

        $this->assertFalse($tree->has(NodeId::mailbox('a', 'A')));
        $this->assertFalse($tree->get(NodeId::mailbox('a', 'X'))->selectable);
        $this->assertTrue($tree->get(NodeId::mailbox('a', 'X/Y'))->selectable);
    }

    public function testRenameRejectsInboxAndExistingTarget(): void
    {
        $tree = $this->tree(null, 'INBOX', 'A', 'B');

        try {
            $tree->rename(NodeId::mailbox('a', 'INBOX'), 'Z');
            $this->fail('INBOX rename must be rejected');
        } catch (LogicException) {
        }
        $this->expectException(RuntimeException::class);
        $tree->rename(NodeId::mailbox('a', 'A'), 'B');
    }

    public function testChangeTrackingReportsAddedAndDeleted(): void
    {
        $tree = $this->tree(null, 'A');
        $tree->pullChanges();

        $tree->addEntries('a', [$this->entry('B')]);
        $tree->delete(NodeId::mailbox('a', 'A'));
        $changes = $tree->pullChanges();

        $this->assertSame([NodeId::mailbox('a', 'B')], $changes->added);
        $this->assertSame([NodeId::mailbox('a', 'A')], $changes->deleted);
        $this->assertTrue($tree->pullChanges()->isEmpty());
    }

    public function testArrayRoundTripPreservesTree(): void
    {
        $prefs = new InMemoryTreePreferences();
        $tree = $this->tree($prefs, 'INBOX', 'A/B');
        $tree->setAccountError('a', 'boom');

        $copy = Tree::fromArray(unserialize(serialize($tree->toArray())), $prefs);

        $this->assertSame($this->mailboxes($tree), $this->mailboxes($copy));
        $this->assertSame(['a' => 'boom'], $copy->accountErrors());
        $this->assertSame(
            array_keys(iterator_to_array($tree)),
            array_keys(iterator_to_array($copy))
        );
    }

    public function testRemoveAccountDropsItsSubtree(): void
    {
        $tree = $this->tree(null, 'A/B');

        $tree->removeAccount('a');

        $this->assertCount(0, $tree);
        $this->assertSame([], $tree->accountIds());
    }
}

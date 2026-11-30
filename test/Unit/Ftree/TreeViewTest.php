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

use Horde\Imp\Ftree\InMemoryTreePreferences;
use Horde\Imp\Ftree\Node;
use Horde\Imp\Ftree\NodeId;
use Horde\Imp\Ftree\Tree;
use Horde\Imp\Ftree\TreeView;
use Horde\Imp\Mailbox\Folder\FolderEntry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TreeView::class)]
class TreeViewTest extends TestCase
{
    private InMemoryTreePreferences $prefs;

    private function tree(): Tree
    {
        $this->prefs = new InMemoryTreePreferences();
        $tree = new Tree($this->prefs);
        foreach (['a' => 'One', 'b' => 'Two'] as $id => $label) {
            $tree->addAccount($id, $label);
        }
        $tree->addEntries('a', [
            new FolderEntry(['INBOX'], '/', subscribed: true),
            new FolderEntry(['Work', 'Plans'], '/', subscribed: true),
            new FolderEntry(['Work', 'Old'], '/', subscribed: false),
            new FolderEntry(['Skip'], '/', subscribed: false),
        ]);
        $tree->addEntries('b', [new FolderEntry(['INBOX'], '/', subscribed: true)]);

        return $tree;
    }

    /** @return list<string> */
    private function labels(TreeView $view): array
    {
        return array_map(fn(Node $n): string => $n->label, $view->toList());
    }

    public function testDefaultViewListsEverythingSubscribedIncludingAccounts(): void
    {
        $this->assertSame(
            ['One', 'INBOX', 'Work', 'Plans', 'Two', 'INBOX'],
            $this->labels(TreeView::of($this->tree()))
        );
    }

    public function testIncludeUnsubscribed(): void
    {
        $this->assertSame(
            ['INBOX', 'Skip', 'Work', 'Old', 'Plans'],
            $this->labels(TreeView::of($this->tree())->below('a')->includeUnsubscribed())
        );
    }

    public function testOnlyOpenPrunesClosedBranches(): void
    {
        $tree = $this->tree();
        $view = TreeView::of($tree)->onlyOpen()->withoutAccounts();
        $this->assertSame(['INBOX', 'Work', 'INBOX'], $this->labels($view));

        $tree->expand(NodeId::mailbox('a', 'Work'));
        $this->assertSame(['INBOX', 'Work', 'Plans', 'INBOX'], $this->labels($view));
    }

    public function testWithoutChildrenAndBelow(): void
    {
        $tree = $this->tree();

        $this->assertSame(['One', 'Two'], $this->labels(TreeView::of($tree)->withoutChildren()->where(
            fn(Node $n): bool => $n->parentId === null
        )));
        $this->assertSame(
            ['Plans'],
            $this->labels(TreeView::of($tree)->below(NodeId::mailbox('a', 'Work')))
        );
    }

    public function testWithoutContainersDropsPlaceholdersButKeepsTheirChildren(): void
    {
        $this->assertSame(
            ['INBOX', 'Plans', 'INBOX'],
            $this->labels(TreeView::of($this->tree())->withoutContainers())
        );
    }

    public function testOnlyPolledExcludingAndWhere(): void
    {
        $tree = $this->tree();
        $tree->setPolled(NodeId::mailbox('a', 'Work/Plans'), true);
        $view = TreeView::of($tree)->onlyPolled();

        $this->assertSame(['INBOX', 'Plans', 'INBOX'], $this->labels($view));
        $this->assertSame(
            ['Plans', 'INBOX'],
            $this->labels($view->excluding([NodeId::mailbox('a', 'INBOX')]))
        );
        $this->assertSame(['Plans'], $this->labels($view->where(fn(Node $n): bool => $n->label === 'Plans')));
    }

    public function testViewsAreImmutable(): void
    {
        $base = TreeView::of($this->tree());
        $base->withoutContainers()->onlyOpen();

        $this->assertCount(6, $base->toList());
    }
}

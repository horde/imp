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

use Horde\Imp\Ftree\CliRenderer;
use Horde\Imp\Ftree\InMemoryTreePreferences;
use Horde\Imp\Ftree\NodeId;
use Horde\Imp\Ftree\Tree;
use Horde\Imp\Ftree\VirtualFolderRows;
use Horde\Imp\Mailbox\Folder\FolderEntry;
use Horde\Imp\Search\BuiltinVirtualFolders;
use Horde\Imp\Search\MailboxScope;
use Horde\Imp\Search\VirtualFolder;
use Horde\Imp\Search\VirtualFolderResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(VirtualFolder::class)]
#[CoversClass(BuiltinVirtualFolders::class)]
#[CoversClass(VirtualFolderResolver::class)]
#[CoversClass(VirtualFolderRows::class)]
class VirtualFolderTest extends TestCase
{
    private function tree(): Tree
    {
        $tree = new Tree(new InMemoryTreePreferences());
        $tree->addAccount('a', 'Main');
        $tree->addAccount('b', 'Other');
        $entries = fn(array $names) => array_map(
            fn(string $m) => new FolderEntry(explode('/', $m), '/', subscribed: true),
            $names
        );
        $tree->addEntries('a', $entries(['INBOX', 'Work/Plans']));
        $tree->addEntries('b', $entries(['INBOX']));
        $tree->setPolled(NodeId::mailbox('a', 'INBOX'), true);
        $tree->setPolled(NodeId::mailbox('b', 'INBOX'), true);

        return $tree;
    }

    public function testVirtualInboxSearchesPolledMailboxesForUnreadUndeleted(): void
    {
        $inbox = BuiltinVirtualFolders::inbox();

        $this->assertFalse($inbox->editable);
        $this->assertSame(
            [NodeId::mailbox('a', 'INBOX'), NodeId::mailbox('b', 'INBOX')],
            (new VirtualFolderResolver())->mailboxes($inbox, $this->tree())
        );
        $atoms = array_map(
            static fn($c) => $c->rawBytes(),
            $inbox->toQuery()->build()['criteria']
        );
        $this->assertSame(['UNSEEN', 'UNDELETED'], $atoms);
    }

    public function testVirtualTrashSearchesEverySelectableMailboxButNoPlaceholders(): void
    {
        $ids = (new VirtualFolderResolver())->mailboxes(BuiltinVirtualFolders::trash(), $this->tree());

        $this->assertContains(NodeId::mailbox('a', 'Work/Plans'), $ids);
        $this->assertNotContains(NodeId::mailbox('a', 'Work'), $ids);
        $this->assertNotContains('a', $ids);
        $this->assertCount(3, $ids);
    }

    public function testExplicitScopeDropsUnknownAndUnselectableNodes(): void
    {
        $folder = new VirtualFolder('v1', 'Mine', MailboxScope::Explicit, mailboxes: [
            NodeId::mailbox('a', 'Work/Plans'),
            NodeId::mailbox('a', 'Work'),
            NodeId::mailbox('a', 'Gone'),
        ]);

        $this->assertSame([NodeId::mailbox('a', 'Work/Plans')], (new VirtualFolderResolver())->mailboxes($folder, $this->tree()));
    }

    public function testRowsSkipDisabledAndRenderInCli(): void
    {
        $rows = VirtualFolderRows::build(
            [BuiltinVirtualFolders::inbox(), BuiltinVirtualFolders::trash(enabled: false)],
            fn(VirtualFolder $f): ?int => 4
        );

        $this->assertCount(1, $rows);
        $this->assertSame("Virtual Inbox (4)\n", (new CliRenderer())->render($rows));
    }
}

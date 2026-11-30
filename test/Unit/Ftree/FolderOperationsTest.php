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

use Horde\Imp\Ftree\FolderOperations;
use Horde\Imp\Ftree\InMemoryTreePreferences;
use Horde\Imp\Ftree\NodeId;
use Horde\Imp\Ftree\Operation\CreateFolder;
use Horde\Imp\Ftree\Operation\DeleteFolder;
use Horde\Imp\Ftree\Operation\RenameFolder;
use Horde\Imp\Ftree\Operation\SetSubscription;
use Horde\Imp\Ftree\Tree;
use Horde\Imp\Mailbox\Folder\FolderEntry;
use Horde\Imp\Mailbox\Folder\FolderListMode;
use Horde\Imp\Mailbox\Folder\FolderOperationException;
use Horde\Imp\Mailbox\Folder\Folders;
use Horde\Imp\Mailbox\Folder\Pop3Folders;
use Horde\Imp\Mailbox\Folder\SpecialFolders;
use Horde\Imp\Mailbox\MailboxAccount;
use Horde\Imp\Mailbox\MailboxAccountManager;
use Horde\Imp\Mailbox\MailboxCapability;
use Horde\Imp\Mailbox\MailboxConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(FolderOperations::class)]
#[CoversClass(Pop3Folders::class)]
class FolderOperationsTest extends TestCase
{
    /** @var list<string> */
    private array $log = [];

    private bool $refuse = false;

    private function folders(): Folders
    {
        $test = $this;

        return new class ($test) implements Folders {
            public function __construct(private FolderOperationsTest $test) {}

            public function list(FolderListMode $mode): array
            {
                return [new FolderEntry(['Archive', '2026'], '.', 'INBOX.', subscribed: true)];
            }

            public function create(string $mailbox): void
            {
                $this->test->record('create ' . $mailbox);
            }

            public function rename(string $mailbox, string $newMailbox): void
            {
                $this->test->record("rename $mailbox $newMailbox");
            }

            public function delete(string $mailbox): void
            {
                $this->test->record('delete ' . $mailbox);
            }

            public function subscribe(string $mailbox, bool $subscribe = true): void
            {
                $this->test->record(($subscribe ? 'sub ' : 'unsub ') . $mailbox);
            }
        };
    }

    public function record(string $line): void
    {
        if ($this->refuse) {
            throw new FolderOperationException('refused');
        }
        $this->log[] = $line;
    }

    /** @param list<MailboxCapability> $caps */
    private function ops(array $caps = [MailboxCapability::FolderManagement]): FolderOperations
    {
        $account = $this->createStub(MailboxAccount::class);
        $account->method('getCapabilities')->willReturn($caps);
        $connection = $this->createStub(MailboxConnection::class);
        $connection->method('getFolders')->willReturn($this->folders());
        $manager = $this->createStub(MailboxAccountManager::class);
        $manager->method('getAccount')->willReturn($account);
        $manager->method('getConnection')->willReturn($connection);

        return new FolderOperations($manager);
    }

    private function tree(): Tree
    {
        $tree = new Tree(new InMemoryTreePreferences());
        $tree->addAccount('a', 'Main');
        $tree->addEntries('a', array_map(
            fn(string $m) => new FolderEntry(explode('.', $m), '.', subscribed: true),
            ['INBOX', 'Drafts', 'Work', 'Work.Plans', 'Work.Plans.Q1']
        ));

        return $tree;
    }

    public function testCreateAddsServerReportedNodeAfterTheServerAccepted(): void
    {
        $tree = $this->tree();

        $id = $this->ops()->create($tree, 'a', 'INBOX.Archive.2026');

        $this->assertSame(['create INBOX.Archive.2026', 'sub INBOX.Archive.2026'], $this->log);
        $this->assertSame(NodeId::mailbox('a', 'INBOX.Archive.2026'), $id);
        $this->assertSame('2026', $tree->get($id)?->label);
        $this->assertTrue($tree->has(NodeId::mailbox('a', 'INBOX.Archive')));
    }

    public function testServerRefusalLeavesTheTreeUntouched(): void
    {
        $tree = $this->tree();
        $this->refuse = true;

        try {
            $this->ops()->delete($tree, NodeId::mailbox('a', 'Work.Plans.Q1'));
            $this->fail('expected refusal');
        } catch (FolderOperationException) {
        }

        $this->assertTrue($tree->has(NodeId::mailbox('a', 'Work.Plans.Q1')));
    }

    public function testRenameMovesSubtreeInTree(): void
    {
        $tree = $this->tree();

        $new = $this->ops()->rename($tree, NodeId::mailbox('a', 'Work.Plans'), 'Work.Roadmap');

        $this->assertSame(['rename Work.Plans Work.Roadmap'], $this->log);
        $this->assertSame(NodeId::mailbox('a', 'Work.Roadmap'), $new);
        $this->assertTrue($tree->has(NodeId::mailbox('a', 'Work.Roadmap.Q1')));
        $this->assertFalse($tree->has(NodeId::mailbox('a', 'Work.Plans')));
    }

    public function testRecursiveDeleteGoesDeepestFirst(): void
    {
        $tree = $this->tree();

        $this->ops()->delete($tree, NodeId::mailbox('a', 'Work'), true);

        $this->assertSame(['delete Work.Plans.Q1', 'delete Work.Plans', 'delete Work'], $this->log);
        $this->assertFalse($tree->has(NodeId::mailbox('a', 'Work')));
    }

    public function testGuardsRefuseWithoutContactingTheServer(): void
    {
        $tree = $this->tree();
        $special = new SpecialFolders(['drafts' => ['Drafts']]);
        $cases = [
            'inbox' => fn() => $this->ops()->delete($tree, NodeId::mailbox('a', 'INBOX')),
            'special' => fn() => $this->ops()->rename($tree, NodeId::mailbox('a', 'Drafts'), 'X', $special),
            'special child' => fn() => $this->ops()->delete($tree, NodeId::mailbox('a', 'Work'), true, new SpecialFolders(['trash' => ['Work.Plans']])),
            'account' => fn() => $this->ops()->delete($tree, 'a'),
            'placeholder' => fn() => $this->ops()->setSubscribed($tree, 'missing', true),
            'readonly' => fn() => $this->ops([MailboxCapability::FolderManagement, MailboxCapability::ReadOnly])->create($tree, 'a', 'New'),
            'no management' => fn() => $this->ops([])->create($tree, 'a', 'New'),
            'exists' => fn() => $this->ops()->create($tree, 'a', 'Work'),
            'rename onto existing' => fn() => $this->ops()->rename($tree, NodeId::mailbox('a', 'Work.Plans'), 'Drafts'),
        ];
        foreach ($cases as $name => $case) {
            try {
                $case();
                $this->fail("$name should be refused");
            } catch (FolderOperationException) {
            }
        }

        $this->assertSame([], $this->log);
    }

    public function testSubscribeUpdatesTree(): void
    {
        $tree = $this->tree();
        $id = NodeId::mailbox('a', 'Work');

        $this->ops()->setSubscribed($tree, $id, false);

        $this->assertSame(['unsub Work'], $this->log);
        $this->assertFalse($tree->get($id)?->subscribed);
    }

    public function testPop3HasNothingToManage(): void
    {
        $this->expectException(FolderOperationException::class);

        (new Pop3Folders())->create('X');
    }

    public function testCheckIsADryRun(): void
    {
        $tree = $this->tree();
        $ops = $this->ops();

        $ops->check(new RenameFolder(NodeId::mailbox('a', 'Work'), 'Job'), $tree);
        $this->assertSame([], $this->log);
        $this->assertTrue($tree->has(NodeId::mailbox('a', 'Work')));

        $this->expectException(FolderOperationException::class);
        $ops->check(new DeleteFolder(NodeId::mailbox('a', 'INBOX')), $tree);
    }

    public function testOperationsAreValuesThatReportTheirAccountAndResult(): void
    {
        $tree = $this->tree();
        $rename = new RenameFolder(NodeId::mailbox('a', 'Work'), 'Job');

        $this->assertSame('a', $rename->accountId($tree));
        $this->assertSame('a', (new CreateFolder('a', 'X'))->accountId($tree));
        $this->assertSame(NodeId::mailbox('a', 'Job'), $this->ops()->execute($rename, $tree)->nodeId);
        $this->assertNull($this->ops()->execute(new SetSubscription(NodeId::mailbox('a', 'Drafts'), false), $tree)->nodeId);
    }

    public function testExecuteAllStopsAtFirstFailureAndSaysHowFarItGot(): void
    {
        $tree = $this->tree();

        try {
            $this->ops()->executeAll([
                new SetSubscription(NodeId::mailbox('a', 'Drafts'), false),
                new DeleteFolder(NodeId::mailbox('a', 'INBOX')),
                new SetSubscription(NodeId::mailbox('a', 'Work'), false),
            ], $tree);
            $this->fail('expected failure');
        } catch (FolderOperationException $e) {
            $this->assertStringContainsString('Operation 2 failed after 1 succeeded', $e->getMessage());
        }

        $this->assertSame(['unsub Drafts'], $this->log);
        $this->assertTrue($tree->get(NodeId::mailbox('a', 'Work'))?->subscribed);
    }
}

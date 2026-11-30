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
use Horde\Imp\Ftree\NodeId;
use Horde\Imp\Ftree\TreeFactory;
use Horde\Imp\Mailbox\Folder\FolderEntry;
use Horde\Imp\Mailbox\Folder\FolderListMode;
use Horde\Imp\Mailbox\Folder\Folders;
use Horde\Imp\Mailbox\MailboxAccount;
use Horde\Imp\Mailbox\MailboxAccountManager;
use Horde\Imp\Mailbox\MailboxConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(TreeFactory::class)]
class TreeFactoryTest extends TestCase
{
    private function account(string $id): MailboxAccount
    {
        $account = $this->createStub(MailboxAccount::class);
        $account->method('getId')->willReturn($id);
        $account->method('getLabel')->willReturn(strtoupper($id));

        return $account;
    }

    /** @param array<string, Folders> $folders */
    private function factory(array $folders, InMemoryTreePreferences $prefs): TreeFactory
    {
        $accounts = [];
        $connections = [];
        foreach ($folders as $id => $source) {
            $accounts[$id] = $this->account($id);
            $connection = $this->createStub(MailboxConnection::class);
            $connection->method('getFolders')->willReturn($source);
            $connections[$id] = $connection;
        }
        $manager = $this->createStub(MailboxAccountManager::class);
        $manager->method('getAccounts')->willReturn(array_values($accounts));
        $manager->method('getConnection')->willReturnCallback(
            fn(MailboxAccount $account): MailboxConnection => $connections[$account->getId()]
        );

        return new TreeFactory($manager, $prefs);
    }

    private function source(?array $entries, ?array &$modes = null): Folders
    {
        return new class ($entries, $modes) implements Folders {
            public function __construct(private ?array $entries, private ?array &$modes) {}

            public function list(FolderListMode $mode): array
            {
                $this->modes[] = $mode;
                if ($this->entries === null) {
                    throw new RuntimeException('down');
                }

                return $this->entries;
            }

            public function create(string $mailbox): void {}

            public function rename(string $mailbox, string $newMailbox): void {}

            public function delete(string $mailbox): void {}

            public function subscribe(string $mailbox, bool $subscribe = true): void {}
        };
    }

    public function testMainAndAdditionalAccountsAreTreatedAlike(): void
    {
        $inbox = new FolderEntry(['INBOX'], '/', subscribed: true);
        $factory = $this->factory(['main' => $this->source([$inbox]), 'extra' => $this->source([$inbox])], new InMemoryTreePreferences());

        $tree = $factory->create();

        $this->assertSame(['main', 'extra'], $tree->accountIds());
        $this->assertTrue($tree->has(NodeId::mailbox('main', 'INBOX')));
        $this->assertTrue($tree->has(NodeId::mailbox('extra', 'INBOX')));
    }

    public function testFailingAccountIsIsolated(): void
    {
        $ok = new FolderEntry(['INBOX'], '/', subscribed: true);
        $factory = $this->factory(['bad' => $this->source(null), 'good' => $this->source([$ok])], new InMemoryTreePreferences());

        $tree = $factory->create();

        $this->assertSame(['bad' => 'down'], $tree->accountErrors());
        $this->assertTrue($tree->has(NodeId::mailbox('good', 'INBOX')));
        $this->assertTrue($tree->has('bad'));
    }

    public function testListModeFollowsPreferencesAndUnsubscribedCanBeLoadedLater(): void
    {
        $modes = [];
        $factory = $this->factory(['a' => $this->source([], $modes)], new InMemoryTreePreferences());
        $tree = $factory->create();
        $factory->loadUnsubscribed($tree, 'a');

        $this->assertSame([FolderListMode::Subscribed, FolderListMode::Unsubscribed], $modes);

        $modes = [];
        $this->factory(['a' => $this->source([], $modes)], new InMemoryTreePreferences(subscriptions: false))->create();
        $this->assertSame([FolderListMode::All], $modes);
    }
}

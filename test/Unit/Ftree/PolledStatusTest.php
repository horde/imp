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
use Horde\Imp\Ftree\PolledStatus;
use Horde\Imp\Ftree\Tree;
use Horde\Imp\Mailbox\Folder\FolderEntry;
use Horde\Imp\Mailbox\MailboxAccount;
use Horde\Imp\Mailbox\MailboxAccountManager;
use Horde\Imp\Mailbox\MailboxConnection;
use Horde\Imp\Mailbox\MailboxStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(PolledStatus::class)]
#[CoversClass(MailboxStatus::class)]
class PolledStatusTest extends TestCase
{
    public function testFromProtocolMapsKeysAndToleratesMissingOnes(): void
    {
        $status = MailboxStatus::fromProtocol((object) ['messages' => 5, 'unseen' => '2', 'uidnext' => 9, 'uidvalidity' => 77]);

        $this->assertSame(5, $status->messages);
        $this->assertSame(2, $status->unseen);
        $this->assertNull($status->recent);
        $this->assertSame(77, $status->uidValidity);
    }

    public function testFetchesPolledMailboxesAndSurvivesFailures(): void
    {
        $tree = new Tree(new InMemoryTreePreferences());
        foreach (['a', 'b', 'c'] as $id) {
            $tree->addAccount($id, strtoupper($id));
            $tree->addEntries($id, [
                new FolderEntry(['INBOX'], '/', subscribed: true),
                new FolderEntry(['Other'], '/', subscribed: true),
            ]);
            $tree->setPolled(NodeId::mailbox($id, 'INBOX'), true);
        }
        $tree->setPolled(NodeId::mailbox('a', 'Other'), true);
        $tree->setPolled(NodeId::mailbox('a', 'Other'), false);

        $asked = [];
        $connections = [
            'a' => $this->connection(fn(string $m) => new MailboxStatus(unseen: 4), $asked, 'a'),
            'b' => $this->connection(fn(string $m) => throw new RuntimeException('down'), $asked, 'b'),
        ];
        $manager = $this->createStub(MailboxAccountManager::class);
        $manager->method('getAccount')->willReturnCallback(function (string $id): MailboxAccount {
            $account = $this->createStub(MailboxAccount::class);
            $account->method('getId')->willReturn($id);

            return $account;
        });
        $manager->method('getConnection')->willReturnCallback(
            fn(MailboxAccount $a) => $connections[$a->getId()] ?? throw new RuntimeException('no server')
        );

        $statuses = (new PolledStatus($manager))->fetch($tree);

        $this->assertSame([NodeId::mailbox('a', 'INBOX')], array_keys($statuses));
        $this->assertSame(['a:INBOX', 'b:INBOX'], $asked);
        $node = $tree->get(NodeId::mailbox('a', 'INBOX'));
        $this->assertSame(4, PolledStatus::unseen($statuses)($node));
        $this->assertNull(PolledStatus::unseen($statuses)($tree->get(NodeId::mailbox('c', 'INBOX'))));
    }

    private function connection(callable $answer, array &$asked, string $id): MailboxConnection
    {
        $connection = $this->createStub(MailboxConnection::class);
        $connection->method('getStatus')->willReturnCallback(
            function (string $mailbox) use ($answer, &$asked, $id) {
                $asked[] = $id . ':' . $mailbox;

                return $answer($mailbox);
            }
        );

        return $connection;
    }
}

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

use DateTimeImmutable;
use Horde\Imap\Client\ImapIdSet;
use Horde\Imap\Client\ImapProtocol;
use Horde\Imap\Client\ImapSearchResult;
use Horde\Imap\Client\MessageMetadata;
use Horde\Imap\Client\SortCriteria;
use Horde\Imp\Ftree\InMemoryTreePreferences;
use Horde\Imp\Ftree\NodeId;
use Horde\Imp\Ftree\Tree;
use Horde\Imp\Ftree\TreeQueries;
use Horde\Imp\Mailbox\ImapConnection;
use Horde\Imp\Mailbox\Folder\FolderEntry;
use Horde\Imp\Mailbox\MailboxAccount;
use Horde\Imp\Mailbox\MailboxAccountManager;
use Horde\Imp\Mailbox\MailboxConnection;
use Horde\Imp\Mailbox\Query\MailboxQuery;
use Horde\Imp\Mailbox\Query\MailboxQueryRunner;
use Horde\Imp\Mailbox\Query\MailboxTarget;
use Horde\Imp\Mailbox\Query\MessageRef;
use Horde\Imp\Mailbox\Query\MessageSort;
use Horde\Imp\Mailbox\Query\QueryNotSupported;
use Horde\Imp\Mailbox\Query\QueryResult;
use Horde\Imp\Search\BuiltinVirtualFolders;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(MailboxQuery::class)]
#[CoversClass(MailboxQueryRunner::class)]
#[CoversClass(QueryResult::class)]
#[CoversClass(TreeQueries::class)]
#[CoversClass(MessageSort::class)]
class MailboxQueryTest extends TestCase
{
    /**
     * @param array<string, list<int>>                    $uids     Match per mailbox, in server order.
     * @param array<string, array<int, array{int, int}>>  $metadata [date, size] by mailbox and UID.
     */
    private function runner(array $uids, array $metadata = [], array &$calls = [], ?string $failing = null): MailboxQueryRunner
    {
        $manager = $this->createStub(MailboxAccountManager::class);
        $manager->method('getAccount')->willReturnCallback(function (string $id): MailboxAccount {
            $account = $this->createStub(MailboxAccount::class);
            $account->method('getId')->willReturn($id);

            return $account;
        });
        $manager->method('getConnection')->willReturnCallback(function (MailboxAccount $account) use ($uids, $metadata, &$calls, $failing): MailboxConnection {
            if ($account->getId() === 'pop') {
                return $this->createStub(MailboxConnection::class);
            }
            $client = $this->createStub(ImapProtocol::class);
            $client->method('openMailbox')->willReturnCallback(function (string $mailbox) use (&$calls, $failing): void {
                $calls[] = 'open ' . $mailbox;
                if ($mailbox === $failing) {
                    throw new RuntimeException('no such mailbox');
                }
            });
            $client->method('search')->willReturnCallback(function (string $mailbox, object $query, array $options) use ($uids, &$calls): ImapSearchResult {
                $calls[] = 'search ' . $mailbox . (isset($options['sort']) ? ' sorted' : '');

                return new ImapSearchResult(new ImapIdSet($uids[$mailbox] ?? []));
            });
            $client->method('fetch')->willReturnCallback(function (string $mailbox) use ($metadata) {
                foreach ($metadata[$mailbox] ?? [] as $uid => [$date, $size]) {
                    $message = $this->createStub(MessageMetadata::class);
                    $message->method('getUid')->willReturn($uid);
                    $message->method('getImapDate')->willReturn(new DateTimeImmutable('@' . $date));
                    $message->method('getSize')->willReturn($size);
                    yield $uid => $message;
                }
            });
            $connection = $this->createStub(ImapConnection::class);
            $connection->method('getClient')->willReturn($client);

            return $connection;
        });

        return new MailboxQueryRunner($manager);
    }

    private function uids(QueryResult $result): array
    {
        return array_map(fn(MessageRef $r) => $r->accountId . '/' . $r->mailbox . '#' . $r->uid, $result->messages);
    }

    public function testSingleMailboxIsSortedByTheServerAndPaged(): void
    {
        $calls = [];
        $runner = $this->runner(['INBOX' => [9, 8, 7, 6, 5]], calls: $calls);
        $query = (new MailboxQuery([new MailboxTarget('a', 'INBOX')]))->page(1, 2);

        $result = $runner->run($query);

        $this->assertSame(['open INBOX', 'search INBOX sorted'], $calls);
        $this->assertSame(['a/INBOX#8', 'a/INBOX#7'], $this->uids($result));
        $this->assertSame(5, $result->total);
        $this->assertTrue($result->hasMore());
        $this->assertTrue($result->isComplete());
        $this->assertFalse($runner->run($query->page(3, 10))->hasMore());
    }

    public function testSeveralMailboxesAreMergedByArrivalNewestFirst(): void
    {
        $runner = $this->runner(
            ['INBOX' => [1, 2], 'Work' => [1]],
            ['INBOX' => [1 => [100, 10], 2 => [300, 10]], 'Work' => [1 => [200, 10]]]
        );
        $targets = [new MailboxTarget('a', 'INBOX'), new MailboxTarget('b', 'Work')];

        $newest = $runner->run(new MailboxQuery($targets));
        $oldest = $runner->run(new MailboxQuery($targets, sort: new MessageSort(SortCriteria::Arrival, false)));

        $this->assertSame(['a/INBOX#2', 'b/Work#1', 'a/INBOX#1'], $this->uids($newest));
        $this->assertSame(['a/INBOX#1', 'b/Work#1', 'a/INBOX#2'], $this->uids($oldest));
    }

    public function testMergeBySizeBreaksTiesDeterministically(): void
    {
        $runner = $this->runner(['INBOX' => [1], 'Work' => [1]], ['INBOX' => [1 => [1, 5]], 'Work' => [1 => [1, 5]]]);

        $result = $runner->run(new MailboxQuery(
            [new MailboxTarget('b', 'Work'), new MailboxTarget('a', 'INBOX')],
            sort: new MessageSort(SortCriteria::Size, false)
        ));

        $this->assertSame(['a/INBOX#1', 'b/Work#1'], $this->uids($result));
    }

    public function testUnmergeableOrderIsRefusedBeforeAnyServerIsAsked(): void
    {
        $calls = [];
        $runner = $this->runner([], calls: $calls);

        try {
            $runner->run(new MailboxQuery(
                [new MailboxTarget('a', 'INBOX'), new MailboxTarget('a', 'Work')],
                sort: new MessageSort(SortCriteria::Subject)
            ));
            $this->fail('expected refusal');
        } catch (QueryNotSupported) {
        }

        $this->assertSame([], $calls);
    }

    public function testAFailingMailboxIsReportedAndSkipped(): void
    {
        $runner = $this->runner(['INBOX' => [1]], ['INBOX' => [1 => [1, 1]]], failing: 'Gone');

        $result = $runner->run(new MailboxQuery([
            new MailboxTarget('a', 'INBOX'),
            new MailboxTarget('a', 'Gone'),
            new MailboxTarget('pop', 'INBOX'),
        ]));

        $this->assertSame(['a/INBOX#1'], $this->uids($result));
        $this->assertFalse($result->isComplete());
        $this->assertSame(['a' . "\0" . 'Gone', 'pop' . "\0" . 'INBOX'], array_keys($result->errors));
        $this->assertSame('Not an IMAP account', $result->errors["pop\0INBOX"]);
    }

    public function testQueryRejectsNonsense(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new MailboxQuery([]);
    }

    public function testQueriesFromTreeRows(): void
    {
        $tree = new Tree(new InMemoryTreePreferences());
        $tree->addAccount('a', 'Main');
        $tree->addEntries('a', array_map(
            fn(string $m) => new FolderEntry(explode('/', $m), '/', subscribed: true),
            ['INBOX', 'Work/Plans']
        ));
        $tree->setPolled(NodeId::mailbox('a', 'INBOX'), true);
        $queries = new TreeQueries();

        $one = $queries->forNode($tree, NodeId::mailbox('a', 'Work/Plans'));
        $virtual = $queries->forVirtualFolder($tree, BuiltinVirtualFolders::inbox());

        $this->assertEquals([new MailboxTarget('a', 'Work/Plans')], $one->targets);
        $this->assertEquals([new MailboxTarget('a', 'INBOX')], $virtual->targets);
        $this->assertNotNull($virtual->filter);

        $this->expectException(InvalidArgumentException::class);
        $queries->forNode($tree, NodeId::mailbox('a', 'Work'));
    }
}

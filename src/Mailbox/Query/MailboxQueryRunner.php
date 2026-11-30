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

namespace Horde\Imp\Mailbox\Query;

use Exception;
use Horde\Imap\Client\ImapFetchQuery;
use Horde\Imap\Client\ImapProtocol;
use Horde\Imap\Client\ImapSearchQuery;
use Horde\Imap\Client\OpenMode;
use Horde\Imap\Client\SearchResultType;
use Horde\Imp\Mailbox\ImapConnection;
use Horde\Imp\Mailbox\MailboxAccountManager;

/**
 * Answers a MailboxQuery through the accounts' connections.
 *
 * One mailbox: the server searches and sorts, in any order it supports.
 * Several mailboxes: each is searched, the cheap per-message metadata
 * (arrival date, size) of all matches is fetched and merged here, so only
 * MessageSort::mergeable() orders are accepted. A mailbox that fails is
 * reported in the result and left out; it does not fail the whole query.
 */
final readonly class MailboxQueryRunner
{
    public function __construct(private MailboxAccountManager $accounts) {}

    /**
     * @throws QueryNotSupported A multi-mailbox query in an order that cannot be merged.
     */
    public function run(MailboxQuery $query): QueryResult
    {
        $single = count($query->targets) === 1;
        if (!$single && !$query->sort->mergeable()) {
            throw new QueryNotSupported('Messages of several mailboxes can only be ordered by arrival or size');
        }

        $filter = $query->filter ?? (new ImapSearchQuery())->all();
        $errors = [];
        $rows = [];
        foreach ($query->targets as $target) {
            try {
                $rows[] = $single
                    ? $this->searchSorted($target, $filter, $query->sort)
                    : $this->searchWithMetadata($target, $filter);
            } catch (Exception $e) {
                $errors[$target->key()] = $e->getMessage();
            }
        }

        if ($single) {
            $all = $rows[0] ?? [];
        } else {
            $all = array_merge(...$rows);
            usort($all, $this->comparator($query->sort));
        }

        $refs = array_map(static fn(array $row): MessageRef => $row['ref'], $all);

        return new QueryResult(
            $query,
            count($refs),
            array_slice($refs, $query->offset, $query->limit),
            $errors
        );
    }

    /**
     * @return list<array{ref: MessageRef, date: int, size: int}>
     */
    private function searchSorted(MailboxTarget $target, ImapSearchQuery $filter, MessageSort $sort): array
    {
        $client = $this->open($target);
        $match = $client->search($target->mailbox, $filter, [
            'results' => [SearchResultType::Match],
            'sort' => $sort->toCriteria(),
        ])->match;

        $rows = [];
        foreach ($match->toArray() as $uid) {
            $rows[] = ['ref' => new MessageRef($target->accountId, $target->mailbox, $uid), 'date' => 0, 'size' => 0];
        }

        return $rows;
    }

    /**
     * @return list<array{ref: MessageRef, date: int, size: int}>
     */
    private function searchWithMetadata(MailboxTarget $target, ImapSearchQuery $filter): array
    {
        $client = $this->open($target);
        $match = $client->search($target->mailbox, $filter, ['results' => [SearchResultType::Match]])->match;
        if ($match->isEmpty()) {
            return [];
        }

        $rows = [];
        foreach ($client->fetch($target->mailbox, $match, (new ImapFetchQuery())->size()->imapDate()) as $message) {
            $rows[] = [
                'ref' => new MessageRef($target->accountId, $target->mailbox, $message->getUid()),
                'date' => $message->getImapDate()->getTimestamp(),
                'size' => $message->getSize(),
            ];
        }

        return $rows;
    }

    private function open(MailboxTarget $target): ImapProtocol
    {
        $connection = $this->accounts->getConnection($this->accounts->getAccount($target->accountId));
        if (!$connection instanceof ImapConnection) {
            throw new QueryNotSupported('Not an IMAP account');
        }
        $client = $connection->getClient();
        $client->openMailbox($target->mailbox, OpenMode::Readonly);

        return $client;
    }

    /**
     * Ties break by account, mailbox and UID so the order is stable.
     *
     * @return callable(array, array): int
     */
    private function comparator(MessageSort $sort): callable
    {
        $key = $sort->by === \Horde\Imap\Client\SortCriteria::Size ? 'size' : 'date';
        $direction = $sort->descending ? -1 : 1;

        return static fn(array $a, array $b): int => $direction * ($a[$key] <=> $b[$key])
            ?: [$a['ref']->accountId, $a['ref']->mailbox, $a['ref']->uid] <=> [$b['ref']->accountId, $b['ref']->mailbox, $b['ref']->uid];
    }
}

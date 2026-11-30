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
use Exception;
use Horde\Imp\Mailbox\MailboxAccountManager;
use Horde\Imp\Mailbox\MailboxStatus;

/**
 * Message counts of the polled mailboxes of a tree, across all accounts.
 *
 * Asks each account's connection once per polled mailbox. A mailbox or an
 * account that fails is left out, so one dead server never hides the counts
 * of the others. Nothing is cached; a caller that needs it can wrap this.
 */
final readonly class PolledStatus
{
    public function __construct(private MailboxAccountManager $accounts) {}

    /**
     * @return array<string, MailboxStatus> By node ID.
     */
    public function fetch(Tree $tree): array
    {
        $byAccount = [];
        foreach ($tree as $node) {
            if ($node->kind === NodeKind::Mailbox && $node->selectable && $node->mailbox !== null && $tree->isPolled($node->id)) {
                $byAccount[$node->accountId][$node->id] = $node->mailbox;
            }
        }

        $result = [];
        foreach ($byAccount as $accountId => $mailboxes) {
            try {
                $connection = $this->accounts->getConnection($this->accounts->getAccount((string) $accountId));
            } catch (Exception) {
                continue;
            }
            foreach ($mailboxes as $id => $mailbox) {
                try {
                    $result[$id] = $connection->getStatus($mailbox);
                } catch (Exception) {
                    // Unreadable now; the counts simply stay unknown.
                }
            }
        }

        return $result;
    }

    /**
     * An unseen-count lookup for TreeRows::build().
     *
     * @param array<string, MailboxStatus> $statuses From fetch().
     *
     * @return Closure(Node): ?int
     */
    public static function unseen(array $statuses): Closure
    {
        return static fn(Node $node): ?int => ($statuses[$node->id] ?? null)?->unseen;
    }
}

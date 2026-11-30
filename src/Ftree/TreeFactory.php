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

use Horde\Imp\Mailbox\Folder\FolderListMode;
use Horde\Imp\Mailbox\MailboxAccount;
use Horde\Imp\Mailbox\MailboxAccountManager;
use Exception;

/**
 * Builds a Tree from all accounts known to the account manager.
 *
 * All dependencies are injected; nothing is read from globals. A failing
 * account does not break the others: it shows up as an account root without
 * folders and an entry in Tree::accountErrors().
 */
final class TreeFactory
{
    public function __construct(
        private readonly MailboxAccountManager $accounts,
        private readonly TreePreferences $preferences,
    ) {}

    public function create(): Tree
    {
        $tree = new Tree($this->preferences);
        $mode = $this->initialMode();

        foreach ($this->accounts->getAccounts() as $account) {
            $tree->addAccount($account->getId(), $account->getLabel());
            $this->load($tree, $account, $mode);
        }
        $tree->pullChanges();

        return $tree;
    }

    /**
     * Add the unsubscribed folders of every account (or one account) to a
     * tree that was created without them.
     */
    public function loadUnsubscribed(Tree $tree, ?string $accountId = null): void
    {
        foreach ($this->accounts->getAccounts() as $account) {
            if ($accountId === null || $account->getId() === $accountId) {
                $this->load($tree, $account, FolderListMode::Unsubscribed);
            }
        }
    }

    private function initialMode(): FolderListMode
    {
        return (!$this->preferences->usesSubscriptions() || $this->preferences->showUnsubscribed())
            ? FolderListMode::All
            : FolderListMode::Subscribed;
    }

    private function load(Tree $tree, MailboxAccount $account, FolderListMode $mode): void
    {
        try {
            $entries = $this->accounts->getConnection($account)->getFolders()->list($mode);
        } catch (Exception $e) {
            $tree->setAccountError($account->getId(), $e->getMessage());

            return;
        }
        $tree->setAccountError($account->getId(), null);
        $tree->addEntries($account->getId(), $entries);
    }
}

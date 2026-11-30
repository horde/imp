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

use Horde\Imp\Ftree\Operation\CreateFolder;
use Horde\Imp\Ftree\Operation\DeleteFolder;
use Horde\Imp\Ftree\Operation\FolderOperation;
use Horde\Imp\Ftree\Operation\FolderOperationResult;
use Horde\Imp\Ftree\Operation\RenameFolder;
use Horde\Imp\Ftree\Operation\SetSubscription;
use Horde\Imp\Mailbox\Folder\FolderOperationException;
use Horde\Imp\Mailbox\Folder\Folders;
use Horde\Imp\Mailbox\Folder\SpecialFolders;
use Horde\Imp\Mailbox\MailboxAccountManager;
use Horde\Imp\Mailbox\MailboxCapability;
use Throwable;

/**
 * Runs FolderOperation values against the account they belong to.
 *
 * Before the server is contacted, the account must allow folder management
 * (MailboxCapability::FolderManagement, not ReadOnly) and the operation's own
 * check() must pass.
 */
final readonly class FolderOperations
{
    public function __construct(private MailboxAccountManager $accounts) {}

    /**
     * Would the operation be accepted? Contacts no server, changes nothing.
     *
     * @throws FolderOperationException
     */
    public function check(FolderOperation $operation, Tree $tree, ?SpecialFolders $special = null): void
    {
        $this->folders($operation->accountId($tree));
        $operation->check($tree, $special);
    }

    /**
     * @throws FolderOperationException
     */
    public function execute(FolderOperation $operation, Tree $tree, ?SpecialFolders $special = null): FolderOperationResult
    {
        $folders = $this->folders($operation->accountId($tree));
        $operation->check($tree, $special);

        return $operation->run($tree, $folders);
    }

    /**
     * Execute in order, stopping at the first failure. Operations that
     * already ran stay applied; the exception tells how many did.
     *
     * @param iterable<FolderOperation> $operations
     *
     * @return list<FolderOperationResult>
     * @throws FolderOperationException
     */
    public function executeAll(iterable $operations, Tree $tree, ?SpecialFolders $special = null): array
    {
        $results = [];
        foreach ($operations as $operation) {
            try {
                $results[] = $this->execute($operation, $tree, $special);
            } catch (Throwable $e) {
                throw new FolderOperationException(
                    sprintf('Operation %d failed after %d succeeded: %s', count($results) + 1, count($results), $e->getMessage()),
                    0,
                    $e
                );
            }
        }

        return $results;
    }

    /** @throws FolderOperationException */
    public function create(Tree $tree, string $accountId, string $mailbox): string
    {
        return (string) $this->execute(new CreateFolder($accountId, $mailbox), $tree)->nodeId;
    }

    /** @throws FolderOperationException */
    public function rename(Tree $tree, string $nodeId, string $newMailbox, ?SpecialFolders $special = null): string
    {
        return (string) $this->execute(new RenameFolder($nodeId, $newMailbox), $tree, $special)->nodeId;
    }

    /** @throws FolderOperationException */
    public function delete(Tree $tree, string $nodeId, bool $recursive = false, ?SpecialFolders $special = null): void
    {
        $this->execute(new DeleteFolder($nodeId, $recursive), $tree, $special);
    }

    /** @throws FolderOperationException */
    public function setSubscribed(Tree $tree, string $nodeId, bool $subscribed): void
    {
        $this->execute(new SetSubscription($nodeId, $subscribed), $tree);
    }

    private function folders(string $accountId): Folders
    {
        $account = $this->accounts->getAccount($accountId);
        $capabilities = $account->getCapabilities();
        if (!in_array(MailboxCapability::FolderManagement, $capabilities, true)
            || in_array(MailboxCapability::ReadOnly, $capabilities, true)) {
            throw new FolderOperationException('This account does not allow folder management');
        }

        return $this->accounts->getConnection($account)->getFolders();
    }
}

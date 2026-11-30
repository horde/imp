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

namespace Horde\Imp\Mailbox\UserAccount;

use Exception;
use Horde\Imp\Mailbox\ImpImapConnection;
use Horde\Imp\Mailbox\LiteralMailboxCredential;

/**
 * Logs in over IMP's IMAP connection and disconnects again.
 */
final class ImapConnectionTester implements ConnectionTester
{
    public function test(string $userId, UserMailboxAccount $account, StoredLogin $login): void
    {
        if ($account->getProtocol() !== 'imap') {
            throw new UserAccountException(sprintf(
                'Testing %s accounts is not supported yet.',
                $account->getProtocol()
            ));
        }

        $connection = new ImpImapConnection(
            $account,
            new LiteralMailboxCredential($account->getId(), $login->username, $login->password),
            $userId
        );
        try {
            $connection->getClient()->login();
        } catch (Exception $e) {
            throw new UserAccountException($e->getMessage(), 0, $e);
        } finally {
            try {
                $connection->disconnect();
            } catch (Exception) {
                // Nothing useful to report after a failed or finished test.
            }
        }
    }
}

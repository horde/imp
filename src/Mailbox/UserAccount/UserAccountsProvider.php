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

use Horde\Core\Session\SessionAccess;
use Horde\Imp\Mailbox\MailboxAccount;
use Horde\Imp\Mailbox\MailboxProvider;

/**
 * The configured mailboxes of the authenticated Horde user.
 *
 * Yields nothing when nobody is authenticated, so it is safe to register
 * for every request.
 */
final class UserAccountsProvider implements MailboxProvider
{
    public function __construct(
        private readonly UserMailboxAccountRepository $accounts,
        private readonly SessionAccess $session,
    ) {}

    public function getId(): string
    {
        return UserMailboxAccount::PROVIDER_ID;
    }

    public function getSupportedTypes(): array
    {
        return ['imap', 'pop3'];
    }

    /** After the site backends (10). */
    public function getPriority(): int
    {
        return 20;
    }

    /** @return list<MailboxAccount> */
    public function resolveAccounts(): array
    {
        $userId = $this->session->getAuthId();
        if ($userId === null || $userId === '') {
            return [];
        }

        return $this->accounts->list($userId);
    }
}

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

use Horde\Core\Service\CredentialStore;
use Horde\Imp\Mailbox\UserAccount\Legacy\LegacyRemoteAccountSource;
use Horde\Imp\Mailbox\UserAccount\Legacy\PrefsLegacyRemoteAccountSource;
use Horde\Core\Service\PrefsService;

/**
 * Binds the account interfaces to their implementations. Both collaborators
 * are autowired from Core.
 */
final class UserAccountFactory
{
    public function __construct(
        private readonly PrefsService $prefs,
        private readonly CredentialStore $credentials,
    ) {}

    public function repository(): UserMailboxAccountRepository
    {
        return new PrefsUserMailboxAccountRepository($this->prefs);
    }

    public function vault(): MailboxCredentialVault
    {
        return new CredentialStoreVault($this->credentials);
    }

    public function tester(): ConnectionTester
    {
        return new ImapConnectionTester();
    }

    public function legacySource(): LegacyRemoteAccountSource
    {
        return new PrefsLegacyRemoteAccountSource($this->prefs);
    }
}

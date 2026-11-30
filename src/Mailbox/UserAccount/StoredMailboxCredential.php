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

use Horde\Core\Auth\HasCredentialsState;
use Horde\Imp\Mailbox\MailboxCredential;
use Horde\Sasl\Credentials\Credentials;
use Horde\Sasl\Credentials\PasswordCredentials;
use Horde\Sasl\Credentials\PlainSecret;
use RuntimeException;

/**
 * The stored login of one user account. The vault is read only when the
 * credential is actually needed.
 */
final class StoredMailboxCredential implements MailboxCredential
{
    public function __construct(
        private readonly MailboxCredentialVault $vault,
        private readonly string $userId,
        private readonly UserMailboxAccount $account,
    ) {}

    public function getAccountId(): string
    {
        return $this->account->getId();
    }

    public function getState(): HasCredentialsState
    {
        return $this->stored() === null
            ? HasCredentialsState::NeverHad
            : HasCredentialsState::Present;
    }

    public function getSaslCredentials(): Credentials
    {
        $login = $this->stored();
        if ($login === null) {
            throw new RuntimeException(sprintf(
                'No stored login for account "%s".',
                $this->account->getLabel()
            ));
        }

        return new PasswordCredentials($login->username, new PlainSecret($login->password));
    }

    /** An imported account may have a username but no password yet. */
    private function stored(): ?StoredLogin
    {
        $login = $this->vault->get($this->userId, $this->account->getKey());

        return $login === null || $login->password === '' ? null : $login;
    }
}

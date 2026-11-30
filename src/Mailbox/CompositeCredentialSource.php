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

namespace Horde\Imp\Mailbox;

use Horde\Imp\Mailbox\UserAccount\MailboxCredentialVault;
use Horde\Imp\Mailbox\UserAccount\StoredMailboxCredential;
use Horde\Imp\Mailbox\UserAccount\UserMailboxAccount;
use InvalidArgumentException;

/**
 * Get the credential from the appropriate source based on the account type.
 *
 * User-configured accounts use their stored login.
 * Site backends use the session credential.
 *
 * TODO: Properly handle site accounts in credential-less sessions (i.e. OpenID Connect sessions)
 */
final class CompositeCredentialSource implements MailboxCredentialSource
{
    public function __construct(
        private readonly SessionCredentialSource $session,
        private readonly MailboxCredentialVault $vault,
    ) {}

    public function ownerUserId(): ?string
    {
        return $this->session->ownerUserId();
    }

    public function resolve(MailboxAccount $account): MailboxCredential
    {
        if ($account->getProviderId() !== UserMailboxAccount::PROVIDER_ID) {
            return $this->session->resolve($account);
        }
        $userId = $this->ownerUserId();
        if ($userId === null || !$account instanceof UserMailboxAccount) {
            throw new InvalidArgumentException(sprintf(
                'Cannot resolve a stored login for account "%s" without its owner.',
                $account->getId()
            ));
        }

        return new StoredMailboxCredential($this->vault, $userId, $account);
    }
}

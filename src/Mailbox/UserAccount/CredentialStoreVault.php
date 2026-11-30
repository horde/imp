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
use Horde\Core\Service\ServicePurpose;

/**
 * Vault on Core's CredentialStore: one structured credential per account,
 * identified by (user, provider "imp-mailbox", purpose "imap:<key>").
 */
final class CredentialStoreVault implements MailboxCredentialVault
{
    public const PROVIDER = 'imp-mailbox';

    public function __construct(private readonly CredentialStore $store) {}

    public function get(string $userId, string $accountKey): ?StoredLogin
    {
        $credential = $this->store->find($userId, self::PROVIDER, $this->purpose($accountKey));
        if ($credential === null) {
            return null;
        }
        $data = $credential->asStructured();
        if (!isset($data['username'], $data['password'])
            || !is_string($data['username']) || !is_string($data['password'])) {
            return null;
        }

        return new StoredLogin($data['username'], $data['password']);
    }

    public function put(string $userId, string $accountKey, StoredLogin $login): void
    {
        $purpose = $this->purpose($accountKey);
        $data = ['username' => $login->username, 'password' => $login->password];
        $existing = $this->store->find($userId, self::PROVIDER, $purpose);
        if ($existing === null) {
            $this->store->store($userId, self::PROVIDER, $purpose, $data);
        } else {
            $this->store->update($existing->credentialId(), $data);
        }
    }

    public function delete(string $userId, string $accountKey): void
    {
        $existing = $this->store->find($userId, self::PROVIDER, $this->purpose($accountKey));
        if ($existing !== null) {
            $this->store->delete($existing->credentialId());
        }
    }

    private function purpose(string $accountKey): ServicePurpose
    {
        return ServicePurpose::of('imap:' . $accountKey);
    }
}

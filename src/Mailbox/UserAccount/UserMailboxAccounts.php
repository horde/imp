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

/**
 * Manages the user-configured mailboxes of a user
 *
 * Connection data in the repository, logins in the vault.
 *
 * Every operation takes the owning user explicitly. Nothing is read from globals or the session.
 */
final class UserMailboxAccounts
{
    public function __construct(
        private readonly UserMailboxAccountRepository $accounts,
        private readonly MailboxCredentialVault $vault,
        private readonly ConnectionTester $tester,
    ) {}

    /**
     * @return list<array{account: UserMailboxAccount, username: ?string}>
     *   The username is null if no login is stored.
     */
    public function list(string $userId): array
    {
        $rows = [];
        foreach ($this->accounts->list($userId) as $account) {
            $rows[] = [
                'account' => $account,
                'username' => $this->vault->get($userId, $account->getKey())?->username,
            ];
        }

        return $rows;
    }

    public function add(
        string $userId,
        string $label,
        string $hostspec,
        ?int $port,
        string|false $secure,
        string $protocol,
        StoredLogin $login,
    ): UserMailboxAccount {
        $label = trim($label);
        if ($label === '' || $hostspec === '' || $login->username === '' || $login->password === '') {
            throw new UserAccountException('Name, host, username and password are required.');
        }
        if (!in_array($protocol, ['imap', 'pop3'], true)) {
            throw new UserAccountException('Protocol must be imap or pop3.');
        }
        if ($this->findByName($userId, $label) !== null) {
            throw new UserAccountException(sprintf('An account named "%s" already exists.', $label));
        }

        $account = new UserMailboxAccount(
            bin2hex(random_bytes(6)),
            $label,
            $protocol,
            $hostspec,
            $port,
            $secure
        );
        $this->vault->put($userId, $account->getKey(), $login);
        $this->accounts->save($userId, $account);

        return $account;
    }

    /**
     * Adds an account taken over from elsewhere. Unlike add(), the password
     * may be empty (to be set later) and a clashing label is made unique.
     */
    public function import(
        string $userId,
        string $label,
        string $hostspec,
        ?int $port,
        string|false $secure,
        string $protocol,
        StoredLogin $login,
    ): UserMailboxAccount {
        $base = trim($label) !== '' ? trim($label) : $hostspec;
        $label = $base;
        for ($n = 2; $this->findByName($userId, $label) !== null; $n++) {
            $label = $base . ' (' . $n . ')';
        }
        $account = new UserMailboxAccount(bin2hex(random_bytes(6)), $label, $protocol, $hostspec, $port, $secure);
        $this->vault->put($userId, $account->getKey(), $login);
        $this->accounts->save($userId, $account);

        return $account;
    }

    public function delete(string $userId, string $name): UserMailboxAccount
    {
        $account = $this->require($userId, $name);
        $this->vault->delete($userId, $account->getKey());
        $this->accounts->delete($userId, $account->getKey());

        return $account;
    }

    public function rename(string $userId, string $name, string $newLabel): UserMailboxAccount
    {
        $account = $this->require($userId, $name);
        $newLabel = trim($newLabel);
        if ($newLabel === '') {
            throw new UserAccountException('The new name must not be empty.');
        }
        $clash = $this->findByName($userId, $newLabel);
        if ($clash !== null && $clash->getKey() !== $account->getKey()) {
            throw new UserAccountException(sprintf('An account named "%s" already exists.', $newLabel));
        }
        $renamed = $account->withLabel($newLabel);
        $this->accounts->save($userId, $renamed);

        return $renamed;
    }

    public function setUsername(string $userId, string $name, string $username): void
    {
        if ($username === '') {
            throw new UserAccountException('The username must not be empty.');
        }
        $account = $this->require($userId, $name);
        $login = $this->requireLogin($userId, $account);
        $this->vault->put($userId, $account->getKey(), $login->withUsername($username));
    }

    public function setPassword(string $userId, string $name, string $password): void
    {
        if ($password === '') {
            throw new UserAccountException('The password must not be empty.');
        }
        $account = $this->require($userId, $name);
        $login = $this->requireLogin($userId, $account);
        $this->vault->put($userId, $account->getKey(), $login->withPassword($password));
    }

    /**
     * Logs in with the stored login, or with the given password instead of
     * the stored one. Throws UserAccountException with the reason on failure.
     */
    public function testConnect(string $userId, string $name, ?string $password = null): UserMailboxAccount
    {
        $account = $this->require($userId, $name);
        $login = $this->requireLogin($userId, $account);
        if ($password !== null) {
            $login = $login->withPassword($password);
        }
        $this->tester->test($userId, $account, $login);

        return $account;
    }

    /** Finds an account by label, or by its key. */
    public function find(string $userId, string $name): ?UserMailboxAccount
    {
        return $this->findByName($userId, $name) ?? $this->accounts->find($userId, $name);
    }

    private function findByName(string $userId, string $label): ?UserMailboxAccount
    {
        foreach ($this->accounts->list($userId) as $account) {
            if (strcasecmp($account->getLabel(), $label) === 0) {
                return $account;
            }
        }

        return null;
    }

    private function require(string $userId, string $name): UserMailboxAccount
    {
        return $this->find($userId, $name)
            ?? throw new UserAccountException(sprintf('No account "%s" for user "%s".', $name, $userId));
    }

    private function requireLogin(string $userId, UserMailboxAccount $account): StoredLogin
    {
        return $this->vault->get($userId, $account->getKey())
            ?? throw new UserAccountException(sprintf('Account "%s" has no stored login.', $account->getLabel()));
    }
}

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

use Horde\Core\Service\PrefsService;
use JsonException;

/**
 * Keeps the account records as one JSON preference. No secrets here.
 */
final class PrefsUserMailboxAccountRepository implements UserMailboxAccountRepository
{
    public const SCOPE = 'imp';
    public const PREF = 'user_mailbox_accounts';

    public function __construct(private readonly PrefsService $prefs) {}

    public function list(string $userId): array
    {
        $raw = $this->prefs->getValue($userId, self::SCOPE, self::PREF);
        if (!is_string($raw) || $raw === '') {
            return [];
        }
        try {
            $rows = json_decode($raw, true, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return [];
        }
        $accounts = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            if (is_array($row) && isset($row['key']) && is_string($row['key'])) {
                $accounts[] = UserMailboxAccount::fromArray($row);
            }
        }

        return $accounts;
    }

    public function find(string $userId, string $key): ?UserMailboxAccount
    {
        foreach ($this->list($userId) as $account) {
            if ($account->getKey() === $key) {
                return $account;
            }
        }

        return null;
    }

    public function save(string $userId, UserMailboxAccount $account): void
    {
        $rows = [];
        $replaced = false;
        foreach ($this->list($userId) as $existing) {
            if ($existing->getKey() === $account->getKey()) {
                $existing = $account;
                $replaced = true;
            }
            $rows[] = $existing->toArray();
        }
        if (!$replaced) {
            $rows[] = $account->toArray();
        }
        $this->write($userId, $rows);
    }

    public function delete(string $userId, string $key): void
    {
        $rows = [];
        foreach ($this->list($userId) as $existing) {
            if ($existing->getKey() !== $key) {
                $rows[] = $existing->toArray();
            }
        }
        $this->write($userId, $rows);
    }

    /** @param list<array<string, mixed>> $rows */
    private function write(string $userId, array $rows): void
    {
        $this->prefs->setValue($userId, self::SCOPE, self::PREF, json_encode($rows, JSON_THROW_ON_ERROR));
    }
}

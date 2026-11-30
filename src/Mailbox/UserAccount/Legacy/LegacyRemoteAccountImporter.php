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

namespace Horde\Imp\Mailbox\UserAccount\Legacy;

use Horde\Imp\Mailbox\UserAccount\StoredLogin;
use Horde\Imp\Mailbox\UserAccount\UserMailboxAccounts;

/**
 * Copies the legacy "remote" accounts of a user into the account store.
 *
 * Non-destructive: The legacy preference is left untouched. Lib/ mode keeps working.
 * Safe to run repeatedly (idempotent)
 */
final class LegacyRemoteAccountImporter
{
    public const IMPORTED = 'imported';
    public const SKIPPED = 'skipped';
    public const WOULD_IMPORT = 'would-import';

    public const SECRET_MIGRATED = 'migrated';
    public const SECRET_NONE = 'none-saved';
    public const SECRET_UNREADABLE = 'unreadable';

    public function __construct(
        private readonly LegacyRemoteAccountSource $source,
        private readonly UserMailboxAccounts $accounts,
        private readonly LegacySecretUnsealer $unsealer,
    ) {}

    /**
     * @param ?string $loginSecret The user's Horde login secret is needed to
     *                             open saved passwords. Without it accounts
     *                             are imported without a password.
     *
     * @return list<array{label: string, status: string, secret: string}>
     */
    public function import(string $userId, ?string $loginSecret, bool $dryRun = false): array
    {
        $results = [];
        foreach ($this->source->read($userId) as $legacy) {
            if ($this->exists($userId, $legacy)) {
                $results[] = ['label' => $legacy->getLabel(), 'status' => self::SKIPPED, 'secret' => self::SECRET_NONE];
                continue;
            }

            $sealed = $legacy->getSealedSecret();
            $secret = '';
            $state = self::SECRET_NONE;
            if ($sealed !== null) {
                $opened = $loginSecret !== null && $loginSecret !== ''
                    ? $this->unsealer->unseal($sealed, $loginSecret)
                    : null;
                if ($opened !== null) {
                    $secret = $opened;
                    $state = self::SECRET_MIGRATED;
                } else {
                    $state = self::SECRET_UNREADABLE;
                }
            }

            if (!$dryRun) {
                $this->accounts->import(
                    $userId,
                    $legacy->getLabel(),
                    $legacy->getHostspec(),
                    $legacy->getPort(),
                    $legacy->getSecure(),
                    $legacy->getProtocol(),
                    new StoredLogin($legacy->getUsername(), $secret)
                );
            }
            $results[] = [
                'label' => $legacy->getLabel(),
                'status' => $dryRun ? self::WOULD_IMPORT : self::IMPORTED,
                'secret' => $state,
            ];
        }

        return $results;
    }

    private function exists(string $userId, LegacyRemoteAccount $legacy): bool
    {
        foreach ($this->accounts->list($userId) as $row) {
            $a = $row['account'];
            if ($a->getProtocol() === $legacy->getProtocol()
                && strcasecmp($a->getHostspec(), $legacy->getHostspec()) === 0
                && $a->getPort() === $legacy->getPort()
                && $row['username'] === $legacy->getUsername()) {
                return true;
            }
        }

        return false;
    }
}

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
 * Username and password of one account.
 */
final class StoredLogin
{
    public function __construct(
        public readonly string $username,
        public readonly string $password,
    ) {}

    public function withUsername(string $username): self
    {
        return new self($username, $this->password);
    }

    public function withPassword(string $password): self
    {
        return new self($this->username, $password);
    }

    /** Prune the password for debug output */
    public function __debugInfo(): array
    {
        return ['username' => $this->username, 'password' => '***'];
    }
}

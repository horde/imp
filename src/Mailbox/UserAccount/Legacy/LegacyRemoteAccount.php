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

/**
 * One entry of the legacy "remote" preference (IMP_Remote_Account).
 */
final class LegacyRemoteAccount
{
    /** @param array<string, mixed> $config */
    public function __construct(private readonly array $config) {}

    public function getLabel(): string
    {
        $label = (string) ($this->config['label'] ?? '');

        return $label !== '' ? $label : $this->getHostspec();
    }

    public function getHostspec(): string
    {
        return (string) ($this->config['hostspec'] ?? 'localhost');
    }

    public function getUsername(): string
    {
        return (string) ($this->config['username'] ?? '');
    }

    /** 'pop3' for legacy type 2, otherwise 'imap'. */
    public function getProtocol(): string
    {
        return (int) ($this->config['type'] ?? 1) === 2 ? 'pop3' : 'imap';
    }

    public function getPort(): ?int
    {
        return isset($this->config['port']) ? (int) $this->config['port'] : null;
    }

    /** 'ssl', 'tls' or false. The legacy default (unset) meant no encryption. */
    public function getSecure(): string|false
    {
        $secure = $this->config['secure'] ?? null;

        return in_array($secure, ['ssl', 'tls'], true) ? $secure : false;
    }

    /** The sealed secret as stored by Horde 5, if one was saved. */
    public function getSealedSecret(): ?string
    {
        $saved = $this->config['password_save'] ?? null;

        return is_string($saved) && $saved !== '' ? $saved : null;
    }
}

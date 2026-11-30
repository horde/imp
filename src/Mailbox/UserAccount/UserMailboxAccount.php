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

use Horde\Imp\Mailbox\MailboxAccount;
use Horde\Imp\Mailbox\MailboxCapability;

/**
 * A mailbox owned by a Horde user.
 *
 * Holds connection data only. The login (username and password) lives in the
 * MailboxCredentialVault under the same key, never in this record.
 */
final class UserMailboxAccount implements MailboxAccount
{
    public const PROVIDER_ID = 'user_accounts';

    public function __construct(
        private readonly string $key,
        private readonly string $label,
        private readonly string $protocol = 'imap',
        private readonly string $hostspec = 'localhost',
        private readonly ?int $port = null,
        private readonly string|false $secure = 'tls',
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            (string) $data['key'],
            (string) ($data['label'] ?? $data['key']),
            (string) ($data['protocol'] ?? 'imap'),
            (string) ($data['hostspec'] ?? 'localhost'),
            isset($data['port']) ? (int) $data['port'] : null,
            ($data['secure'] ?? 'tls') === false ? false : (string) ($data['secure'] ?? 'tls'),
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'label' => $this->label,
            'protocol' => $this->protocol,
            'hostspec' => $this->hostspec,
            'port' => $this->port,
            'secure' => $this->secure,
        ];
    }

    public function withLabel(string $label): self
    {
        return new self($this->key, $label, $this->protocol, $this->hostspec, $this->port, $this->secure);
    }

    public function getKey(): string
    {
        return $this->key;
    }

    public function getId(): string
    {
        return self::PROVIDER_ID . ':' . $this->key;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function getProviderId(): string
    {
        return self::PROVIDER_ID;
    }

    public function getCapabilities(): array
    {
        return $this->protocol === 'pop3' ? [] : [
            MailboxCapability::FolderManagement,
            MailboxCapability::EfficientSearch,
            MailboxCapability::MessageFlags,
            MailboxCapability::MessageUpload,
        ];
    }

    public function getProtocol(): string
    {
        return $this->protocol;
    }

    public function getHostspec(): string
    {
        return $this->hostspec;
    }

    public function getPort(): ?int
    {
        return $this->port;
    }

    public function getSecure(): string|false
    {
        return $this->secure;
    }
}

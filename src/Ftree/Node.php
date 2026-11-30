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

namespace Horde\Imp\Ftree;

use Horde\Imp\Mailbox\Folder\ContainerKey;

/**
 * An immutable node of the folder tree.
 *
 * Mutable UI state (open/polled) is deliberately not part of the node; it
 * lives in TreePreferences and is queried through the Tree.
 */
final readonly class Node
{
    public function __construct(
        public string $id,
        public string $accountId,
        public NodeKind $kind,
        public string $label,
        public ?string $parentId,
        public ?string $mailbox = null,
        public ?string $delimiter = null,
        public string $prefix = '',
        public bool $selectable = true,
        public bool $subscribed = false,
        public bool $noInferiors = false,
        public ?ContainerKey $namespace = null,
    ) {}

    public function isInbox(): bool
    {
        return $this->kind === NodeKind::Mailbox && $this->mailbox === 'INBOX';
    }

    public function withSubscribed(bool $subscribed): self
    {
        return $this->copy(subscribed: $subscribed);
    }

    public function withSelectable(bool $selectable): self
    {
        return $this->copy(selectable: $selectable);
    }

    public function withFlags(bool $selectable, bool $subscribed, bool $noInferiors): self
    {
        return $this->copy(selectable: $selectable, subscribed: $subscribed, noInferiors: $noInferiors);
    }

    /**
     * A copy of this mailbox node under a new name and parent.
     */
    public function relocated(string $mailbox, string $label, string $parentId): self
    {
        return $this->copy(
            id: NodeId::mailbox($this->accountId, $mailbox),
            label: $label,
            parentId: $parentId,
            mailbox: NodeId::normalizeMailbox($mailbox),
        );
    }

    public function withParent(string $parentId): self
    {
        return $this->copy(parentId: $parentId);
    }

    /**
     * @return array<string, scalar|null>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'account' => $this->accountId,
            'kind' => $this->kind->value,
            'label' => $this->label,
            'parent' => $this->parentId,
            'mailbox' => $this->mailbox,
            'delimiter' => $this->delimiter,
            'prefix' => $this->prefix,
            'selectable' => $this->selectable,
            'subscribed' => $this->subscribed,
            'noinferiors' => $this->noInferiors,
            'namespace' => $this->namespace?->value,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: (string) $data['id'],
            accountId: (string) $data['account'],
            kind: NodeKind::from((string) $data['kind']),
            label: (string) $data['label'],
            parentId: isset($data['parent']) ? (string) $data['parent'] : null,
            mailbox: isset($data['mailbox']) ? (string) $data['mailbox'] : null,
            delimiter: isset($data['delimiter']) ? (string) $data['delimiter'] : null,
            prefix: (string) ($data['prefix'] ?? ''),
            selectable: (bool) ($data['selectable'] ?? true),
            subscribed: (bool) ($data['subscribed'] ?? false),
            noInferiors: (bool) ($data['noinferiors'] ?? false),
            namespace: isset($data['namespace']) ? ContainerKey::from((string) $data['namespace']) : null,
        );
    }

    private function copy(
        ?string $id = null,
        ?string $label = null,
        ?string $parentId = null,
        ?string $mailbox = null,
        ?bool $selectable = null,
        ?bool $subscribed = null,
        ?bool $noInferiors = null,
    ): self {
        return new self(
            $id ?? $this->id,
            $this->accountId,
            $this->kind,
            $label ?? $this->label,
            $parentId ?? $this->parentId,
            $mailbox ?? $this->mailbox,
            $this->delimiter,
            $this->prefix,
            $selectable ?? $this->selectable,
            $subscribed ?? $this->subscribed,
            $noInferiors ?? $this->noInferiors,
            $this->namespace,
        );
    }
}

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

namespace Horde\Imp\Mailbox\Folder;

use Horde\Imap\Client\ImapNamespace;
use Horde\Imap\Client\ImapNamespaceList;
use Horde\Imap\Client\MailboxListMode;
use Horde\Imap\Client\NamespaceType;
use Horde\Imp\Mailbox\ImapConnection;

/**
 * Lists folders through the modern IMAP client.
 */
final class ImapFolders implements Folders
{
    public function __construct(private readonly ImapConnection $connection) {}

    public function create(string $mailbox): void
    {
        $this->run(fn() => $this->connection->getClient()->createMailbox($mailbox));
    }

    public function rename(string $mailbox, string $newMailbox): void
    {
        $this->run(fn() => $this->connection->getClient()->renameMailbox($mailbox, $newMailbox));
    }

    public function delete(string $mailbox): void
    {
        $this->run(fn() => $this->connection->getClient()->deleteMailbox($mailbox));
    }

    public function subscribe(string $mailbox, bool $subscribe = true): void
    {
        $this->run(fn() => $this->connection->getClient()->subscribeMailbox($mailbox, $subscribe));
    }

    private function run(callable $command): void
    {
        try {
            $command();
        } catch (\Exception $e) {
            throw new FolderOperationException($e->getMessage(), 0, $e);
        }
    }

    public function list(FolderListMode $mode): array
    {
        $client = $this->connection->getClient();
        $namespaces = $client->getNamespaces();
        if (!$namespaces instanceof ImapNamespaceList) {
            $namespaces = new ImapNamespaceList();
        }

        $listMode = match ($mode) {
            FolderListMode::Subscribed => MailboxListMode::SubscribedExists,
            FolderListMode::Unsubscribed => MailboxListMode::Unsubscribed,
            FolderListMode::All => MailboxListMode::AllSubscribed,
        };

        $patterns = [];
        foreach ($namespaces as $namespace) {
            if (!$namespace->hidden) {
                $patterns[] = $namespace->name . '*';
            }
        }
        if ($patterns === []) {
            $patterns[] = '*';
        }
        if ($mode !== FolderListMode::Unsubscribed) {
            array_unshift($patterns, 'INBOX');
        }

        $found = [];
        foreach (array_unique($patterns) as $pattern) {
            foreach ($client->listMailboxes($pattern, $listMode, ['attributes' => true]) as $item) {
                $found[(string) $item['mailbox']] = $item;
            }
        }

        $entries = [];
        foreach ($found as $mailbox => $item) {
            $attributes = array_map('strtolower', $item['attributes'] ?? []);
            if (in_array('\\nonexistent', $attributes, true)) {
                continue;
            }
            $entries[] = $this->toEntry(
                (string) $mailbox,
                $item['delimiter'] ?? null,
                $attributes,
                $mode === FolderListMode::Subscribed,
                $namespaces->getForMailbox((string) $mailbox)
            );
        }

        return $entries;
    }

    /**
     * @param list<string> $attributes  Lowercased LIST attributes.
     */
    private function toEntry(
        string $mailbox,
        ?string $listDelimiter,
        array $attributes,
        bool $impliedSubscribed,
        ?ImapNamespace $namespace,
    ): FolderEntry {
        $delimiter = $namespace?->delimiter ?? $listDelimiter;
        $prefix = '';
        $container = null;
        $name = $mailbox;

        if ($namespace?->type === NamespaceType::Personal) {
            $name = $namespace->stripNamespace($mailbox);
            if ($name !== $mailbox) {
                $prefix = $namespace->name;
            }
        } elseif ($namespace?->type === NamespaceType::Other) {
            $container = ContainerKey::Other;
        } elseif ($namespace?->type === NamespaceType::Shared) {
            $container = ContainerKey::Shared;
        }

        $parts = ($delimiter !== null && $delimiter !== '')
            ? explode($delimiter, $name)
            : [$name];

        return new FolderEntry(
            parts: $parts,
            delimiter: $delimiter,
            prefix: $prefix,
            subscribed: $impliedSubscribed || in_array('\\subscribed', $attributes, true),
            selectable: !in_array('\\noselect', $attributes, true),
            noInferiors: in_array('\\noinferiors', $attributes, true),
            namespace: $container,
        );
    }
}

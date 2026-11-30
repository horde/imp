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

/**
 * The special folders of one account: which full mailbox names play which
 * role. Immutable; build it with PrefsSpecialFolderLoader or directly.
 */
final readonly class SpecialFolders
{
    /** @var array<string, SpecialUse> mailbox => role (first role wins) */
    private array $byMailbox;

    /** @var array<string, list<string>> */
    private array $byUse;

    /**
     * @param array<string, list<string>> $folders role value => full mailbox names
     */
    public function __construct(array $folders = [])
    {
        $byMailbox = [];
        $byUse = [];
        foreach (SpecialUse::cases() as $use) {
            $names = [];
            foreach ($folders[$use->value] ?? [] as $name) {
                if (is_string($name) && $name !== '') {
                    $names[] = $name;
                    $byMailbox[$name] ??= $use;
                }
            }
            $byUse[$use->value] = array_values(array_unique($names));
        }
        $this->byMailbox = $byMailbox;
        $this->byUse = $byUse;
    }

    /**
     * The role of a mailbox, or null for an ordinary folder.
     */
    public function useOf(string $mailbox): ?SpecialUse
    {
        return $this->byMailbox[$mailbox] ?? null;
    }

    public function isSpecial(string $mailbox): bool
    {
        return isset($this->byMailbox[$mailbox]);
    }

    public function isOutgoing(string $mailbox): bool
    {
        return $this->useOf($mailbox)?->isOutgoing() ?? false;
    }

    /**
     * @return list<string> All mailboxes with the given role (Sent and User may have several).
     */
    public function mailboxes(SpecialUse $use): array
    {
        return $this->byUse[$use->value];
    }

    /**
     * The single mailbox for a role, e.g. the drafts folder.
     */
    public function first(SpecialUse $use): ?string
    {
        return $this->byUse[$use->value][0] ?? null;
    }
}

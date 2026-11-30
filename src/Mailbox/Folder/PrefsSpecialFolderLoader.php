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

use Horde\Core\Service\IdentityService;
use Horde\Core\Service\PrefsService;
use Horde\Imap\Client\ImapNamespaceList;
use Horde\Imap\Client\NamespaceType;

/**
 * Reads the special folders from the user's IMP preferences and identities.
 *
 * Preferences store mailbox names relative to the personal namespace; this
 * converts them to full names using the namespaces of the account (the legacy
 * IMP_Mailbox::prefFrom()). All inputs are explicit; nothing is global.
 */
final class PrefsSpecialFolderLoader
{
    private const PREFS = [
        'drafts_folder' => SpecialUse::Drafts,
        'spam_folder' => SpecialUse::Spam,
        'composetemplates_mbox' => SpecialUse::Templates,
    ];

    public function __construct(
        private readonly PrefsService $prefs,
        private readonly IdentityService $identities,
        private readonly string $scope = 'imp',
    ) {}

    /**
     * @param list<string> $userSpecial Backend-configured extra special mailboxes.
     */
    public function load(string $uid, ImapNamespaceList $namespaces, array $userSpecial = []): SpecialFolders
    {
        $folders = [];
        foreach (self::PREFS as $key => $use) {
            $folders[$use->value][] = $this->mailbox($uid, $key, $namespaces);
        }
        if ($this->prefs->getValue($uid, $this->scope, 'use_trash')) {
            $folders[SpecialUse::Trash->value][] = $this->mailbox($uid, 'trash_folder', $namespaces);
        }
        foreach ($this->identities->getAll($uid, $this->scope) as $identity) {
            if (is_array($identity) && is_string($identity['sent_mail_folder'] ?? null)) {
                $folders[SpecialUse::Sent->value][] = $this->fromPref($identity['sent_mail_folder'], $namespaces);
            }
        }
        $folders[SpecialUse::User->value] = $userSpecial;

        return new SpecialFolders(array_map(
            static fn(array $names): array => array_filter($names, static fn($n): bool => is_string($n) && $n !== ''),
            $folders
        ));
    }

    /**
     * Convert a preference value to a full mailbox name.
     */
    public function fromPref(string $value, ImapNamespaceList $namespaces): string
    {
        if ($value === '') {
            return '';
        }
        $empty = $namespaces->get('');
        if ($empty !== null && $empty->delimiter !== null && $empty->delimiter !== ''
            && str_starts_with($value, $empty->delimiter)) {
            return substr($value, strlen($empty->delimiter));
        }
        if ($namespaces->getForMailbox($value, true) === null) {
            foreach ($namespaces as $namespace) {
                if ($namespace->type === NamespaceType::Personal) {
                    return $namespace->name . $value;
                }
            }
        }

        return $value;
    }

    private function mailbox(string $uid, string $key, ImapNamespaceList $namespaces): string
    {
        $value = $this->prefs->getValue($uid, $this->scope, $key);

        return is_string($value) ? $this->fromPref($value, $namespaces) : '';
    }
}

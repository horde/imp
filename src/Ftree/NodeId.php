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
 * Builds tree node IDs. All accounts use the same scheme.
 *
 * NUL is the only 7-bit character that is illegal in IMAP mailbox names, so
 * it is used as a separator that can never collide with a real folder:
 *
 *  - account:   "{accountId}"
 *  - mailbox:   "{accountId}\0{mailbox}"
 *  - container: "{accountId}\0\0{key}"
 */
final class NodeId
{
    private function __construct() {}

    public static function account(string $accountId): string
    {
        return $accountId;
    }

    public static function mailbox(string $accountId, string $mailbox): string
    {
        return $accountId . "\0" . self::normalizeMailbox($mailbox);
    }

    public static function container(string $accountId, ContainerKey $key): string
    {
        return $accountId . "\0\0" . $key->value;
    }

    /**
     * INBOX is case-insensitive in IMAP; everything else is case-sensitive.
     */
    public static function normalizeMailbox(string $mailbox): string
    {
        return strcasecmp($mailbox, 'INBOX') === 0 ? 'INBOX' : $mailbox;
    }

    /**
     * A form/URL safe representation of a node ID. Always validate the
     * decoded value with Tree::has() before use.
     */
    public static function toToken(string $id): string
    {
        return rawurlencode($id);
    }

    public static function fromToken(string $token): string
    {
        return rawurldecode($token);
    }
}

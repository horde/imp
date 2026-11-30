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

use Horde_Crypt_Blowfish;
use Horde_Crypt_Blowfish_Pbkdf2;
use Throwable;

/**
 * Opens the legacy "password_save" value.
 */
final class LegacySecretUnsealer
{
    /** @return ?string The stored secret or null if it cannot be opened. */
    public function unseal(string $sealed, string $loginSecret): ?string
    {
        $decoded = base64_decode($sealed, true);
        if ($decoded === false || !str_contains($decoded, "\0")) {
            return null;
        }
        [$salt, $encrypted] = explode("\0", $decoded, 2);

        try {
            $blowfish = new Horde_Crypt_Blowfish(
                strval(new Horde_Crypt_Blowfish_Pbkdf2($loginSecret, 24, ['salt' => $salt])),
                [
                    'cipher' => 'cbc',
                    'iv' => str_repeat("\0", Horde_Crypt_Blowfish::IV_LENGTH),
                ]
            );
            $secret = $blowfish->decrypt($encrypted);
        } catch (Throwable) {
            return null;
        }

        // A wrong key yields garbage or an empty string, not an error.
        return is_string($secret) && $secret !== '' && mb_check_encoding($secret, 'UTF-8')
            && !preg_match('/[\x00-\x08\x0e-\x1f]/', $secret)
            ? $secret
            : null;
    }
}

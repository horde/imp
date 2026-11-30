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

use Horde\Core\Service\PrefsService;

/**
 * Parses the serialized legacy preference without unserialize(), so no
 * class is ever instantiated. Both layouts IMP wrote are understood:
 * C:19:"IMP_Remote_Account":LEN:{JSON} and
 * O:19:"IMP_Remote_Account":1:{i:0;s:LEN:"JSON";}.
 */
final class PrefsLegacyRemoteAccountSource implements LegacyRemoteAccountSource
{
    private const PATTERNS = [
        '/C:\d+:"IMP_Remote_Account":(\d+):\{/',
        '/O:\d+:"IMP_Remote_Account":1:\{i:0;s:(\d+):"/',
    ];

    public function __construct(private readonly PrefsService $prefs) {}

    public function read(string $userId): array
    {
        $raw = $this->prefs->getValue($userId, 'imp', 'remote');
        if (!is_string($raw) || $raw === '') {
            return [];
        }

        $found = [];
        foreach (self::PATTERNS as $pattern) {
            if (!preg_match_all($pattern, $raw, $matches, PREG_OFFSET_CAPTURE | PREG_SET_ORDER)) {
                continue;
            }
            foreach ($matches as $match) {
                $start = $match[0][1] + strlen($match[0][0]);
                $json = substr($raw, $start, (int) $match[1][0]);
                $config = json_decode($json, true);
                if (is_array($config)) {
                    $found[$match[0][1]] = new LegacyRemoteAccount($config);
                }
            }
        }
        ksort($found);

        return array_values($found);
    }
}

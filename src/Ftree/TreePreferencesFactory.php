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

use Horde\Core\Service\PrefsService;
use Horde\Core\Session\HordeSession;
use RuntimeException;

/**
 * Creates the TreePreferences for the logged-in Horde user (the Horde
 * session user, which need not match the login of any mailbox account).
 *
 * Autowired by the injector: both collaborators are resolved from the
 * constructor types. Bound to TreePreferences via the #[Factory] attribute.
 */
final class TreePreferencesFactory
{
    public function __construct(
        private readonly PrefsService $prefs,
        private readonly HordeSession $session,
    ) {}

    public function create(): TreePreferences
    {
        $uid = $this->session->getAuthenticatedUser();
        if (!is_string($uid) || $uid === '') {
            throw new RuntimeException('Folder tree preferences require an authenticated user.');
        }

        return new PrefsServiceTreePreferences($this->prefs, $uid);
    }
}

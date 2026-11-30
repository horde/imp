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

use Horde\Injector\Attribute\Factory;

/**
 * User settings and persistent UI state the tree depends on.
 *
 * This replaces the global $prefs access of the legacy IMP_Ftree. The
 * injector resolves the implementation through TreePreferencesFactory.
 */
#[Factory(factory: TreePreferencesFactory::class, method: 'create')]
interface TreePreferences
{
    /**
     * Are IMAP subscriptions honoured when listing folders?
     */
    public function usesSubscriptions(): bool;

    /**
     * Should unsubscribed folders be shown as well?
     */
    public function showUnsubscribed(): bool;

    /**
     * Group other-users/shared folders below container nodes?
     */
    public function usesNamespaceContainers(): bool;

    public function isExpanded(string $nodeId): bool;

    public function setExpanded(string $nodeId, bool $expanded): void;

    public function isPolled(string $nodeId): bool;

    public function setPolled(string $nodeId, bool $polled): void;
}

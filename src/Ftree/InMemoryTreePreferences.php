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

/**
 * Non-persistent TreePreferences for tests, CLI tools and fixed settings.
 */
final class InMemoryTreePreferences implements TreePreferences
{
    /** @var array<string, true> */
    private array $expanded = [];

    /** @var array<string, true> */
    private array $polled = [];

    public function __construct(
        private readonly bool $subscriptions = true,
        private readonly bool $showUnsubscribed = false,
        private readonly bool $namespaceContainers = false,
    ) {}

    public function usesSubscriptions(): bool
    {
        return $this->subscriptions;
    }

    public function showUnsubscribed(): bool
    {
        return $this->showUnsubscribed;
    }

    public function usesNamespaceContainers(): bool
    {
        return $this->namespaceContainers;
    }

    public function isExpanded(string $nodeId): bool
    {
        return isset($this->expanded[$nodeId]);
    }

    public function setExpanded(string $nodeId, bool $expanded): void
    {
        if ($expanded) {
            $this->expanded[$nodeId] = true;
        } else {
            unset($this->expanded[$nodeId]);
        }
    }

    public function isPolled(string $nodeId): bool
    {
        return isset($this->polled[$nodeId]);
    }

    public function setPolled(string $nodeId, bool $polled): void
    {
        if ($polled) {
            $this->polled[$nodeId] = true;
        } else {
            unset($this->polled[$nodeId]);
        }
    }
}

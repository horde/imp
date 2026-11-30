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
use JsonException;

/**
 * TreePreferences backed by the core PrefsService.
 *
 * Settings are read from the existing IMP prefs (subscribe, tree_view,
 * nav_expanded, nav_poll_all) with their legacy defaults. Expanded and polled
 * state live in the new keys ftree_expanded and ftree_polled as JSON, keyed by
 * node id; the legacy serialized expanded_folders/nav_poll prefs are neither
 * read nor written, so the legacy tree is not disturbed.
 *
 * Changes are kept in memory and written by flush(); nothing is persisted
 * implicitly (no shutdown hooks, no globals). Locked prefs are never written.
 */
final class PrefsServiceTreePreferences implements TreePreferences
{
    public const KEY_EXPANDED = 'ftree_expanded';
    public const KEY_POLLED = 'ftree_polled';

    /** Values of the legacy nav_expanded pref. */
    private const EXPAND_NO = 0;
    private const EXPAND_YES = 1;

    /** @var array<string, true>|null */
    private ?array $expanded = null;

    /** @var array<string, true>|null */
    private ?array $polled = null;

    /** @var array<string, bool> */
    private array $dirty = [];

    /** @var array<string, mixed> */
    private array $settings = [];

    /**
     * @param string $uid              The user the prefs belong to.
     * @param bool   $showUnsubscribed Request-scoped switch (the legacy tree
     *                                 kept this in the session).
     */
    public function __construct(
        private readonly PrefsService $prefs,
        private readonly string $uid,
        private readonly bool $showUnsubscribed = false,
        private readonly string $scope = 'imp',
    ) {}

    public function usesSubscriptions(): bool
    {
        return (bool) $this->setting('subscribe', 1);
    }

    public function showUnsubscribed(): bool
    {
        return $this->showUnsubscribed;
    }

    public function usesNamespaceContainers(): bool
    {
        return (int) $this->setting('tree_view', 0) === 1;
    }

    public function isExpanded(string $nodeId): bool
    {
        return match ((int) $this->setting('nav_expanded', 2)) {
            self::EXPAND_NO => false,
            self::EXPAND_YES => true,
            default => isset($this->expandedSet()[$nodeId]),
        };
    }

    public function setExpanded(string $nodeId, bool $expanded): void
    {
        $this->expandedSet();
        $this->toggle($this->expanded, self::KEY_EXPANDED, $nodeId, $expanded);
    }

    public function isPolled(string $nodeId): bool
    {
        return (bool) $this->setting('nav_poll_all', 0)
            || isset($this->polledSet()[$nodeId]);
    }

    public function setPolled(string $nodeId, bool $polled): void
    {
        $this->polledSet();
        $this->toggle($this->polled, self::KEY_POLLED, $nodeId, $polled);
    }

    /**
     * Persist pending changes.
     */
    public function flush(): void
    {
        foreach (array_keys($this->dirty) as $key) {
            $set = $key === self::KEY_EXPANDED ? $this->expanded : $this->polled;
            if (!$this->prefs->isLocked($this->uid, $this->scope, $key)) {
                $this->prefs->setValue(
                    $this->uid,
                    $this->scope,
                    $key,
                    json_encode(array_keys($set ?? []), JSON_THROW_ON_ERROR)
                );
            }
        }
        $this->dirty = [];
    }

    private function setting(string $key, mixed $default): mixed
    {
        return $this->settings[$key] ??= ($this->prefs->getValue($this->uid, $this->scope, $key) ?? $default);
    }

    /** @return array<string, true> */
    private function expandedSet(): array
    {
        return $this->expanded ??= $this->load(self::KEY_EXPANDED);
    }

    /** @return array<string, true> */
    private function polledSet(): array
    {
        return $this->polled ??= $this->load(self::KEY_POLLED);
    }

    /** @return array<string, true> */
    private function load(string $key): array
    {
        $raw = $this->prefs->getValue($this->uid, $this->scope, $key);
        if (!is_string($raw) || $raw === '') {
            return [];
        }
        try {
            $list = json_decode($raw, true, 4, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return [];
        }

        $set = [];
        foreach (is_array($list) ? $list : [] as $id) {
            if (is_string($id) && $id !== '') {
                $set[$id] = true;
            }
        }

        return $set;
    }

    /** @param array<string, true>|null $set */
    private function toggle(?array &$set, string $key, string $nodeId, bool $on): void
    {
        if ($this->prefs->isLocked($this->uid, $this->scope, $key) || isset($set[$nodeId]) === $on) {
            return;
        }
        if ($on) {
            $set[$nodeId] = true;
        } else {
            unset($set[$nodeId]);
        }
        $this->dirty[$key] = true;
    }
}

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

namespace Horde\IMP\Test\Unit\Ftree;

use Horde\Core\Service\PrefsService;
use Horde\Imp\Ftree\PrefsServiceTreePreferences;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PrefsServiceTreePreferences::class)]
class PrefsServiceTreePreferencesTest extends TestCase
{
    /** @param array<string, mixed> $values */
    private function service(array $values = [], array $locked = []): PrefsService
    {
        return new class ($values, $locked) implements PrefsService {
            public function __construct(public array $values, private array $locked) {}

            public function getValue(string $uid, string $scope, string $key)
            {
                return $this->values["$uid/$scope/$key"] ?? null;
            }

            public function setValue(string $uid, string $scope, string $key, $value): void
            {
                $this->values["$uid/$scope/$key"] = $value;
            }

            public function deleteValue(string $uid, string $scope, string $key): void
            {
                unset($this->values["$uid/$scope/$key"]);
            }

            public function getAllInScope(string $uid, string $scope): array
            {
                return [];
            }

            public function exists(string $uid, string $scope, string $key): bool
            {
                return isset($this->values["$uid/$scope/$key"]);
            }

            public function isLocked(string $uid, string $scope, string $key): bool
            {
                return in_array($key, $this->locked, true);
            }
        };
    }

    public function testLegacyDefaultsAndSettings(): void
    {
        $prefs = new PrefsServiceTreePreferences($this->service(), 'u');
        $this->assertTrue($prefs->usesSubscriptions());
        $this->assertFalse($prefs->usesNamespaceContainers());
        $this->assertFalse($prefs->showUnsubscribed());

        $prefs = new PrefsServiceTreePreferences(
            $this->service(['u/imp/subscribe' => 0, 'u/imp/tree_view' => 1, 'u/imp/nav_poll_all' => 1]),
            'u',
            showUnsubscribed: true
        );
        $this->assertFalse($prefs->usesSubscriptions());
        $this->assertTrue($prefs->usesNamespaceContainers());
        $this->assertTrue($prefs->showUnsubscribed());
        $this->assertTrue($prefs->isPolled('anything'));
    }

    public function testNavExpandedModes(): void
    {
        $id = "a\0A";
        $no = new PrefsServiceTreePreferences($this->service(['u/imp/nav_expanded' => 0]), 'u');
        $yes = new PrefsServiceTreePreferences($this->service(['u/imp/nav_expanded' => 1]), 'u');
        $no->setExpanded($id, true);

        $this->assertFalse($no->isExpanded($id));
        $this->assertTrue($yes->isExpanded($id));
    }

    public function testStateIsOnlyPersistedOnFlushAndRoundTrips(): void
    {
        $service = $this->service();
        $prefs = new PrefsServiceTreePreferences($service, 'u');
        $prefs->setExpanded("a\0A", true);
        $prefs->setPolled("a\0B", true);

        $this->assertTrue($prefs->isExpanded("a\0A"));
        $this->assertSame([], $service->values);

        $prefs->flush();
        $again = new PrefsServiceTreePreferences($service, 'u');
        $this->assertTrue($again->isExpanded("a\0A"));
        $this->assertTrue($again->isPolled("a\0B"));
        $this->assertFalse($again->isPolled("a\0A"));
        $this->assertArrayNotHasKey('u/imp/expanded_folders', $service->values);
    }

    public function testCorruptStoredStateIsIgnoredAndLockedPrefsAreNotWritten(): void
    {
        $service = $this->service(
            ['u/imp/ftree_expanded' => '{"x":', 'u/imp/ftree_polled' => '[1,["x"],"ok",""]'],
            ['ftree_polled']
        );
        $prefs = new PrefsServiceTreePreferences($service, 'u');

        $this->assertFalse($prefs->isExpanded('x'));
        $this->assertTrue($prefs->isPolled('ok'));
        $prefs->setPolled('new', true);
        $prefs->flush();

        $this->assertFalse($prefs->isPolled('new'));
        $this->assertSame('[1,["x"],"ok",""]', $service->values['u/imp/ftree_polled']);
    }
}

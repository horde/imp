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
use Horde\Core\Session\HordeSession;
use Horde\Imp\Ftree\PrefsServiceTreePreferences;
use Horde\Imp\Ftree\TreeFactory;
use Horde\Imp\Mailbox\Folder\PrefsSpecialFolderLoader;
use Horde\Imp\Ftree\TreePreferences;
use Horde\Imp\Mailbox\MailboxAccountManager;
use Horde\Injector\Injector;
use Horde\Injector\TopLevel;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
class AutowiringTest extends TestCase
{
    public function testTreeFactoryResolvesThroughFactoryAttributes(): void
    {
        $session = $this->createStub(HordeSession::class);
        $session->method('getAuthenticatedUser')->willReturn('jane');
        $manager = $this->createStub(MailboxAccountManager::class);
        $manager->method('getAccounts')->willReturn([]);

        $injector = new Injector(new TopLevel());
        $injector->setInstance(PrefsService::class, $this->createStub(PrefsService::class));
        $injector->setInstance(HordeSession::class, $session);
        $injector->setInstance(MailboxAccountManager::class, $manager);

        $this->assertInstanceOf(PrefsServiceTreePreferences::class, $injector->get(TreePreferences::class));
        $this->assertInstanceOf(PrefsSpecialFolderLoader::class, $injector->get(PrefsSpecialFolderLoader::class));
        $this->assertSame([], $injector->get(TreeFactory::class)->create()->accountIds());
    }
}

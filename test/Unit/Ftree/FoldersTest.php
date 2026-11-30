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

use Horde\Imap\Client\ImapProtocol;
use Horde\Imap\Client\ImapNamespaceList;
use Horde\Imap\Client\MailboxListMode;
use Horde\Imp\Mailbox\Folder\FolderListMode;
use Horde\Imp\Mailbox\Folder\ImapFolders;
use Horde\Imp\Mailbox\Folder\Pop3Folders;
use Horde\Imp\Mailbox\ImapConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ImapFolders::class)]
#[CoversClass(Pop3Folders::class)]
class FoldersTest extends TestCase
{
    public function testPop3HasOnlyInbox(): void
    {
        $folders = new Pop3Folders();

        $this->assertSame(['INBOX'], array_map(fn($e) => $e->mailbox(), $folders->list(FolderListMode::All)));
        $this->assertSame([], $folders->list(FolderListMode::Unsubscribed));
    }

    public function testImapMapsModesSkipsNonexistentAndKeepsFlags(): void
    {
        $client = $this->createMock(ImapProtocol::class);
        $client->method('getNamespaces')->willReturn(new ImapNamespaceList());
        $client->expects($this->atLeastOnce())->method('listMailboxes')
            ->with($this->anything(), MailboxListMode::SubscribedExists, $this->anything())
            ->willReturn([
                'INBOX' => ['mailbox' => 'INBOX', 'delimiter' => '/', 'attributes' => ['\\HasNoChildren']],
                'Gone' => ['mailbox' => 'Gone', 'delimiter' => '/', 'attributes' => ['\\NonExistent']],
                'A/B' => ['mailbox' => 'A/B', 'delimiter' => '/', 'attributes' => ['\\Noselect']],
            ]);
        $connection = $this->createStub(ImapConnection::class);
        $connection->method('getClient')->willReturn($client);

        $entries = (new ImapFolders($connection))->list(FolderListMode::Subscribed);

        $this->assertSame(['INBOX', 'A/B'], array_map(fn($e) => $e->mailbox(), $entries));
        $this->assertFalse($entries[1]->selectable);
    }
}

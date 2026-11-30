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

use Horde\Core\Service\IdentityService;
use Horde\Core\Service\PrefsService;
use Horde\Imap\Client\ImapNamespace;
use Horde\Imap\Client\ImapNamespaceList;
use Horde\Imap\Client\NamespaceType;
use Horde\Imp\Ftree\InMemoryTreePreferences;
use Horde\Imp\Ftree\Node;
use Horde\Imp\Ftree\Tree;
use Horde\Imp\Ftree\TreeView;
use Horde\Imp\Mailbox\Folder\FolderEntry;
use Horde\Imp\Mailbox\Folder\PrefsSpecialFolderLoader;
use Horde\Imp\Mailbox\Folder\SpecialFolders;
use Horde\Imp\Mailbox\Folder\SpecialUse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SpecialFolders::class)]
#[CoversClass(PrefsSpecialFolderLoader::class)]
class SpecialFoldersTest extends TestCase
{
    private function loader(array $prefs, array $identities = []): PrefsSpecialFolderLoader
    {
        $service = $this->createStub(PrefsService::class);
        $service->method('getValue')->willReturnCallback(fn($u, $s, $k) => $prefs[$k] ?? null);
        $ids = $this->createStub(IdentityService::class);
        $ids->method('getAll')->willReturn($identities);

        return new PrefsSpecialFolderLoader($service, $ids);
    }

    private function namespaces(): ImapNamespaceList
    {
        return new ImapNamespaceList([
            new ImapNamespace('INBOX.', NamespaceType::Personal, '.'),
            new ImapNamespace('Shared.', NamespaceType::Shared, '.'),
        ]);
    }

    public function testRolesLookupAndOutgoing(): void
    {
        $special = new SpecialFolders([
            'drafts' => ['Drafts'],
            'sent' => ['Sent', 'Sent2', 'Sent'],
            'trash' => ['Trash'],
            'junk' => ['ignored'],
        ]);

        $this->assertSame(SpecialUse::Sent, $special->useOf('Sent2'));
        $this->assertSame(['Sent', 'Sent2'], $special->mailboxes(SpecialUse::Sent));
        $this->assertSame('Drafts', $special->first(SpecialUse::Drafts));
        $this->assertNull($special->first(SpecialUse::Spam));
        $this->assertTrue($special->isOutgoing('Drafts'));
        $this->assertFalse($special->isOutgoing('Trash'));
        $this->assertFalse($special->isSpecial('Other'));
    }

    public function testPrefsAreConvertedToFullNamesAndTrashFollowsUseTrash(): void
    {
        $prefs = ['drafts_folder' => 'Drafts', 'trash_folder' => 'Trash', 'spam_folder' => '', 'use_trash' => 0];
        $identities = [['sent_mail_folder' => 'Sent'], ['sent_mail_folder' => 'Shared.Team'], ['x' => 1]];
        $loader = $this->loader($prefs, $identities);

        $special = $loader->load('u', $this->namespaces(), ['Archive']);

        $this->assertSame('INBOX.Drafts', $special->first(SpecialUse::Drafts));
        $this->assertNull($special->first(SpecialUse::Trash));
        $this->assertNull($special->first(SpecialUse::Spam));
        $this->assertSame(['INBOX.Sent', 'Shared.Team'], $special->mailboxes(SpecialUse::Sent));
        $this->assertSame(['Archive'], $special->mailboxes(SpecialUse::User));

        $with = $this->loader(array_merge($prefs, ['use_trash' => 1]))->load('u', $this->namespaces());
        $this->assertSame('INBOX.Trash', $with->first(SpecialUse::Trash));
    }

    public function testFromPrefHandlesEmptyNamespaceAndNoNamespaces(): void
    {
        $loader = $this->loader([]);
        $empty = new ImapNamespaceList([new ImapNamespace('', NamespaceType::Personal, '/')]);

        $this->assertSame('Drafts', $loader->fromPref('/Drafts', $empty));
        $this->assertSame('Drafts', $loader->fromPref('Drafts', $empty));
        $this->assertSame('Drafts', $loader->fromPref('Drafts', new ImapNamespaceList()));
        $this->assertSame('', $loader->fromPref('', $empty));
    }

    public function testTreeViewCanHideSpecialFolders(): void
    {
        $tree = new Tree(new InMemoryTreePreferences());
        $tree->addAccount('a', 'A');
        $tree->addEntries('a', array_map(
            fn(string $m) => new FolderEntry([$m], '/', subscribed: true),
            ['INBOX', 'Drafts', 'Misc']
        ));
        $view = TreeView::of($tree)->withoutAccounts()->withoutSpecial(new SpecialFolders(['drafts' => ['Drafts']]));

        $this->assertSame(['INBOX', 'Misc'], array_map(fn(Node $n) => $n->label, $view->toList()));
    }
}

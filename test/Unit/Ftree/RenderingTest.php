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

use Horde\Cli\Color;
use Horde\Imp\Ftree\CliRenderer;
use Horde\Imp\Ftree\InMemoryTreePreferences;
use Horde\Imp\Ftree\Node;
use Horde\Imp\Ftree\NodeId;
use Horde\Imp\Ftree\SelectRenderer;
use Horde\Imp\Ftree\Tree;
use Horde\Imp\Ftree\TreeRows;
use Horde\Imp\Ftree\TreeView;
use Horde\Imp\Mailbox\Folder\FolderEntry;
use Horde\Imp\Mailbox\Folder\SpecialFolders;
use Horde\Imp\Mailbox\Folder\SpecialUse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TreeRows::class)]
#[CoversClass(SelectRenderer::class)]
#[CoversClass(CliRenderer::class)]
class RenderingTest extends TestCase
{
    private function tree(): Tree
    {
        $tree = new Tree(new InMemoryTreePreferences());
        $tree->addAccount('a', 'Main');
        $tree->addEntries('a', array_map(
            fn(string $m) => new FolderEntry(explode('/', $m), '/', subscribed: true),
            ['INBOX', 'Drafts', 'Work/<b onclick="x">Plans']
        ));
        $tree->expandAll();

        return $tree;
    }

    public function testRowsCarryDepthSpecialUseAndUnseen(): void
    {
        $tree = $this->tree();
        $rows = TreeRows::build(
            $tree,
            TreeView::of($tree),
            ['a' => new SpecialFolders(['drafts' => ['Drafts']])],
            fn(Node $n): ?int => $n->isInbox() ? 3 : null
        );
        $byLabel = [];
        foreach ($rows as $row) {
            $byLabel[$row->label] = $row;
        }

        $this->assertSame(0, $byLabel['Main']->depth);
        $this->assertSame(1, $byLabel['INBOX']->depth);
        $this->assertSame(2, $byLabel['<b onclick="x">Plans']->depth);
        $this->assertSame(SpecialUse::Drafts, $byLabel['Drafts']->special);
        $this->assertSame(3, $byLabel['INBOX']->unseen);
        $this->assertFalse($byLabel['Work']->selectable);
        $this->assertTrue($byLabel['Work']->hasChildren);
        $this->assertSame('Drafts', $byLabel['Drafts']->toArray()['label']);
        $this->assertSame(NodeId::mailbox('a', 'INBOX'), NodeId::fromToken($byLabel['INBOX']->token()));
    }

    public function testSelectEscapesLabelsAndDisablesContainers(): void
    {
        $tree = $this->tree();
        $rows = TreeRows::build($tree, TreeView::of($tree)->withoutAccounts());

        $html = (new SelectRenderer(selected: [NodeId::mailbox('a', 'INBOX')], heading: 'Pick <one>'))->render($rows);

        $this->assertStringContainsString('<option value="">Pick &lt;one&gt;</option>', $html);
        $this->assertStringNotContainsString('<b>', $html);
        $this->assertStringContainsString('&lt;b onclick=&quot;x&quot;&gt;Plans', $html);
        $this->assertMatchesRegularExpression('/value="a%00INBOX" selected="selected">/', $html);
        $this->assertMatchesRegularExpression('/value="a%00Work" disabled="disabled">/', $html);
        $this->assertStringNotContainsString('value="a%00Work" disabled', (new SelectRenderer(containerSelect: true))->render($rows));
    }

    public function testSelectExcludesAndAbbreviatesInTheMiddle(): void
    {
        $tree = new Tree(new InMemoryTreePreferences());
        $tree->addAccount('a', 'Main');
        $tree->addEntries('a', [
            new FolderEntry(['A very long mailbox name indeed'], '/', subscribed: true),
            new FolderEntry(['Skip'], '/', subscribed: true),
        ]);
        $rows = TreeRows::build($tree, TreeView::of($tree)->withoutAccounts());

        $html = (new SelectRenderer(abbrev: 12, exclude: [NodeId::mailbox('a', 'Skip')]))->render($rows);

        $this->assertStringContainsString(';A ve...eed<', $html);
        $this->assertStringNotContainsString('Skip', $html);
    }

    public function testCliDrawsConnectorsAndCounts(): void
    {
        $tree = $this->tree();
        $rows = TreeRows::build(
            $tree,
            TreeView::of($tree),
            ['a' => new SpecialFolders(['drafts' => ['Drafts']])],
            fn(Node $n): ?int => $n->isInbox() ? 3 : null
        );

        $text = (new CliRenderer())->render($rows);

        $this->assertSame(
            "Main\n├── INBOX (3)\n├── Drafts [drafts]\n└── Work\n    └── <b onclick=\"x\">Plans\n",
            $text
        );
        $this->assertStringContainsString("|-- INBOX", (new CliRenderer(unicode: false))->render($rows));
    }

    public function testCliStripsTerminalEscapesFromLabels(): void
    {
        $tree = new Tree(new InMemoryTreePreferences());
        $tree->addAccount('a', 'Main');
        $tree->addEntries('a', [new FolderEntry(["evil\x1b[2Jname\x07"], '/', subscribed: true)]);

        $text = (new CliRenderer())->render(TreeRows::build($tree, TreeView::of($tree)));

        $this->assertStringNotContainsString("\x1b", $text);
        $this->assertStringNotContainsString("\x07", $text);
        $this->assertStringContainsString('evil?[2Jname?', $text);
    }

    public function testCliUsesColorFormatter(): void
    {
        $tree = $this->tree();
        $text = (new CliRenderer(new Color(Color::FORMAT_XTERM)))->render(TreeRows::build($tree, TreeView::of($tree)));

        $this->assertStringContainsString("\x1b[1mMain", $text);
    }
}

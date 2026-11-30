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

use Horde\Cli\Color;

/**
 * Renders rows as an indented text tree for terminals (box-drawing
 * connectors, bold unread counts, coloured special folders), using the
 * Horde\Cli\Color formatter. Returns the text; the caller does the output.
 *
 * Labels come from the server and are untrusted: control characters,
 * including escape sequences, are replaced before anything is printed.
 */
final readonly class CliRenderer
{
    /**
     * @param bool $unicode Use box-drawing characters instead of ASCII.
     */
    public function __construct(
        private Color $color = new Color(Color::FORMAT_NONE),
        private bool $unicode = true,
    ) {}

    /**
     * @param iterable<TreeRow> $rows In tree order, as TreeRows::build() returns them.
     */
    public function render(iterable $rows): string
    {
        $rows = is_array($rows) ? array_values($rows) : iterator_to_array($rows, false);
        [$branch, $last, $pipe, $blank] = $this->unicode
            ? ['├── ', '└── ', '│   ', '    ']
            : ['|-- ', '`-- ', '|   ', '    '];

        // Per depth: does a later sibling still follow, i.e. draw a pipe?
        $open = [];
        $out = '';
        foreach ($rows as $i => $row) {
            $isLast = true;
            for ($j = $i + 1; isset($rows[$j]) && $rows[$j]->depth >= $row->depth; $j++) {
                if ($rows[$j]->depth === $row->depth) {
                    $isLast = false;
                    break;
                }
            }
            $prefix = '';
            for ($d = 1; $d < $row->depth; $d++) {
                $prefix .= ($open[$d] ?? false) ? $pipe : $blank;
            }
            if ($row->depth > 0) {
                $prefix .= $isLast ? $last : $branch;
                $open[$row->depth] = !$isLast;
            }
            $out .= $prefix . $this->line($row) . "\n";
        }

        return $out;
    }

    private function line(TreeRow $row): string
    {
        $label = self::clean($row->label);
        $text = match (true) {
            $row->kind === NodeKind::Account => $this->color->bold($label),
            $row->special !== null => $this->color->color('cyan', $label),
            !$row->selectable => $this->color->color('darkgray', $label),
            default => $label,
        };
        if ($row->special !== null) {
            $text .= ' ' . $this->color->color('darkgray', '[' . $row->special->value . ']');
        }
        if (!$row->subscribed && $row->selectable) {
            $text .= ' ' . $this->color->color('darkgray', '(unsubscribed)');
        }
        if ($row->unseen) {
            $text .= ' ' . $this->color->bold('(' . $row->unseen . ')');
        }

        return $text;
    }

    private static function clean(string $text): string
    {
        return preg_replace('/[\x00-\x1f\x7f]|\xc2[\x80-\x9f]/', '?', $text) ?? '?';
    }
}

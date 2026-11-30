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
 * Renders rows as the options of an HTML select list (the folder picker,
 * legacy IMP_Tree_Flist). Immutable; every text is escaped.
 */
final readonly class SelectRenderer
{
    /**
     * @param int          $abbrev          Maximum label width incl. indentation; 0 = no limit.
     * @param bool         $containerSelect Allow containers and placeholders to be chosen.
     * @param string       $heading         Label of an empty-value first option; '' = none.
     * @param list<string> $selected        Node IDs to preselect.
     * @param list<string> $exclude         Node IDs to leave out.
     */
    public function __construct(
        private int $abbrev = 30,
        private bool $containerSelect = false,
        private string $heading = '',
        private array $selected = [],
        private array $exclude = [],
    ) {}

    /**
     * @param iterable<TreeRow> $rows
     */
    public function render(iterable $rows): string
    {
        $selected = array_fill_keys($this->selected, true);
        $exclude = array_fill_keys($this->exclude, true);
        $out = '';
        if ($this->heading !== '') {
            $out .= '<option value="">' . self::escape($this->heading) . "</option>\n";
        }
        foreach ($rows as $row) {
            if (isset($exclude[$row->nodeId])) {
                continue;
            }
            $selectable = $row->selectable || $this->containerSelect;
            $out .= '<option value="' . self::escape($row->token()) . '"'
                . (isset($selected[$row->nodeId]) ? ' selected="selected"' : '')
                . ($selectable ? '' : ' disabled="disabled"')
                . '>'
                . str_repeat('&nbsp;&nbsp;', $row->depth)
                . self::escape($this->abbreviate($row->label, $row->depth))
                . "</option>\n";
        }

        return $out;
    }

    private function abbreviate(string $label, int $depth): string
    {
        if ($this->abbrev <= 0) {
            return $label;
        }
        $max = max(4, $this->abbrev - $depth * 2);
        if (mb_strlen($label) <= $max) {
            return $label;
        }
        $keep = $max - 3;
        $left = intdiv($keep + 1, 2);

        return mb_substr($label, 0, $left) . '...' . mb_substr($label, -($keep - $left));
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

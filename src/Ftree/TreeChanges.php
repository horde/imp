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
 * The nodes added, changed and deleted since the last Tree::pullChanges().
 */
final readonly class TreeChanges
{
    /**
     * @param list<string> $added
     * @param list<string> $changed
     * @param list<string> $deleted
     */
    public function __construct(
        public array $added = [],
        public array $changed = [],
        public array $deleted = [],
    ) {}

    public function isEmpty(): bool
    {
        return $this->added === [] && $this->changed === [] && $this->deleted === [];
    }
}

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

namespace Horde\Imp\Search;

use Horde\Imap\Client\ImapSearchQuery;
use Horde\Imap\Client\SystemFlag;

/**
 * Matches messages that have (or lack) a system flag.
 */
final readonly class FlagCriterion
{
    public function __construct(
        public SystemFlag $flag,
        public bool $set = true,
    ) {}

    public function applyTo(ImapSearchQuery $query): ImapSearchQuery
    {
        return $query->flag($this->flag->value, $this->set);
    }
}

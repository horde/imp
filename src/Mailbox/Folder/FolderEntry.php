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

namespace Horde\Imp\Mailbox\Folder;

use InvalidArgumentException;

/**
 * One folder as reported by a Folders.
 *
 * The full mailbox name is prefix . implode(delimiter, parts). The prefix is
 * a personal-namespace prefix (e.g. "INBOX.") that does not form a hierarchy
 * level of its own; it is glued onto the first part.
 */
final readonly class FolderEntry
{
    /**
     * @param list<string> $parts  Display name per hierarchy level.
     */
    public function __construct(
        public array $parts,
        public ?string $delimiter = null,
        public string $prefix = '',
        public bool $subscribed = false,
        public bool $selectable = true,
        public bool $noInferiors = false,
        public ?ContainerKey $namespace = null,
    ) {
        if ($parts === []) {
            throw new InvalidArgumentException('A folder entry needs at least one name part');
        }
    }

    public function mailbox(): string
    {
        return $this->prefix . implode($this->delimiter ?? '', $this->parts);
    }
}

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

namespace Horde\Imp\Ftree\Operation;

/**
 * Outcome of a FolderOperation.
 */
final readonly class FolderOperationResult
{
    /**
     * @param string|null $nodeId The node the operation created or moved to,
     *                            null for operations that leave none.
     */
    public function __construct(public ?string $nodeId = null) {}
}

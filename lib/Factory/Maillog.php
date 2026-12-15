<?php

use Horde\Imp\ImpConfig;
use Horde\Injector\Injector;

/**
 * Copyright 2013-2026 Horde LLC (http://www.horde.org/)
 *
 * See the enclosed file LICENSE for license information (GPL). If you
 * did not receive this file, see http://www.horde.org/licenses/gpl.
 *
 * @category  Horde
 * @copyright 2013-2017 Horde LLC
 * @license   http://www.horde.org/licenses/gpl GPL
 * @package   IMP
 */

/**
 * A Horde_Injector based factory for the IMP_Maillog object.
 *
 * @author    Michael Slusarz <slusarz@horde.org>
 * @category  Horde
 * @copyright 2013-2017 Horde LLC
 * @license   http://www.horde.org/licenses/gpl GPL
 * @package   IMP
 */
class IMP_Factory_Maillog extends Horde_Core_Factory_Injector
{
    /**
     * Return the IMP_Maillog instance.
     *
     * @return IMP_Maillog  The singleton instance.
     */
    public function create(Horde_Injector|Injector $injector)
    {
        global $registry;

        $storage = [
            new IMP_Maillog_Storage_Mdnsent(),
        ];

        $config = $injector->get(ImpConfig::class);
        $driver = $config->get('maillog.driver', 'none');

        switch ($driver) {
            case 'history':
                $storage[] = new IMP_Maillog_Storage_History(
                    $injector->getInstance('Horde_History'),
                    $registry->getAuth()
                );
                break;

            case 'none':
            default:
                $storage[] = new IMP_Maillog_Storage_Null();
                break;
        }

        return new IMP_Maillog(
            new IMP_Maillog_Storage_Composite($storage)
        );
    }

}

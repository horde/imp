<?php

/**
 * Copyright 2010-2026 Horde LLC (http://www.horde.org/)
 *
 * See the enclosed file LICENSE for license information (GPL). If you
 * did not receive this file, see http://www.horde.org/licenses/gpl.
 *
 * @category  Horde
 * @copyright 2010-2017 Horde LLC
 * @license   http://www.horde.org/licenses/gpl GPL
 * @package   IMP
 */

use Horde\Imp\AppAuthMode;
use Horde\Imp\Ajax\FederatedUnsupportedException;

/**
 * Defines the AJAX interface for IMP.
 *
 * Global tasks:
 *   - msgload: (string) BUID of a message to load in the background (mailbox
 *              is located in 'mailbox' parameter).
 *   - poll: (string) The list of mailboxes to process (JSON encoded
 *           array; mailboxes are base64url encoded). If an empty array, polls
 *           all mailboxes.
 *
 * Global parameters (in viewport parameter):
 *   - force: (integer) If set, always return viewport information if changed.
 *
 * @author    Michael Slusarz <slusarz@horde.org>
 * @category  Horde
 * @copyright 2010-2017 Horde LLC
 * @license   http://www.horde.org/licenses/gpl GPL
 * @package   IMP
 */
class IMP_Ajax_Application extends Horde_Core_Ajax_Application
{
    /**
     * The IMP_Indices_Mailbox object based on form data.
     *
     * @var IMP_Indices_Mailbox
     */
    public $indices;

    /**
     * Queue object.
     *
     * @var IMP_Ajax_Queue
     */
    public $queue;

    /**
     * True if IMP is running with app_auth_mode = 'federated' (mailbox
     * accounts are not split into a privileged "main" account plus
     * "remote" accounts and every account is equal. IMP does not perform
     * its own application-level authentication). False (the default) is
     * the classic/traditional model.
     *
     * @see AppAuthMode
     * @var boolean
     */
    public $federated = false;

    /**
     */
    protected function _init()
    {
        global $injector, $registry;

        $registry->setTimeZone();

        $this->federated = $injector->get(AppAuthMode::class)->isFederated();

        $this->queue = $injector->getInstance('IMP_Ajax_Queue');

        switch ($registry->getView()) {
            case $registry::VIEW_BASIC:
            case $registry::VIEW_DYNAMIC:
                $this->addHandler('IMP_Ajax_Application_Handler_Common');
                $this->addHandler('IMP_Ajax_Application_Handler_Contacts');
                $this->addHandler('IMP_Ajax_Application_Handler_ComposeAttach');
                $this->addHandler('IMP_Ajax_Application_Handler_Draft');
                $this->addHandler('IMP_Ajax_Application_Handler_Dynamic');
                $this->addHandler('IMP_Ajax_Application_Handler_Mboxtoggle');
                $this->addHandler('IMP_Ajax_Application_Handler_Passphrase');
                $this->addHandler('IMP_Ajax_Application_Handler_Search');
                if (!$this->federated
                    && $injector->getInstance('IMP_Factory_Imap')->create()->access(IMP_Imap::ACCESS_REMOTE)) {
                    $this->addHandler('IMP_Ajax_Application_Handler_Remote');
                    $this->addHandler('IMP_Ajax_Application_Handler_RemotePrefs');
                }
                break;

            case $registry::VIEW_MINIMAL:
            case $registry::VIEW_SMARTMOBILE:
                $this->addHandler('IMP_Ajax_Application_Handler_Common');
                $this->addHandler('IMP_Ajax_Application_Handler_ComposeAttach');
                $this->addHandler('IMP_Ajax_Application_Handler_Dynamic');
                $this->addHandler('IMP_Ajax_Application_Handler_Draft')->disabled = [
                    'autoSaveDraft',
                    'saveTemplate',
                ];
                $this->addHandler('IMP_Ajax_Application_Handler_Smartmobile');
                break;
        }

        $this->addHandler('IMP_Ajax_Application_Handler_ImageUnblock');
        $this->addHandler('Horde_Core_Ajax_Application_Handler_Imple');
        $this->addHandler('Horde_Core_Ajax_Application_Handler_Prefs');

        /* Copy 'view' paramter to 'mailbox', because this is what
         * IMP_Indices_Mailbox expects. */
        if (isset($this->_vars->view)) {
            $this->_vars->mailbox = $this->_vars->view;
        }

        $this->indices = new IMP_Indices_Mailbox($this->_vars);

        /* Make sure the viewport entry is initialized. */
        $vp = isset($this->_vars->viewport)
            ? json_decode($this->_vars->viewport)
            : new stdClass();
        $this->_vars->viewport = new Horde_Support_ObjectStub($vp);

        /* GLOBAL TASKS */

        /* Check for global msgload task. */
        if (isset($this->_vars->msgload)) {
            $this->queue->message(
                $this->indices->mailbox->fromBuids([$this->_vars->msgload]),
                [
                    'peek' => true,
                    'preview' => true,
                ]
            );
        }

        /* Check for global poll task.
         *
         * Federated mode: An empty poll list traditionally means "poll
         * all mailboxes tracked by IMP_Ftree" which doesn't exist here.
         * Only honor an explicit mailbox list. Skip the whole-tree poll
         * until a federated-aware poll list exists. */
        if (isset($this->_vars->poll)) {
            $poll = json_decode($this->_vars->poll);
            if ($this->federated) {
                if (!empty($poll)) {
                    $this->queue->poll(IMP_Mailbox::formFrom($poll), true);
                }
            } else {
                $this->queue->poll(
                    empty($poll)
                        ? $injector->getInstance('IMP_Ftree')->poll->getPollList()
                        : IMP_Mailbox::formFrom($poll),
                    true
                );
            }
        }
    }

    /**
     */
    public function send()
    {
        $this->getTasks();
        parent::send();
    }

    /**
     * Get the list of tasks.
     *
     * @return array  Task list.
     */
    public function getTasks()
    {
        $this->queue->add($this);

        /* Convert viewport to output format. */
        $name = 'imp:viewport';
        if (isset($this->tasks->$name)) {
            $this->tasks->$name = $this->tasks->$name->toObject();
        }

        return $this->tasks;
    }

    /* Shared code between handlers. */

    /**
     * Guard an AJAX action that has no federated-mode implementation yet.
     *
     * Handlers whose backend behavior still depends on the legacy base
     * IMP_Imap (acquired via IMP_Factory_Imap::create()) call this at the top
     * of their federated path. In traditional mode it is a no-op. In federated
     * mode it throws a typed, correctly-attributed error instead of letting the
     * request fall through to legacy IMAP code, where IMP_Imap::__call() would
     * raise a Horde_Exception_AuthenticationFailure that the client renders as
     * a misleading session timeout.
     *
     * @param string $action  The AJAX action name, for the error message.
     *
     * @throws FederatedUnsupportedException  If running federated.
     */
    public function assertFederatedSupported($action)
    {
        if ($this->federated) {
            throw new FederatedUnsupportedException($action);
        }
    }

    /**
     * Initialize the objects needed to compose.
     *
     * @return object  Object with the following properties:
     *   - ajax: IMP_Ajax_Application_Compose object
     *   - compose: IMP_Compose object
     *   - contents: IMP_Contents object
     */
    public function initCompose()
    {
        global $injector;

        $ob = new stdClass();

        $ob->compose = $injector->getInstance('IMP_Factory_Compose')->create($this->_vars->imp_compose);
        $ob->ajax = new IMP_Ajax_Application_Compose($ob->compose, $this->_vars->type);

        if (!($ob->contents = $ob->compose->getContentsOb())
            && count($this->indices)) {
            $ob->contents = $injector->getInstance('IMP_Factory_Contents')->create($this->indices);
        }

        $this->queue->compose($ob->compose);

        return $ob;
    }

    /**
     * Check the UID validity of the mailbox.
     *
     * See the list of variables needed for viewPortData().
     */
    public function checkUidvalidity()
    {
        try {
            $this->indices->mailbox->uidvalid;
        } catch (IMP_Exception $e) {
            $this->addTask('viewport', $this->viewPortData(true));
        }
    }

    /**
     * Generate the information necessary for a ViewPort request from/to the
     * browser.
     *
     * Variables used (contained in 'viewport' object):
     *   - applyfilter
     *   - cache
     *   - cacheid
     *   - delhide
     *   - initial
     *   - qsearch
     *   - qsearchfield
     *   - qsearchfilter
     *   - qsearchflag
     *   - qsearchflagnot
     *   - qsearchmbox
     *   - rangeslice
     *   - sortby
     *   - sortdir
     *
     * @param boolean $change  True if cache information has changed.
     *
     * @return IMP_Ajax_Application_Viewport  Viewport data object.
     */
    public function viewPortData($change)
    {
        $args = [
            'change' => $change,
            'mbox' => strval($this->indices->mailbox),
        ];

        $params = [
            'applyfilter', 'cache', 'cacheid', 'delhide', 'initial', 'qsearch',
            'qsearchfield', 'qsearchfilter', 'qsearchflag', 'qsearchflagnot',
            'qsearchmbox', 'rangeslice', 'sortby', 'sortdir',
        ];

        $vp = $this->_vars->viewport;

        foreach ($params as $val) {
            $args[$val] = $vp->$val;
        }

        if ($vp->search || $args['initial']) {
            $args += [
                'after' => intval($vp->after),
                'before' => intval($vp->before),
            ];
        }

        if ($vp->search) {
            $search = json_decode($vp->search);
            $args += [
                'search_buid' => $search->buid ?? null,
                'search_unseen' => $search->unseen ?? null,
            ];
        } else {
            [$slice_start, $slice_end] = explode(':', $vp->slice, 2);
            $args += [
                'slice_start' => intval($slice_start),
                'slice_end' => intval($slice_end),
            ];
        }

        return $GLOBALS['injector']->getInstance('IMP_Ajax_Application_ListMessages')->listMessages($args);
    }

    /**
     * Determine if the cache information has changed.
     *
     * Variables used:
     *   - cacheid: (string) The browser (ViewPort) cache identifier.
     *   - forceUpdate: (integer) If 1, forces an update. Accepted at
     *                  either the top level (as sent by IMP.poll()) or
     *                  nested under 'viewport' as 'force'.
     *
     * @param boolean $rw  Open mailbox as READ+WRITE?
     *
     * @return boolean  True if the server state differs from the browser
     *                  state.
     */
    public function changed($rw = null)
    {
        /* Forced viewport return. Accept both the nested viewport->force
         * flag and the top-level forceUpdate flag: the dynamic view sends
         * forceUpdate=1 from IMP.poll(true) (e.g. the search_refresh
         * toolbar button) and IMP_Ajax_Application_Handler_Common::viewPort()
         * sets vars->forceUpdate after a sort change to re-run search
         * mailboxes. */
        if ($this->_vars->viewport->force || $this->_vars->forceUpdate) {
            return true;
        }

        if (!$this->_vars->viewport->cacheid) {
            return false;
        }

        /* We know we are going to be dealing with this mailbox, so select it
         * on the IMAP server (saves some STATUS calls). */
        if (!is_null($rw)) {
            try {
                $this->indices->mailbox->imp_imap->openMailbox($this->indices->mailbox, $rw ? Horde_Imap_Client::OPEN_READWRITE : Horde_Imap_Client::OPEN_AUTO);
            } catch (IMP_Imap_Exception $e) {
                $e->notify();
                return null;
            }
        }

        return ($this->indices->mailbox->cacheid_date != $this->_vars->viewport->cacheid);
    }

    /**
     * Setup environment for compose actions.
     *
     * Variables used:
     *   - bcc: (string) Bcc address to use.
     *   - bcc_ac: (string) Bcc address to use (autocompleter JSON data).
     *   - cc: (string) Cc address to use.
     *   - cc_ac: (string) Cc address to use (autocompleter JSON data).
     *   - composeCache: (string) The IMP_Compose cache identifier.
     *   - from: (string) From address to use.
     *   - from_ac: (string) From address to use (autocompleter JSON data).
     *   - identity: (integer) The identity to use
     *   - redirect_to: (string) To address to use (for redirect).
     *   - redirect_to_ac: (string) To address to use (for redirect)
     *                     (autocompleter JSON data).
     *   - to: (string) To address to use.
     *   - to_ac: (string) To address to use (autocompleter JSON data).
     *
     * @param string $action  AJAX action.
     *
     * @return array  An array with the following values:
     *   - (object) AJAX base return object (with action and success
     *     parameters defined).
     *   - (IMP_Compose) The IMP_Compose object for the message.
     *   - (array) The list of headers for the object.
     *   - (Horde_Prefs_Identity) The identity used for the composition.
     *
     * @throws Horde_Exception
     */
    public function composeSetup($action)
    {
        global $injector, $prefs;

        /* Set up identity. */
        $identity = $injector->getInstance('IMP_Identity');
        if (isset($this->_vars->identity)
            && !$prefs->isLocked('default_identity')) {
            $identity->setDefault($this->_vars->identity);
        }

        $addr = $this->getAddrFields();

        $headers = [
            /* Set up the From address based on the identity. */
            'from' => strval($identity->getFromLine(null, $this->_vars->from)),
            'to' => implode(',', $addr['to']['addr']),
            'cc' => implode(',', $addr['cc']['addr']),
            'bcc' => implode(',', $addr['bcc']['addr']),
            'redirect_to' => implode(',', $addr['redirect_to']['addr']),
            'subject' => $this->_vars->subject,
        ];

        $imp_compose = $injector->getInstance('IMP_Factory_Compose')->create($this->_vars->composeCache);

        $result = new stdClass();
        $result->action = $action;
        $result->success = 1;

        return [$result, $imp_compose, $headers, $identity];
    }

    /**
     * Return address field data from the browser form.
     *
     * @return array  Keys are header names, values are arrays with two keys:
     *   - addr: (array) List of addresses.
     *   - map: (boolean) If true, addr keys are autocomplete IDs.
     */
    public function getAddrFields()
    {
        $out = [];

        foreach (['to', 'cc', 'bcc', 'redirect_to'] as $val) {
            $data = $this->_vars->get($val);
            $data_ac = $this->_vars->get($val . '_ac');
            $tmp = [
                'addr' => [],
                'map' => false,
            ];

            if (strlen($data_ac)) {
                $tmp['map'] = true;
                foreach (json_decode($data_ac, true) as $val2) {
                    $tmp['addr'][$val2[1]] = $val2[0];
                }
            } else {
                $tmp['addr'] += is_array($data)
                    ? array_values($data)
                    : [$data];
            }

            $out[$val] = $tmp;
        }

        return $out;
    }

    /**
     * Processes delete message requests.
     * See the list of variables needed for viewPortData().
     *
     * @param IMP_Indices $indices  An indices object.
     * @param boolean $changed      If true, add full ViewPort information.
     * @param boolean $force        If true, forces addition of disappear
     *                              information.
     */
    public function deleteMsgs(IMP_Indices $indices, $changed, $force = false)
    {
        /* Search results may have been invalidated during deletion. */
        if (!$changed) {
            $changed = $this->changed(true);
        }

        /* Check if we need to update thread information. */
        if (!$changed) {
            $changed = ($this->indices->mailbox->getSort()->sortby == Horde_Imap_Client::SORT_THREAD);
        }

        /* Search BUIDs are session-synthetic and the result set is rebuilt
         * after mailbox mutations. Always refresh the viewport so moved/
         * deleted messages leave the search list instead of lingering with
         * an optimistic \Deleted appearance. */
        if (!$changed && $this->indices->mailbox->search) {
            $changed = true;
        }

        if ($changed) {
            $this->addTask('viewport', $this->viewPortData(true));
        } elseif (($indices instanceof IMP_Indices_Mailbox)
                  && ($force || $this->indices->mailbox->hideDeletedMsgs(true))) {
            $vp = new IMP_Ajax_Application_Viewport($this->indices->mailbox);
            $vp->disappear = $indices->buids[strval($this->indices->mailbox)];
            $this->addTask('viewport', $vp);
        }

        $this->queue->poll(array_keys($indices->indices()));
    }

    /**
     * Return the list of preview UIDs for the current index.
     *
     * @return array  List of objects. Each object has 2 properties: mbox and
     *                uid.
     */
    public function previewUids()
    {
        $buid = $this->indices->buids->getSingle();
        $uid = $this->indices->getSingle();

        $puids = [
            [
                'mbox' => $buid[0]->form_to,
                'uid' => $buid[1],
            ],
        ];

        if ($buid[0] != $uid[0]) {
            $puids[] = [
                'mbox' => $uid[0]->form_to,
                'uid' => $uid[1],
            ];
        }

        return $puids;
    }

}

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

/* Determine the base directories. */
if (!defined('IMP_BASE')) {
    define('IMP_BASE', realpath(__DIR__ . '/..'));
}

if (!defined('HORDE_BASE')) {
    /* If Horde does not live directly under the app directory, the HORDE_BASE
     * constant should be defined in config/horde.local.php. */
    if (file_exists(IMP_BASE . '/config/horde.local.php')) {
        include IMP_BASE . '/config/horde.local.php';
    } else {
        define('HORDE_BASE', realpath(IMP_BASE . '/..'));
    }
}

/* Load the Horde Framework core (needed to autoload
 * Horde_Registry_Application::). */
require_once HORDE_BASE . '/lib/core.php';

use Horde\Imp\AppAuthMode;
use Horde\Imp\Mailbox\MailboxAccountManager;
use Horde\Imp\Mailbox\MailboxAccountManagerFactory;
use Horde\Imp\Mailbox\MailboxCredentialSource;
use Horde\Imp\Mailbox\SessionCredentialSource;
use Horde\Imp\Mailbox\SiteAccountsProvider;
use Horde\Imp\Mailbox\SiteAccountsProviderFactory;
use Horde\Util\Variables;

/**
 * IMP application API.
 *
 * This file defines Horde's core API interface. Other core Horde libraries
 * can interact with IMP through this API.
 *
 * @author    Michael Slusarz <slusarz@horde.org>
 * @category  Horde
 * @copyright 2010-2017 Horde LLC
 * @license   http://www.horde.org/licenses/gpl GPL
 * @package   IMP
 */
class IMP_Application extends Horde_Registry_Application
{
    /**
     */
    public $auth = [
        'add',
        'authenticate',
        'list',
        'loginparams',
        'remove',
        'transparent',
    ];

    /**
     */
    public $features = [
        'dynamicView' => true,
        'notificationHandler' => true,
        'smartmobileView' => true,
    ];

    /**
     */
    public $version = '7.2.0';

    /**
     * Server key used in logged out session.
     *
     * @var string
     */
    protected $_oldserver = null;

    /**
     */
    public function appInitFailure($e)
    {
        global $injector;

        switch ($e->getCode()) {
            case Horde_Registry::AUTH_FAILURE:
                $injector->getInstance('IMP_Factory_Compose')->create()->sessionExpireDraft($injector->getInstance('Horde_Variables'));
                break;
        }
    }

    /**
     */
    protected function _bootstrap()
    {
        global $injector;

        /* Add IMP-specific factories. */
        $factories = [
            'IMP_AuthImap' => 'IMP_Factory_AuthImap',
            'IMP_Contacts' => 'IMP_Factory_Contacts',
            'IMP_Flags' => 'IMP_Factory_Flags',
            'IMP_Identity' => 'IMP_Factory_Identity',
            'IMP_Ftree' => 'IMP_Factory_Ftree',
            'IMP_Mail' => 'IMP_Factory_Mail',
            'IMP_Mail_Autoconfig' => 'IMP_Factory_MailAutoconfig',
            'IMP_Mailbox_SessionCache' => 'IMP_Factory_MailboxCache',
            'IMP_Maillog' => 'IMP_Factory_Maillog',
            'IMP_Pgp' => 'IMP_Factory_Pgp',
            'IMP_Prefs_Sort' => 'IMP_Factory_PrefsSort',
            'IMP_Quota' => 'IMP_Factory_Quota',
            'IMP_Search' => 'IMP_Factory_Search',
            'IMP_Sentmail' => 'IMP_Factory_Sentmail',
            'IMP_Smime' => 'IMP_Factory_Smime',
        ];

        foreach ($factories as $key => $val) {
            $injector->bindFactory($key, $val, 'create');
        }

        /* In federated mode IMP does not provide application authentication:
         * Horde identity comes from another mechanism (e.g. OIDC). Stop
         * advertising IMP as a mailbox auth driver. */
        $federated = $injector->get(AppAuthMode::class)->isFederated();
        if ($federated) {
            $this->auth = array_diff($this->auth, ['authenticate', 'transparent']);

            /* Federated Mode mailbox account layer. The account manager
             * resolves accounts from configured backends and hands out lazy
             * per-account connections. The credential source turns the
             * authenticated Horde session into a per-account mailbox
             * credential so getConnection() works without explicit
             * credentials. */
            $injector->bindFactory(
                SiteAccountsProvider::class,
                SiteAccountsProviderFactory::class,
                'create'
            );
            $injector->bindImplementation(
                MailboxCredentialSource::class,
                SessionCredentialSource::class
            );
            $injector->bindFactory(
                MailboxAccountManager::class,
                MailboxAccountManagerFactory::class,
                'create'
            );
        }

        /* Methods only available if admin config is set for this
         * server/login. Skipped in federated mode to avoid an eager IMAP
         * connection on every pushApp('imp'); the admin capabilities are
         * resolved per-account once an account is opened. */
        if (!$federated &&
            empty($injector->getInstance('IMP_Factory_Imap')->create()->config->admin)) {
            $this->auth = array_diff($this->auth, ['add', 'list', 'remove']);
        }

        /* Set exception handler to handle uncaught
         * Horde_Imap_Client_Exceptions. */
        set_exception_handler([$this, 'exceptionHandler']);
    }

    /**
     */
    protected function _authenticated()
    {
        global $injector;

        /* Federated mode does not have a "main" account which implies IMP application level authentication. */
        if ($injector->get(AppAuthMode::class)->isFederated()) {
            return;
        }

        IMP_Auth::authenticateCallback();
    }

    /**
     */
    public function logout()
    {
        global $injector;

        /* Clean up dangling IMP_Compose objects. */
        foreach ($injector->getInstance('IMP_Factory_Compose')->getAllObs() as $val) {
            $val->destroy('cancel');
        }

        /* Destroy any IMP_Mailbox_List cached entries, since they will not
         * be used in the next session. */
        $injector->getInstance('IMP_Factory_MailboxList')->expireAll();

        /* Grab the current server from the session to correctly populate
         * login form. */
        try {
            $this->_oldserver = $injector->getInstance('IMP_Factory_Imap')->create()->server_key;
        } catch (Exception $e) {
            $this->_oldserver = null;
        }
    }

    /**
     */
    public function getInitialPage()
    {
        return strval(IMP::getInitialPage()->url->setRaw(true));
    }

    /* Horde permissions. */

    /**
     */
    public function perms()
    {
        return $GLOBALS['injector']->getInstance('IMP_Perms')->perms();
    }

    /**
     */
    public function hasPermission($permission, $allowed, $opts = [])
    {
        return $GLOBALS['injector']->getInstance('IMP_Perms')->hasPermission($permission, $allowed, $opts);
    }

    /* Horde_Notification methods. */

    /**
     * Modifies the global notification handler.
     *
     * @param Horde_Notification_Handler $handler  A notification handler.
     */
    public function setupNotification(Horde_Notification_Handler $handler)
    {
        $handler->addDecorator(new IMP_Notification_Handler_Decorator_NewmailNotify());
        $handler->addType('status', 'imp.*', 'IMP_Notification_Event_Status');
    }

    /* Horde_Core_Auth_Application methods. */

    /**
     */
    public function authLoginParams()
    {
        $params = [];

        if ($GLOBALS['conf']['server']['server_list'] == 'shown') {
            $server_list = [];
            $selected = is_null($this->_oldserver)
                ? $GLOBALS['injector']->getInstance('Horde_Variables')->get('imp_server_key', IMP_Auth::getAutoLoginServer())
                : $this->_oldserver;

            foreach (IMP_Imap::loadServerConfig() as $key => $val) {
                $server_list[$key] = [
                    'name' => $val->name,
                    'selected' => ($selected == $key),
                ];
            }
            $params['imp_server_key'] = [
                'label' => _('Server'),
                'type' => 'select',
                'value' => $server_list,
            ];
        }

        /* Show selection of alternate views. */
        $js_code = [
            'HordeLogin.server_key_error' => _('Please choose a mail server.'),
        ];

        return [
            'js_code' => $js_code,
            'js_files' => [
                ['login.js', 'imp'],
            ],
            'params' => $params,
        ];
    }

    /**
     * @param array $credentials  Credentials of the user. Allowed keys:
     *                            'imp_server_key', 'password'.
     */
    public function authAuthenticate($userId, $credentials)
    {
        if (isset($credentials['server'])) {
            $server = $credentials['server'];
        } else {
            $server = empty($credentials['imp_server_key'])
                ? IMP_Auth::getAutoLoginServer()
                : $credentials['imp_server_key'];
        }

        IMP_Auth::authenticate([
            'password' => $credentials['password'],
            'server' => $server,
            'userId' => $userId,
        ]);
    }

    /**
     */
    public function authTransparent($auth_ob)
    {
        return IMP_Auth::transparent($auth_ob);
    }

    /**
     * @param array $credentials  An array of login credentials. For IMP,
     *                            this must contain a password entry.
     */
    public function authAddUser($userId, $credentials)
    {
        try {
            $GLOBALS['injector']->getInstance('IMP_AuthImap')->addUser($userId, $credentials);
        } catch (Exception $e) {
            throw new Horde_Auth_Exception($e);
        }
    }

    /**
     */
    public function authRemoveUser($userId)
    {
        try {
            $GLOBALS['injector']->getInstance('IMP_AuthImap')->removeUser($userId);
        } catch (Exception $e) {
            throw new Horde_Auth_Exception($e);
        }
    }

    /**
     */
    public function authUserList()
    {
        try {
            return $GLOBALS['injector']->getInstance('IMP_AuthImap')->listUsers();
        } catch (Exception $e) {
            throw new Horde_Auth_Exception($e);
        }
    }

    /* Topbar method. */

    /**
     */
    public function topbarCreate(
        Horde_Tree_Renderer_Base $tree,
        $parent = null,
        array $params = []
    ) {
        global $injector, $registry;

        if (IMP_Compose::canCompose()) {
            $clink = new IMP_Compose_Link();
            $tree->addNode([
                'id' => strval($parent) . 'compose',
                'parent' => $parent,
                'label' => _('New Message'),
                'expanded' => false,
                'params' => [
                    'icon' => Horde_Themes::img('compose.png'),
                    'url' => $clink->link()->setRaw(true),
                ],
            ]);
        }

        $imp_imap = $injector->getInstance('IMP_Factory_Imap')->create();
        if ($imp_imap->access(IMP_Imap::ACCESS_SEARCH)) {
            $onclick = null;
            switch ($registry->getView()) {
                case $registry::VIEW_DYNAMIC:
                    $url = Horde::url('dynamic.php', true)
                        ->add('page', 'mailbox')
                        ->setAnchor('search');
                    $onclick = 'if (window.ImpBase) { ImpBase.go(\'search\') }';
                    break;

                default:
                    $url = IMP_Basic_Search::url(['full' => true]);
                    break;
            }

            $tree->addNode([
                'id' => strval($parent) . 'search',
                'parent' => $parent,
                'label' => _('Search'),
                'expanded' => false,
                'params' => [
                    'icon' => Horde_Themes::img('search.png'),
                    'url' => $url,
                    'onclick' => $onclick,
                ],
            ]);
        }
    }

    /* Language change callback. */

    /**
     */
    public function changeLanguage()
    {
        global $injector;

        $injector->getInstance('IMP_Mailbox_SessionCache')->expire([
            IMP_Mailbox_SessionCache::CACHE_DISPLAY,
            IMP_Mailbox_SessionCache::CACHE_LABEL,
        ]);

        $injector->getInstance('IMP_Ftree')->init();
    }

    /* NoSQL methods. */

    /**
     */
    public function nosqlDrivers()
    {
        global $injector;

        $backends = [
            'Horde_Imap_Client_Cache_Backend_Mongo' => function () use ($injector) {
                $backend = $injector
                    ->getInstance('IMP_Factory_Imap')
                    ->create()
                    ->config
                    ->cache_params['backend'];
                if (isset($backend->backend)) {
                    return $backend->backend;
                }
            },
            'IMP_Sentmail_Mongo' => function () use ($injector) {
                return $injector->getInstance('IMP_Sentmail');
            },
        ];
        $out = [];

        foreach ($backends as $key => $func) {
            try {
                $val = $func();
                if ($val instanceof $key) {
                    $out[] = $val;
                }
            } catch (Horde_Exception $e) {
            }
        }

        return $out;
    }

    /* Download data. */

    /**
     * URL parameters:
     *   - actionID
     *
     * @throws IMP_Exception
     */
    public function download(Variables|Horde_Variables $vars)
    {
        global $injector, $registry;

        /* Check for an authenticated user. */
        if (!$registry->isAuthenticated(['app' => 'imp'])) {
            $e = new IMP_Exception(_('User is not authenticated.'));
            $e->logged = true;
            throw $e;
        }

        switch ($vars->actionID) {
            case 'download_all':
                $view_ob = new IMP_Contents_View(new IMP_Indices_Mailbox($vars));
                $view_ob->checkToken($vars);
                return $view_ob->downloadAll();

            case 'download_attach':
                $view_ob = new IMP_Contents_View(new IMP_Indices_Mailbox($vars));
                $view_ob->checkToken($vars);
                return $view_ob->downloadAttach($vars->id);

            case 'download_mbox':
                IMP_Contents_View::validateRequestToken($vars);
                $mlist = IMP_Mailbox::formFrom($vars->mbox_list);
                $mbox = $injector->getInstance('IMP_Mbox_Generate')->generate($mlist);
                $name = is_array($mlist)
                    ? reset($mlist)
                    : $mlist;

                switch ($vars->type) {
                    case 'mbox':
                        return [
                            'data' => $mbox,
                            'name' => $name . '.mbox',
                            'type' => 'text/plain; charset=UTF-8',
                        ];

                    case 'mboxzip':
                        try {
                            $zipStr = (new Horde\Compress\CompressFactory())->create('zip')->compressFiles([
                                [
                                    'data' => $mbox,
                                    'name' => $name . '.mbox',
                                ],
                            ]);
                            fclose($mbox);
                            $data = fopen('php://temp', 'r+');
                            fwrite($data, $zipStr);
                            rewind($data);
                        } catch (Horde\Compress\Exception $e) {
                            fclose($mbox);
                            throw $e;
                        }

                        return [
                            'data' => $data,
                            'name' => $name . '.zip',
                            'type' => 'application/zip',
                        ];
                }
                break;

            case 'download_render':
                $view_ob = new IMP_Contents_View(new IMP_Indices_Mailbox($vars));
                $view_ob->checkToken($vars);
                return $view_ob->downloadRender($vars->id, $vars->mode, $vars->ctype);

            case 'save_message':
                IMP_Contents_View::validateRequestToken($vars);
                $view_ob = new IMP_Contents_View(new IMP_Indices_Mailbox($vars));
                return $view_ob->saveMessage();
        }

        return [];
    }

    /* Exception handler. */

    /**
     * @todo Type hint with Throwable in H6.
     */
    public function exceptionHandler($e)
    {
        if ($e instanceof Horde_Imap_Client_Exception) {
            $e = new Horde_Exception_AuthenticationFailure(
                $e->getMessage(),
                Horde_Auth::REASON_MESSAGE
            );
        }

        Horde_ErrorHandler::fatal($e);
    }

}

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

namespace Horde\IMP\Test\Unit\Accounts;

use Horde\Core\Auth\HasCredentialsState;
use Horde\Core\Service\PrefsService;
use Horde\Core\Session\SessionAccess;
use Horde\Imp\Mailbox\CompositeCredentialSource;
use Horde\Imp\Mailbox\SessionCredentialSource;
use Horde\Imp\Mailbox\UserAccount\ConnectionTester;
use Horde\Imp\Mailbox\UserAccount\Legacy\LegacyRemoteAccountImporter;
use Horde\Imp\Mailbox\UserAccount\Legacy\LegacySecretUnsealer;
use Horde\Imp\Mailbox\UserAccount\Legacy\PrefsLegacyRemoteAccountSource;
use Horde\Imp\Mailbox\UserAccount\MailboxCredentialVault;
use Horde\Imp\Mailbox\UserAccount\PrefsUserMailboxAccountRepository;
use Horde\Imp\Mailbox\UserAccount\StoredLogin;
use Horde\Imp\Mailbox\UserAccount\UserAccountsProvider;
use Horde\Imp\Mailbox\UserAccount\UserMailboxAccount;
use Horde\Imp\Mailbox\UserAccount\UserMailboxAccounts;
use Horde_Crypt_Blowfish;
use Horde_Crypt_Blowfish_Pbkdf2;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
final class LegacyMigrationTest extends TestCase
{
    private array $prefs = [];
    private array $vault = [];
    private UserMailboxAccounts $accounts;
    private PrefsUserMailboxAccountRepository $repo;
    private LegacyRemoteAccountImporter $importer;
    private MailboxCredentialVault $vaultStub;

    protected function setUp(): void
    {
        $this->prefs = [];
        $this->vault = [];
        $prefs = new class ($this->prefs) implements PrefsService {
            public function __construct(private array &$data) {}
            public function getValue(string $uid, string $scope, string $key)
            {
                return $this->data[$uid][$scope][$key] ?? null;
            }
            public function setValue(string $uid, string $scope, string $key, $value): void
            {
                $this->data[$uid][$scope][$key] = $value;
            }
            public function deleteValue(string $uid, string $scope, string $key): void
            {
                unset($this->data[$uid][$scope][$key]);
            }
            public function getAllInScope(string $uid, string $scope): array
            {
                return $this->data[$uid][$scope] ?? [];
            }
            public function exists(string $uid, string $scope, string $key): bool
            {
                return isset($this->data[$uid][$scope][$key]);
            }
            public function isLocked(string $uid, string $scope, string $key): bool
            {
                return false;
            }
        };
        $this->vaultStub = new class ($this->vault) implements MailboxCredentialVault {
            public function __construct(private array &$data) {}
            public function get(string $userId, string $accountKey): ?StoredLogin
            {
                return $this->data[$userId][$accountKey] ?? null;
            }
            public function put(string $userId, string $accountKey, StoredLogin $login): void
            {
                $this->data[$userId][$accountKey] = $login;
            }
            public function delete(string $userId, string $accountKey): void
            {
                unset($this->data[$userId][$accountKey]);
            }
        };
        $this->repo = new PrefsUserMailboxAccountRepository($prefs);
        $this->accounts = new UserMailboxAccounts($this->repo, $this->vaultStub, $this->createStub(ConnectionTester::class));
        $this->importer = new LegacyRemoteAccountImporter(
            new PrefsLegacyRemoteAccountSource($prefs),
            $this->accounts,
            new LegacySecretUnsealer()
        );
    }

    /** Seals the way IMP_Remote_Account::login() did. */
    private function seal(string $secret, string $loginSecret): string
    {
        $pbkdf2 = new Horde_Crypt_Blowfish_Pbkdf2($loginSecret, 24);
        $blowfish = new Horde_Crypt_Blowfish(strval($pbkdf2), [
            'cipher' => 'cbc',
            'iv' => str_repeat("\0", Horde_Crypt_Blowfish::IV_LENGTH),
        ]);

        return base64_encode($pbkdf2->salt . "\0" . $blowfish->encrypt($secret));
    }

    /** @param list<array<string, mixed>> $configs */
    private function legacyPref(array $configs, bool $objectLayout = false): string
    {
        $out = 'a:' . count($configs) . ':{';
        foreach ($configs as $i => $config) {
            $json = json_encode($config);
            $out .= 'i:' . $i . ';' . ($objectLayout
                ? 'O:19:"IMP_Remote_Account":1:{i:0;s:' . strlen($json) . ':"' . $json . '";}'
                : 'C:19:"IMP_Remote_Account":' . strlen($json) . ':{' . $json . '}');
        }

        return $out . '}';
    }

    private function seedLegacy(bool $objectLayout = false): void
    {
        $this->prefs['alice']['imp']['remote'] = $this->legacyPref([
            [
                'id' => 'a1', 'label' => 'Old work', 'hostspec' => 'imap.example.com', 'port' => 993,
                'secure' => 'ssl', 'username' => 'a@x', 'type' => 1,
                'password_save' => $this->seal('s3cret', 'horde-pw'),
            ],
            ['id' => 'a2', 'hostspec' => 'pop.example.com', 'username' => 'p', 'type' => 2],
        ], $objectLayout);
    }

    public function testMigratesBothLayoutsWithPassword(): void
    {
        foreach ([false, true] as $objectLayout) {
            $this->setUp();
            $this->seedLegacy($objectLayout);
            $results = $this->importer->import('alice', 'horde-pw');

            $this->assertSame(['imported', 'imported'], array_column($results, 'status'));
            $this->assertSame(['migrated', 'none-saved'], array_column($results, 'secret'));
            $rows = $this->accounts->list('alice');
            $this->assertSame('Old work', $rows[0]['account']->getLabel());
            $this->assertSame('ssl', $rows[0]['account']->getSecure());
            $this->assertSame('pop3', $rows[1]['account']->getProtocol());
            $this->assertSame('pop.example.com', $rows[1]['account']->getLabel());
            $this->assertFalse($rows[1]['account']->getSecure());
            $this->assertSame('s3cret', $this->vault['alice'][$rows[0]['account']->getKey()]->password);
            $this->assertStringNotContainsString('s3cret', json_encode($this->prefs));
        }
    }

    public function testWrongLoginSecretImportsWithoutPassword(): void
    {
        $this->seedLegacy();
        $results = $this->importer->import('alice', 'not-the-password');

        $this->assertSame('unreadable', $results[0]['secret']);
        $key = $this->accounts->list('alice')[0]['account']->getKey();
        $this->assertSame('', $this->vault['alice'][$key]->password);
        $this->assertSame('a@x', $this->vault['alice'][$key]->username);
    }

    public function testRerunSkipsAndDryRunChangesNothing(): void
    {
        $this->seedLegacy();
        $dry = $this->importer->import('alice', 'horde-pw', true);
        $this->assertSame(['would-import', 'would-import'], array_column($dry, 'status'));
        $this->assertSame([], $this->accounts->list('alice'));

        $this->importer->import('alice', null);
        $again = $this->importer->import('alice', null);
        $this->assertSame(['skipped', 'skipped'], array_column($again, 'status'));
        $this->assertCount(2, $this->accounts->list('alice'));
        $this->assertNotSame('', $this->prefs['alice']['imp']['remote'], 'legacy pref untouched');
    }

    public function testProviderListsOnlyTheAuthenticatedUsersAccounts(): void
    {
        $this->accounts->add('alice', 'Work', 'h', null, 'tls', 'imap', new StoredLogin('u', 'p'));
        $this->accounts->add('bob', 'Other', 'h', null, 'tls', 'imap', new StoredLogin('u', 'p'));

        $session = $this->createStub(SessionAccess::class);
        $session->method('getAuthId')->willReturn('alice');
        $listed = (new UserAccountsProvider($this->repo, $session))->resolveAccounts();
        $this->assertSame(['Work'], array_map(fn($a) => $a->getLabel(), $listed));

        $anon = $this->createStub(SessionAccess::class);
        $anon->method('getAuthId')->willReturn(null);
        $this->assertSame([], (new UserAccountsProvider($this->repo, $anon))->resolveAccounts());
    }

    public function testCompositeUsesStoredLoginForUserAccounts(): void
    {
        $account = $this->accounts->import('alice', 'Imp', 'h', null, 'tls', 'imap', new StoredLogin('u', ''));
        $session = $this->createStub(SessionAccess::class);
        $session->method('getAuthId')->willReturn('alice');
        $source = new CompositeCredentialSource(
            new SessionCredentialSource($session, $this->createStub(\Horde\Core\Auth\AuthCredentialStore::class)),
            $this->vaultStub
        );

        $credential = $source->resolve($account);
        $this->assertSame(HasCredentialsState::NeverHad, $credential->getState());

        $this->accounts->setPassword('alice', 'Imp', 'pw');
        $this->assertSame(HasCredentialsState::Present, $credential->getState());
        $this->assertSame('u', $credential->getSaslCredentials()->authcid());
    }
}

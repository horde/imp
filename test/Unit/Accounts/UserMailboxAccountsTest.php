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

use Horde\Cli\Cli;
use Horde\Core\Service\PrefsService;
use Horde\Imp\Cli\Accounts\AccountsCli;
use Horde\Imp\Mailbox\UserAccount\ConnectionTester;
use Horde\Imp\Mailbox\UserAccount\MailboxCredentialVault;
use Horde\Imp\Mailbox\UserAccount\PrefsUserMailboxAccountRepository;
use Horde\Imp\Mailbox\UserAccount\StoredLogin;
use Horde\Imp\Mailbox\UserAccount\UserAccountException;
use Horde\Imp\Mailbox\UserAccount\UserMailboxAccount;
use Horde\Imp\Mailbox\UserAccount\UserMailboxAccounts;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
final class UserMailboxAccountsTest extends TestCase
{
    private array $prefs = [];
    private array $vault = [];
    /** @var list<StoredLogin> */
    public array $tested = [];
    public bool $loginOk = true;
    private UserMailboxAccounts $accounts;

    protected function setUp(): void
    {
        $this->prefs = [];
        $this->vault = [];
        $this->tested = [];
        $this->loginOk = true;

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
        $vault = new class ($this->vault) implements MailboxCredentialVault {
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
        $tester = new class ($this) implements ConnectionTester {
            public function __construct(private UserMailboxAccountsTest $test) {}
            public function test(string $userId, UserMailboxAccount $account, StoredLogin $login): void
            {
                $this->test->tested[] = $login;
                if (!$this->test->loginOk) {
                    throw new UserAccountException('Authentication failed');
                }
            }
        };

        $this->accounts = new UserMailboxAccounts(
            new PrefsUserMailboxAccountRepository($prefs),
            $vault,
            $tester
        );
    }

    private function add(string $name = 'Work'): UserMailboxAccount
    {
        return $this->accounts->add('alice', $name, 'imap.example.com', 993, 'ssl', 'imap', new StoredLogin('a@x', 'pw1'));
    }

    public function testAddListAndSecretsStayOutOfPrefs(): void
    {
        $account = $this->add();
        $rows = $this->accounts->list('alice');

        $this->assertCount(1, $rows);
        $this->assertSame('Work', $rows[0]['account']->getLabel());
        $this->assertSame('a@x', $rows[0]['username']);
        $this->assertSame('user_accounts:' . $account->getKey(), $account->getId());
        $this->assertStringNotContainsString('pw1', json_encode($this->prefs));
        $this->assertSame([], $this->accounts->list('bob'));
    }

    public function testNamesMustBeUnique(): void
    {
        $this->add();
        $this->expectException(UserAccountException::class);
        $this->add('work');
    }

    public function testRenameUsernameAndPassword(): void
    {
        $this->add();
        $this->accounts->rename('alice', 'Work', 'Office');
        $this->accounts->setUsername('alice', 'Office', 'b@x');
        $this->accounts->setPassword('alice', 'Office', 'pw2');

        $row = $this->accounts->list('alice')[0];
        $this->assertSame('Office', $row['account']->getLabel());
        $this->assertSame('b@x', $row['username']);
        $this->accounts->testConnect('alice', 'Office');
        $this->assertSame('pw2', $this->tested[0]->password);
        $this->assertSame('b@x', $this->tested[0]->username);
    }

    public function testDeleteRemovesLoginAndRecord(): void
    {
        $account = $this->add();
        $this->accounts->delete('alice', 'Work');

        $this->assertSame([], $this->accounts->list('alice'));
        $this->assertArrayNotHasKey($account->getKey(), $this->vault['alice'] ?? []);
    }

    public function testUnknownAccountAndFailedLogin(): void
    {
        try {
            $this->accounts->delete('alice', 'Nope');
            $this->fail('expected exception');
        } catch (UserAccountException) {
        }

        $this->add();
        $this->loginOk = false;
        $this->expectException(UserAccountException::class);
        $this->accounts->testConnect('alice', 'Work');
    }

    public function testTestConnectCanOverridePassword(): void
    {
        $this->add();
        $this->accounts->testConnect('alice', 'Work', 'other');
        $this->assertSame('other', $this->tested[0]->password);
    }

    public function testCliRunsCommandsAndReportsErrors(): void
    {
        $out = fopen('php://memory', 'w+');
        $cli = new AccountsCli(new Cli(['output' => $out]), $this->accounts, fn(string $p): string => 'sekrit');

        $this->assertSame(0, $cli->run(['--user', 'alice', 'add', 'Work', '--host', 'h', '--username', 'u']));
        $this->assertSame(0, $cli->run(['--user', 'alice', 'rename', 'Work', 'Home']));
        $this->assertSame(0, $cli->run(['--user', 'alice', 'test-connect', 'Home']));
        $this->assertSame(0, $cli->run(['--user', 'alice', 'list']));
        $this->assertSame(1, $cli->run(['--user', 'alice', 'delete', 'Gone', '--yes']));
        $this->assertSame(0, $cli->run(['--user', 'alice', 'delete', 'Home', '--yes']));
        $this->assertSame(2, $cli->run(['list']));

        rewind($out);
        $text = stream_get_contents($out);
        $this->assertStringContainsString('Home', $text);
        $this->assertStringContainsString('No account "Gone"', $text);
        $this->assertStringNotContainsString('sekrit', $text);
    }
}

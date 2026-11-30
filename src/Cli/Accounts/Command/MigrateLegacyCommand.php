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

namespace Horde\Imp\Cli\Accounts\Command;

use Horde\Argv\Option;
use Horde\Argv\Values;
use Horde\Imp\Cli\Accounts\AccountCommand;
use Horde\Imp\Cli\Accounts\CommandContext;
use Horde\Imp\Mailbox\UserAccount\Legacy\LegacyRemoteAccountImporter as Importer;

final class MigrateLegacyCommand extends AccountCommand
{
    public function getTitle(): string
    {
        return 'migrate-legacy';
    }

    public function getUsage(): string
    {
        return 'migrate-legacy [--dry-run] [--skip-passwords]: Copy the legacy "remote" pref accounts into the account store. '
            . 'Saved passwords are opened with the Horde login password of the user (prompted or --password-stdin). '
            . 'The legacy pref is not modified. Re-running skips accounts already copied.';
    }

    public function getOptionGroupOptions(): iterable
    {
        return [
            new Option('--dry-run', ['action' => 'store_true', 'dest' => 'dry_run', 'help' => 'Show what would be copied, change nothing']),
            new Option('--skip-passwords', ['action' => 'store_true', 'dest' => 'skip_passwords', 'help' => 'Copy connection data only. Set passwords later with set-password']),
        ];
    }

    public function run(CommandContext $context, Values $options, array $args): int
    {
        if ($context->importer === null) {
            $context->cli->writeln($context->cli->red('Legacy migration is not available.'));
            return 1;
        }

        $loginSecret = empty($options->skip_passwords)
            ? ($context->readSecret)('Horde login password of ' . $context->userId . ' (empty to skip saved passwords): ')
            : null;
        $dryRun = !empty($options->dry_run);

        $results = $context->importer->import($context->userId, $loginSecret, $dryRun);
        if ($results === []) {
            $context->cli->writeln('No legacy remote accounts found for user "' . $context->userId . '".');
            return 0;
        }

        $notes = [
            Importer::SECRET_MIGRATED => 'password migrated',
            Importer::SECRET_NONE => 'no saved password',
            Importer::SECRET_UNREADABLE => 'saved password could not be opened: set it with set-password',
        ];
        $counts = [];
        foreach ($results as $r) {
            $counts[$r['status']] = ($counts[$r['status']] ?? 0) + 1;
            $context->cli->writeln(sprintf(
                '%-12s %s%s',
                $r['status'],
                $r['label'],
                $r['status'] === Importer::SKIPPED ? ' (already present)' : ' - ' . $notes[$r['secret']]
            ));
        }
        $context->cli->writeln($context->cli->green(sprintf(
            '%d %s, %d skipped.',
            ($counts[Importer::IMPORTED] ?? 0) + ($counts[Importer::WOULD_IMPORT] ?? 0),
            $dryRun ? 'would be imported' : 'imported',
            $counts[Importer::SKIPPED] ?? 0
        )));

        return 0;
    }
}

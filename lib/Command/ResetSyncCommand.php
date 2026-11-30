<?php

declare(strict_types=1);

namespace OCA\Akomemo\Command;

use OCP\IDBConnection;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class ResetSyncCommand extends Command
{
    protected static $defaultName = 'akomemo:sync:reset';

    protected function configure(): void
    {
        $this
            ->setName('akomemo:sync:reset')
            ->setDescription('Reset Ako Memo sync state by truncating sync tables. Optionally only for a given Nextcloud user id.')
            ->addArgument('user_id', InputArgument::OPTIONAL, 'Only reset rows for this Nextcloud user id')
            ->addOption('all', null, InputOption::VALUE_NONE, 'Acknowledge resetting ALL users (required for global reset)')
            ->addOption('hard', null, InputOption::VALUE_NONE, 'Also drop and recreate the tables (dangerous; requires --all)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $userId = $input->getArgument('user_id');
        $hard = (bool)$input->getOption('hard');
        $all  = (bool)$input->getOption('all');

        // Validate mutually exclusive/required flags
        if ($userId && $all) {
            $output->writeln('<error>Provide either a user_id or --all, not both.</error>');
            return Command::FAILURE;
        }
        if (!$userId && !$all) {
            $output->writeln('<error>Refusing to reset all rows without --all. Specify a user_id or pass --all.</error>');
            return Command::FAILURE;
        }
        if ($hard && !$all) {
            $output->writeln('<error>--hard requires --all (it drops and recreates tables).</error>');
            return Command::FAILURE;
        }

        /** @var IDBConnection $conn */
        $conn = \OC::$server->get(IDBConnection::class);
        $prefix = method_exists($conn, 'getPrefix') ? $conn->getPrefix() : (string) \OC::$server->getConfig()->getSystemValue('dbtableprefix', 'oc_');
        $prefixedEntities = $prefix . 'akomemo_sync_entities';
        $prefixedDevices = $prefix . 'akomemo_sync_devices';
        $plainEntities = 'akomemo_sync_entities';
        $plainDevices = 'akomemo_sync_devices';
        $qb = $conn->getQueryBuilder();

        $conn->beginTransaction();
        try {
            if ($hard) {
                // Drop and recreate tables via plain SQL for portability
                $output->writeln('<comment>[akomemo] Performing HARD reset (drop & recreate tables)...</comment>');
                // Devices first due to potential FKs (though none defined yet)
                foreach ([$prefixedDevices, $prefixedEntities, $plainDevices, $plainEntities] as $table) {
                    $conn->executeStatement('DROP TABLE IF EXISTS ' . $table);
                }
                // Recreate minimal schema similar to migrations; keep SQL simple for SQLite/MySQL/Postgres
                $sqlEntities = <<<SQL
CREATE TABLE {$prefixedEntities} (
    id VARCHAR(64) NOT NULL,
    user_id VARCHAR(128) NOT NULL,
    entity_type VARCHAR(64) NOT NULL,
    data TEXT NOT NULL,
    last_modified BIGINT NOT NULL,
    last_modified_by VARCHAR(128) NOT NULL DEFAULT '',
    checksum VARCHAR(64) NOT NULL DEFAULT '',
    deleted SMALLINT NOT NULL DEFAULT 0,
    server_timestamp BIGINT NOT NULL,
    PRIMARY KEY (id, user_id)
)
SQL;
                $conn->executeStatement($sqlEntities);
                // Indexes
                $conn->executeStatement('CREATE INDEX IF NOT EXISTS amo_entities_cursor_idx ON ' . $prefixedEntities . ' (user_id, last_modified, id)');
                $conn->executeStatement('CREATE INDEX IF NOT EXISTS amo_entities_type_idx ON ' . $prefixedEntities . ' (user_id, entity_type)');

                $sqlDevices = <<<SQL
CREATE TABLE {$prefixedDevices} (
    user_id VARCHAR(128) NOT NULL,
    device_id VARCHAR(128) NOT NULL,
    device_name VARCHAR(255) NOT NULL DEFAULT '',
    platform VARCHAR(64) NOT NULL DEFAULT '',
    app_version VARCHAR(64) NOT NULL DEFAULT '',
    first_seen BIGINT NOT NULL,
    last_seen BIGINT NOT NULL,
    last_sync BIGINT NOT NULL,
    PRIMARY KEY (user_id, device_id)
)
SQL;
                $conn->executeStatement($sqlDevices);
                $conn->executeStatement('CREATE INDEX IF NOT EXISTS amo_devices_seen_idx ON ' . $prefixedDevices . ' (user_id, last_seen)');
            } else if (is_string($userId) && $userId !== '') {
                $output->writeln('<info>[akomemo] Resetting sync rows for user: ' . $userId . '</info>');
                $qb = $conn->getQueryBuilder();
                $qb->delete('akomemo_sync_entities')->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))->executeStatement();
                $qb = $conn->getQueryBuilder();
                $qb->delete('akomemo_sync_devices')->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))->executeStatement();
            } else { // --all acknowledged
                $output->writeln('<info>[akomemo] Resetting ALL sync rows (entities + devices)</info>');
                $qb = $conn->getQueryBuilder();
                $qb->delete('akomemo_sync_entities')->executeStatement();
                $qb = $conn->getQueryBuilder();
                $qb->delete('akomemo_sync_devices')->executeStatement();
                // Clean up any legacy non-prefixed tables if they exist
                foreach ([$plainEntities, $plainDevices] as $legacy) {
                    try {
                        $conn->executeStatement('DELETE FROM ' . $legacy);
                    } catch (\Throwable) {
                        // table may not exist; ignore
                    }
                }
            }
            $conn->commit();
        } catch (\Throwable $e) {
            $conn->rollBack();
            $output->writeln('<error>[akomemo] Reset failed: ' . $e->getMessage() . '</error>');
            return Command::FAILURE;
        }

        $output->writeln('<info>[akomemo] Reset complete.</info>');
        return Command::SUCCESS;
    }
}

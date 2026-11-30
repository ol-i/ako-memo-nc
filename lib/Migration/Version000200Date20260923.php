<?php

declare(strict_types=1);

namespace OCA\Akomemo\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Migration: sync sessions table.
 *
 * Extends the schema with the table for sync session tracking.
 * Each sync session bundles one coherent sync run
 * (push + pull + apply) together and enables:
 * - Traceable sync history
 * - Diagnostics per sync run
 * - Better error handling
 */
class Version000200Date20260923 extends SimpleMigrationStep
{

    public function preSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {}

    public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper
    {
        /** @var ISchemaWrapper $schema */
        $schema = $schemaClosure();

        // ===========================================================
        // Sync Sessions
        // ===========================================================
        if (!$schema->hasTable('akomemo_sync_sessions')) {
            $table = $schema->createTable('akomemo_sync_sessions');
            $table->addColumn('id', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('user_id', Types::STRING, ['length' => 128, 'notnull' => true]);
            $table->addColumn('device_id', Types::STRING, ['length' => 128, 'notnull' => true]);
            $table->addColumn('status', Types::STRING, ['length' => 32, 'notnull' => true, 'default' => 'created']);
            $table->addColumn('created_at', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
            $table->addColumn('updated_at', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
            $table->addColumn('completed_at', Types::BIGINT, ['notnull' => false, 'unsigned' => true]);
            $table->addColumn('error', Types::TEXT, ['notnull' => false]);
            $table->addColumn('pushed_count', Types::INTEGER, ['notnull' => true, 'default' => 0]);
            $table->addColumn('pulled_count', Types::INTEGER, ['notnull' => true, 'default' => 0]);
            $table->addColumn('applied_upserts', Types::INTEGER, ['notnull' => true, 'default' => 0]);
            $table->addColumn('applied_deletes', Types::INTEGER, ['notnull' => true, 'default' => 0]);
            $table->addColumn('applied_skipped', Types::INTEGER, ['notnull' => true, 'default' => 0]);
            $table->addColumn('conflicts', Types::INTEGER, ['notnull' => true, 'default' => 0]);
            $table->setPrimaryKey(['id']);
            $table->addIndex(['user_id', 'created_at'], 'akm_sessions_uid_created');
            $table->addIndex(['user_id', 'device_id'], 'akm_sessions_uid_device');
            $table->addIndex(['user_id', 'status'], 'akm_sessions_uid_status');
        }

        return $schema;
    }

    public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {}
}

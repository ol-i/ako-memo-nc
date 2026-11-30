<?php

declare(strict_types=1);

namespace OCA\Akomemo\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Initial migration: creates the complete relational schema of
 * Ako Memo app. Mirrors the SQLite structure of the Tauri app
 * (src-tauri/migrations/000100_ako_memo.sql), extended with user_id columns
 * for Nextcloud tenant isolation.
 *
 * Architecture principles:
 *   - The relational tables are the source of truth for the web client.
 *   - Sync with Tauri clients happens via the modified_at timestamps
 *     and the tombstone table (deletion propagation).
 *   - There is NO separate JSON blob table (akomemo_sync_entities) anymore.
 */
class Version000100Date20260903 extends SimpleMigrationStep
{

    public function preSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {}

    public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper
    {
        /** @var ISchemaWrapper $schema */
        $schema = $schemaClosure();

        // ===========================================================
        // Client
        // ===========================================================

        // ===========================================================
        // Topics (learning areas/subjects)
        // ===========================================================
        if (!$schema->hasTable('akomemo_topics')) {
            $table = $schema->createTable('akomemo_topics');
            $table->addColumn('id', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('user_id', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('created_at', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('modified_at', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('label', Types::STRING, ['length' => 255, 'notnull' => true, 'default' => '']);
            $table->addColumn('attributes', Types::TEXT, ['notnull' => true, 'default' => '{}']);
            $table->setPrimaryKey(['id']);
            $table->addIndex(['user_id'], 'akm_topics_uid');
            $table->addIndex(['user_id', 'modified_at'], 'akm_topics_uid_mod');
        }

        // ===========================================================
        // Tags
        // ===========================================================
        if (!$schema->hasTable('akomemo_tags')) {
            $table = $schema->createTable('akomemo_tags');
            $table->addColumn('id', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('user_id', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('created_at', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('modified_at', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('label', Types::STRING, ['length' => 255, 'notnull' => true, 'default' => '']);
            $table->addColumn('attributes', Types::TEXT, ['notnull' => true, 'default' => '{}']);
            $table->setPrimaryKey(['id']);
            $table->addIndex(['user_id'], 'akm_tags_uid');
            $table->addIndex(['user_id', 'modified_at'], 'akm_tags_uid_mod');
        }

        // ===========================================================
        // Templates (HTML/Markdown templates for card sides)
        // ===========================================================
        if (!$schema->hasTable('akomemo_templates')) {
            $table = $schema->createTable('akomemo_templates');
            $table->addColumn('id', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('user_id', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('created_at', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('modified_at', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('title', Types::STRING, ['length' => 255, 'notnull' => true]);
            $table->addColumn('body', Types::TEXT, ['notnull' => true]);
            $table->addColumn('type_code', Types::INTEGER, ['length' => 32, 'notnull' => true, 'default' => 0]);
            $table->setPrimaryKey(['id']);
            $table->addIndex(['user_id'], 'akm_tpl_uid');
            $table->addIndex(['user_id', 'modified_at'], 'akm_tpl_uid_mod');
        }

        // ===========================================================
        // Knowledge (flashcards)
        // ===========================================================
        if (!$schema->hasTable('akomemo_knowledges')) {
            $table = $schema->createTable('akomemo_knowledges');
            $table->addColumn('id', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('user_id', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('created_at', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('modified_at', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('topic_id', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('title', Types::STRING, ['length' => 512, 'notnull' => true, 'default' => '']);
            $table->addColumn('side_a', Types::TEXT, ['notnull' => true, 'default' => '']);
            $table->addColumn('side_b', Types::TEXT, ['notnull' => true, 'default' => '']);
            $table->addColumn('template_a_id', Types::STRING, ['length' => 64, 'notnull' => false]);
            $table->addColumn('template_b_id', Types::STRING, ['length' => 64, 'notnull' => false]);
            $table->addColumn('type_code', Types::INTEGER, ['notnull' => true, 'default' => 0]);
            $table->addColumn('status_code', Types::INTEGER, ['notnull' => true, 'default' => 0]);
            $table->setPrimaryKey(['id']);
            $table->addIndex(['user_id'], 'akm_know_uid');
            $table->addIndex(['user_id', 'topic_id'], 'akm_know_uid_topic');
            $table->addIndex(['user_id', 'modified_at'], 'akm_know_uid_mod');
        }

        // ===========================================================
        // Knowledge <-> Tag (M:N)
        // ===========================================================
        if (!$schema->hasTable('akomemo_knowledge_tags')) {
            $table = $schema->createTable('akomemo_knowledge_tags');
            $table->addColumn('knowledge_id', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('tag_id', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->setPrimaryKey(['knowledge_id', 'tag_id']);
            $table->addIndex(['tag_id'], 'akm_knowtag_tag');
        }

        // ===========================================================
        // Training (learning sessions)
        // ===========================================================
        if (!$schema->hasTable('akomemo_trainings')) {
            $table = $schema->createTable('akomemo_trainings');
            $table->addColumn('id', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('user_id', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('created_at', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('modified_at', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('title', Types::STRING, ['length' => 255, 'notnull' => true, 'default' => '']);
            $table->addColumn('algorithm_options', Types::TEXT, ['notnull' => false]);
            $table->addColumn('status_code', Types::INTEGER, ['notnull' => true, 'default' => 0]);
            $table->setPrimaryKey(['id']);
            $table->addIndex(['user_id'], 'akm_train_uid');
            $table->addIndex(['user_id', 'modified_at'], 'akm_train_uid_mod');
        }

        // ===========================================================
        // Training <-> Topic (M:N)
        // ===========================================================
        if (!$schema->hasTable('akomemo_training_topics')) {
            $table = $schema->createTable('akomemo_training_topics');
            $table->addColumn('training_id', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('topic_id', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->setPrimaryKey(['training_id', 'topic_id']);
        }

        // ===========================================================
        // Training <-> Tag (M:N)
        // ===========================================================
        if (!$schema->hasTable('akomemo_training_tags')) {
            $table = $schema->createTable('akomemo_training_tags');
            $table->addColumn('training_id', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('tag_id', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->setPrimaryKey(['training_id', 'tag_id']);
        }

        // ===========================================================
        // SM2 Records (SuperMemo-2 algorithm)
        // ===========================================================
        if (!$schema->hasTable('akomemo_sm2_records')) {
            $table = $schema->createTable('akomemo_sm2_records');
            $table->addColumn('id', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('user_id', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('created_at', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('modified_at', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('knowledge_id', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('mode', Types::INTEGER, ['notnull' => true, 'default' => 0]);
            $table->addColumn('interval', Types::INTEGER, ['notnull' => true, 'default' => 1]);
            $table->addColumn('repetition', Types::INTEGER, ['notnull' => true, 'default' => 0]);
            $table->addColumn('factor', Types::FLOAT, ['notnull' => true, 'default' => 2.5]);
            $table->addColumn('last_review', Types::STRING, ['length' => 64, 'notnull' => false]);
            $table->addColumn('next_due', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->setPrimaryKey(['id']);
            $table->addIndex(['user_id', 'knowledge_id'], 'akm_sm2_uid_know');
            $table->addIndex(['user_id', 'modified_at'], 'akm_sm2_uid_mod');
        }

        // ===========================================================
        // SM2 Record <-> Training (M:N)
        // ===========================================================
        if (!$schema->hasTable('akomemo_sm2_record_trainings')) {
            $table = $schema->createTable('akomemo_sm2_record_trainings');
            $table->addColumn('sm2_record_id', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('training_id', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->setPrimaryKey(['sm2_record_id', 'training_id']);
            $table->addIndex(['training_id'], 'akm_sm2rt_train');
        }

        // ===========================================================
        // SM2 Logs (review history)
        // ===========================================================
        if (!$schema->hasTable('akomemo_sm2_logs')) {
            $table = $schema->createTable('akomemo_sm2_logs');
            $table->addColumn('id', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('user_id', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('created_at', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('modified_at', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('sm2_record_id', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('grade', Types::INTEGER, ['notnull' => true]);
            $table->addColumn('start_time', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('stop_time', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->setPrimaryKey(['id']);
            $table->addIndex(['user_id', 'sm2_record_id'], 'akm_sm2log_uid_rec');
            $table->addIndex(['user_id', 'modified_at'], 'akm_sm2log_uid_mod');
        }

        // ===========================================================
        // FSRS Records (Free Spaced Repetition Scheduler)
        // ===========================================================
        if (!$schema->hasTable('akomemo_fsrs_records')) {
            $table = $schema->createTable('akomemo_fsrs_records');
            $table->addColumn('id', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('user_id', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('created_at', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('modified_at', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('knowledge_id', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('mode', Types::INTEGER, ['notnull' => true, 'default' => 0]);
            $table->addColumn('due', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('stability', Types::FLOAT, ['notnull' => true, 'default' => 0.0]);
            $table->addColumn('difficulty', Types::FLOAT, ['notnull' => true, 'default' => 0.0]);
            $table->addColumn('elapsed_days', Types::INTEGER, ['notnull' => true, 'default' => 0]);
            $table->addColumn('scheduled_days', Types::INTEGER, ['notnull' => true, 'default' => 0]);
            $table->addColumn('learning_steps', Types::INTEGER, ['notnull' => true, 'default' => 0]);
            $table->addColumn('repetition', Types::INTEGER, ['notnull' => true, 'default' => 0]);
            $table->addColumn('lapses', Types::INTEGER, ['notnull' => true, 'default' => 0]);
            $table->addColumn('status_code', Types::INTEGER, ['notnull' => true, 'default' => 0]);
            $table->addColumn('last_review', Types::STRING, ['length' => 64, 'notnull' => false]);
            $table->addColumn('suspended', Types::BOOLEAN, ['notnull' => true, 'default' => false]);
            $table->setPrimaryKey(['id']);
            $table->addIndex(['user_id', 'knowledge_id'], 'akm_fsrs_uid_know');
            $table->addIndex(['user_id', 'modified_at'], 'akm_fsrs_uid_mod');
        }

        // ===========================================================
        // FSRS Record <-> Training (M:N)
        // ===========================================================
        if (!$schema->hasTable('akomemo_fsrs_record_trainings')) {
            $table = $schema->createTable('akomemo_fsrs_record_trainings');
            $table->addColumn('fsrs_record_id', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('training_id', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->setPrimaryKey(['fsrs_record_id', 'training_id']);
            $table->addIndex(['training_id'], 'akm_fsrsrt_train');
        }

        // ===========================================================
        // FSRS Logs (review history)
        // ===========================================================
        if (!$schema->hasTable('akomemo_fsrs_logs')) {
            $table = $schema->createTable('akomemo_fsrs_logs');
            $table->addColumn('id', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('user_id', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('created_at', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('modified_at', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('fsrs_record_id', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('rating', Types::INTEGER, ['notnull' => true]);
            $table->addColumn('status_code', Types::INTEGER, ['notnull' => true]);
            $table->addColumn('due', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('stability', Types::FLOAT, ['notnull' => true]);
            $table->addColumn('difficulty', Types::FLOAT, ['notnull' => true]);
            $table->addColumn('elapsed_days', Types::INTEGER, ['notnull' => true]);
            $table->addColumn('last_elapsed_days', Types::INTEGER, ['notnull' => true]);
            $table->addColumn('scheduled_days', Types::INTEGER, ['notnull' => true]);
            $table->addColumn('learning_steps', Types::INTEGER, ['notnull' => true]);
            $table->addColumn('review', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('duration', Types::INTEGER, ['notnull' => true]);
            $table->addColumn('start_time', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('stop_time', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->setPrimaryKey(['id']);
            $table->addIndex(['user_id', 'fsrs_record_id'], 'akm_fsrslog_uid_rec');
            $table->addIndex(['user_id', 'modified_at'], 'akm_fsrslog_uid_mod');
        }

        // ===========================================================
        // Leitner Records (Leitner box system)
        // ===========================================================
        if (!$schema->hasTable('akomemo_leitner_records')) {
            $table = $schema->createTable('akomemo_leitner_records');
            $table->addColumn('id', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('user_id', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('created_at', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('modified_at', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('knowledge_id', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('mode', Types::INTEGER, ['notnull' => true, 'default' => 0]);
            $table->addColumn('box_no', Types::INTEGER, ['notnull' => true, 'default' => 0]);
            $table->addColumn('last_reviewed', Types::STRING, ['length' => 64, 'notnull' => false]);
            $table->addColumn('next_due', Types::STRING, ['length' => 64, 'notnull' => false]);
            $table->setPrimaryKey(['id']);
            $table->addIndex(['user_id', 'knowledge_id'], 'akm_leit_uid_know');
            $table->addIndex(['user_id', 'modified_at'], 'akm_leit_uid_mod');
        }

        // ===========================================================
        // Leitner Record <-> Training (M:N)
        // ===========================================================
        if (!$schema->hasTable('akomemo_leitner_record_trainings')) {
            $table = $schema->createTable('akomemo_leitner_record_trainings');
            $table->addColumn('leitner_record_id', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('training_id', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->setPrimaryKey(['leitner_record_id', 'training_id']);
            $table->addIndex(['training_id'], 'akm_leitrt_train');
        }

        // ===========================================================
        // Leitner Logs (review history)
        // ===========================================================
        if (!$schema->hasTable('akomemo_leitner_logs')) {
            $table = $schema->createTable('akomemo_leitner_logs');
            $table->addColumn('id', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('user_id', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('created_at', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('modified_at', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('leitner_record_id', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('knew', Types::INTEGER, ['notnull' => true]);
            $table->addColumn('start_time', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('stop_time', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->setPrimaryKey(['id']);
            $table->addIndex(['user_id', 'leitner_record_id'], 'akm_leitlog_uid_rec');
            $table->addIndex(['user_id', 'modified_at'], 'akm_leitlog_uid_mod');
        }




        // ===========================================================
        // Sync Server
        // ===========================================================

        // ===========================================================
        // Tombstones (deletion propagation for sync)
        // ===========================================================
        if (!$schema->hasTable('akomemo_tombstones')) {
            $table = $schema->createTable('akomemo_tombstones');
            $table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
            $table->addColumn('user_id', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('created_at', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('modified_at', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('entity_id', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('entity_type', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->setPrimaryKey(['id']);
            $table->addIndex(['user_id', 'entity_type', 'entity_id'], 'akm_tomb_uid_type_eid');
            $table->addIndex(['user_id', 'modified_at'], 'akm_tomb_uid_mod');
        }

        // ===========================================================
        // Sync entities (LMW protocol)
        // ===========================================================
        if (!$schema->hasTable('akomemo_sync_entities')) {
            $table = $schema->createTable('akomemo_sync_entities');
            $table->addColumn('id', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('user_id', Types::STRING, ['length' => 128, 'notnull' => true]);
            $table->addColumn('entity_type', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('data', Types::TEXT, ['notnull' => true]);
            $table->addColumn('last_modified', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
            $table->addColumn('last_modified_by', Types::STRING, ['length' => 128, 'notnull' => true, 'default' => '']);
            $table->addColumn('checksum', Types::STRING, ['length' => 64, 'notnull' => true, 'default' => '']);
            $table->addColumn('deleted', Types::SMALLINT, ['notnull' => true, 'unsigned' => true, 'default' => 0]);
            $table->addColumn('server_timestamp', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
            $table->setPrimaryKey(['id', 'user_id']);
            $table->addIndex(['user_id', 'last_modified', 'id'], 'amo_entities_cursor_idx');
            $table->addIndex(['user_id', 'entity_type'], 'amo_entities_type_idx');
        }

        // ===========================================================
        // Sync devices (device reference for the sync protocol)
        // ===========================================================
        if (!$schema->hasTable('akomemo_sync_devices')) {
            $table = $schema->createTable('akomemo_sync_devices');
            $table->addColumn('user_id', Types::STRING, ['length' => 128, 'notnull' => true]);
            $table->addColumn('device_id', Types::STRING, ['length' => 128, 'notnull' => true]);
            $table->addColumn('device_name', Types::STRING, ['length' => 255, 'notnull' => true, 'default' => '']);
            $table->addColumn('platform', Types::STRING, ['length' => 64, 'notnull' => true, 'default' => '']);
            $table->addColumn('app_version', Types::STRING, ['length' => 64, 'notnull' => true, 'default' => '']);
            $table->addColumn('first_seen', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
            $table->addColumn('last_seen', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
            $table->addColumn('last_sync', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
            $table->setPrimaryKey(['user_id', 'device_id']);
            $table->addIndex(['user_id', 'last_seen'], 'amo_devices_seen_idx');
        }

        return $schema;
    }

    public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {}
}

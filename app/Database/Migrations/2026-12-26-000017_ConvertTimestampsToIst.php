<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * One-time conversion of existing UTC system action/log timestamps
 * (recorded before appTimezone was switched from UTC to Asia/Kolkata)
 * into Indian Standard Time (+05:30 / +330 minutes).
 *
 * Intentionally leaves manually entered future schedule columns
 * (events.start_date, events.end_date, event_rounds.start_date, etc.) untouched.
 */
class ConvertTimestampsToIst extends Migration
{
    public function up()
    {
        $tableColumns = [
            'users'                       => ['email_verified_at', 'last_login_at', 'last_activity_at', 'created_at', 'updated_at', 'deleted_at'],
            'user_roles'                  => ['created_at'],
            'user_sessions'               => ['last_activity_at', 'expires_at', 'created_at'],
            'login_logs'                  => ['created_at'],
            'audit_logs'                  => ['created_at'],
            'colleges'                    => ['created_at', 'updated_at', 'deleted_at'],
            'system_settings'             => ['updated_at'],
            'permissions'                 => ['created_at'],
            'role_permissions'            => ['created_at'],
            'user_permissions'            => ['created_at', 'updated_at'],
            'events'                      => ['results_published_at', 'created_at', 'updated_at', 'deleted_at'],
            'event_rounds'                => ['created_at', 'updated_at'],
            'registrations'               => ['approved_at', 'created_at', 'updated_at'],
            'teams'                       => ['created_at', 'updated_at'],
            'team_members'                => ['joined_at'],
            'participant_profiles'        => ['created_at', 'updated_at'],
            'kyc_documents'               => ['verified_at', 'created_at', 'updated_at'],
            'project_submissions'         => ['submitted_at', 'locked_at', 'reopened_at', 'created_at', 'updated_at'],
            'submission_versions'         => ['created_at'],
            'submission_files'            => ['created_at'],
            'judge_assignments'           => ['assigned_at', 'completed_at', 'draft_saved_at', 'ai_generated_at', 'recused_at'],
            'evaluation_scores'           => ['created_at', 'updated_at'],
            'evaluation_feedback'         => ['submitted_at', 'created_at', 'updated_at'],
            'evaluation_locks'            => ['locked_at', 'reopened_at', 'created_at', 'updated_at'],
            'result_calculations'         => ['created_at', 'updated_at'],
            'result_approvals'            => ['approved_at', 'published_at', 'created_at', 'updated_at'],
            'result_change_logs'          => ['created_at'],
            'laboratories'                => ['created_at', 'updated_at'],
            'laboratory_allocations'      => ['allocated_at', 'created_at', 'updated_at'],
            'allocation_history'          => ['created_at'],
            'notifications'               => ['read_at', 'created_at'],
            'notification_delivery_logs'  => ['created_at'],
            'chatbot_conversations'       => ['created_at'],
            'chatbot_threads'             => ['last_message_at', 'created_at', 'updated_at'],
            'chat_messages'               => ['created_at'],
            'certificates'                => ['issued_at', 'revoked_at', 'created_at', 'updated_at'],
            'certificate_verification_logs' => ['verified_at'],
            'event_passes'                => ['issued_at', 'checked_in_at', 'created_at', 'updated_at'],
            'event_checkins'              => ['checked_in_at'],
            'pass_verification_logs'      => ['verified_at'],
            'event_expenses'              => ['created_at', 'updated_at'],
            'file_upload_records'         => ['created_at'],
        ];

        $this->db->query("SET time_zone = '+05:30'");

        foreach ($tableColumns as $table => $columns) {
            if (! $this->db->tableExists($table)) {
                continue;
            }
            $fields = array_flip($this->db->getFieldNames($table));
            foreach ($columns as $col) {
                if (! isset($fields[$col])) {
                    continue;
                }
                $this->db->query(
                    "UPDATE `{$table}` SET `{$col}` = DATE_ADD(`{$col}`, INTERVAL 330 MINUTE) WHERE `{$col}` IS NOT NULL"
                );
            }
        }
    }

    public function down()
    {
        // One-time historical UTC -> IST normalization
    }
}

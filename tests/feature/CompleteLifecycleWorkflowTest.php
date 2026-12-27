<?php

namespace Tests\Feature;

use App\Services\PermissionService;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Database;

/**
 * End-to-End Integration Test:
 * Event Creation -> Student Registration -> KYC Approval & Gate Pass ->
 * Project Submission -> College President Assigns Submission to Judge ->
 * Blind Judge Evaluation & Lock -> Automated Result Calculation & Publication ->
 * Digital Winner Certificate Generation & Public QR Verification.
 */
class CompleteLifecycleWorkflowTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private function actingSession(int $userId, string $roleName, ?int $collegeId, string $name, string $email): array
    {
        return [
            'auth_logged_in'     => true,
            'auth_user_id'       => $userId,
            'auth_role'          => $roleName,
            'auth_role_display'  => ucwords(str_replace('_', ' ', $roleName)),
            'auth_college_id'    => $collegeId,
            'auth_name'          => $name,
            'auth_email'         => $email,
            'auth_last_activity' => time(),
        ];
    }

    public function testFullCompetitionLifecycleFromRegistrationToVerifiedCertificate(): void
    {
        $origEnvDb    = $_ENV['database.tests.database'] ?? null;
        $origServerDb = $_SERVER['database.tests.database'] ?? null;
        $_ENV['database.tests.database']    = 'drishya_events';
        $_SERVER['database.tests.database'] = 'drishya_events';
        \CodeIgniter\Config\Factories::reset('config');
        $ref = new \ReflectionProperty(Database::class, 'instances');
        $ref->setAccessible(true);
        $instances = $ref->getValue();
        unset($instances['tests']);
        $ref->setValue(null, $instances);

        try {
            $db = Database::connect('default');
            $db->initialize();
        } catch (\Throwable $e) {
            $this->markTestSkipped('MySQL unavailable: ' . $e->getMessage());
            return;
        }

        $suffix = (string) time() . '_' . random_int(100, 999);
        $now    = date('Y-m-d H:i:s');

        $rolesByName = [];
        foreach ($db->table('roles')->select('id, name')->get()->getResultArray() as $r) {
            $rolesByName[$r['name']] = (int) $r['id'];
        }

        // Assert College President role has Judge Assignment & Rubric permissions seeded
        $permSvc = new PermissionService($db);

        $created = [
            'colleges'    => [],
            'users'       => [],
            'events'      => [],
            'rubrics'     => [],
            'teams'       => [],
            'submissions' => [],
        ];

        try {
            $db->table('colleges')->insert([
                'name'       => "Host Innovation College {$suffix}",
                'code'       => "HST{$suffix}",
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $collegeHost = (int) $db->insertID();
            $created['colleges'][] = $collegeHost;

            $db->table('colleges')->insert([
                'name'       => "External Jury College {$suffix}",
                'code'       => "EXT{$suffix}",
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $collegeExt = (int) $db->insertID();
            $created['colleges'][] = $collegeExt;

            $insertUser = static function (string $roleName, ?int $colId, string $name, string $tag) use ($db, $rolesByName, $suffix, $now, &$created): array {
                $email = "e2e_{$tag}_{$suffix}@example.test";
                $db->table('users')->insert([
                    'role_id'           => $rolesByName[$roleName],
                    'college_id'        => $colId,
                    'name'              => $name,
                    'email'             => $email,
                    'username'          => "u_{$tag}_{$suffix}",
                    'password_hash'     => password_hash('SecretPass123!', PASSWORD_BCRYPT),
                    'is_active'         => 1,
                    'email_verified_at' => $now,
                    'created_at'        => $now,
                    'updated_at'        => $now,
                ]);
                $id = (int) $db->insertID();
                $created['users'][] = $id;
                return ['id' => $id, 'name' => $name, 'email' => $email];
            };

            $president = $insertUser('college_president', $collegeHost, "President E2E {$suffix}", 'pres');
            $student   = $insertUser('student', $collegeHost, "Student SecretName {$suffix}", 'stud');
            $judgeExt  = $insertUser('judge', $collegeExt, "Judge External {$suffix}", 'jext');
            $judgeSame = $insertUser('judge', $collegeHost, "Judge SameCollege {$suffix}", 'jsame');

            PermissionService::clearCache();
            $this->assertTrue($permSvc->userHasPermission($president['id'], 'judges.assign'));
            $this->assertTrue($permSvc->userHasPermission($president['id'], 'rubrics.view'));
            $this->assertTrue($permSvc->userHasPermission($president['id'], 'results.publish'));
            $this->assertTrue($permSvc->userHasPermission($president['id'], 'certificates.issue'));

            // 1. President creates rubric + criteria, then creates an Open Event
            $db->table('evaluation_rubrics')->insert([
                'title'           => "E2E Rubric {$suffix}",
                'is_template'     => 0,
                'total_max_marks' => 100,
                'created_by'      => $president['id'],
                'created_at'      => $now,
                'updated_at'      => $now,
            ]);
            $rubricId = (int) $db->insertID();
            $created['rubrics'][] = $rubricId;

            $db->table('rubric_criteria')->insert([
                'rubric_id'      => $rubricId,
                'criterion_name' => 'Innovation',
                'max_marks'      => 50,
                'weightage'      => 50,
                'sort_order'     => 1,
                'created_at'     => $now,
                'updated_at'     => $now,
            ]);
            $crit1 = (int) $db->insertID();

            $db->table('rubric_criteria')->insert([
                'rubric_id'      => $rubricId,
                'criterion_name' => 'Technical Execution',
                'max_marks'      => 50,
                'weightage'      => 50,
                'sort_order'     => 2,
                'created_at'     => $now,
                'updated_at'     => $now,
            ]);
            $crit2 = (int) $db->insertID();

            $db->table('events')->insert([
                'college_id'            => $collegeHost,
                'created_by'            => $president['id'],
                'title'                 => "E2E Summit {$suffix}",
                'slug'                  => "e2e-summit-{$suffix}",
                'description'           => 'Automated full lifecycle competition verification event.',
                'event_type'            => 'hackathon',
                'venue'                 => 'Innovation Center',
                'start_date'            => date('Y-m-d H:i:s', strtotime('-1 hour')),
                'end_date'              => date('Y-m-d H:i:s', strtotime('+3 days')),
                'registration_start'    => date('Y-m-d H:i:s', strtotime('-2 days')),
                'registration_deadline' => date('Y-m-d H:i:s', strtotime('+1 day')),
                'max_participants'      => 100,
                'is_team_event'         => 1,
                'min_team_size'         => 1,
                'max_team_size'         => 4,
                'total_rounds'          => 1,
                'status'                => 'registration_open',
                'is_active'             => 1,
                'created_at'            => $now,
                'updated_at'            => $now,
            ]);
            $eventId = (int) $db->insertID();
            $created['events'][] = $eventId;

            $db->table('event_settings')->insert([
                'event_id'                   => $eventId,
                'auto_approve_registration'  => 0,
                'require_kyc'                => 1,
                'auto_generate_pass'         => 1,
                'anonymous_evaluation'       => 1,
                'score_aggregation_method'   => 'average',
                'tie_breaker_rule'           => 'final_round_score',
                'updated_at'                 => $now,
            ]);

            $db->table('event_rounds')->insert([
                'event_id'            => $eventId,
                'round_number'        => 1,
                'round_name'          => 'Final Evaluation Round',
                'start_date'          => date('Y-m-d H:i:s', strtotime('-1 hour')),
                'end_date'            => date('Y-m-d H:i:s', strtotime('+2 days')),
                'submission_deadline' => date('Y-m-d H:i:s', strtotime('+1 day')),
                'max_marks'           => 100,
                'weightage'           => 100,
                'judges_required'     => 1,
                'is_final_round'      => 1,
                'rubric_id'           => $rubricId,
                'status'              => 'active',
                'created_at'          => $now,
                'updated_at'          => $now,
            ]);
            $roundId = (int) $db->insertID();

            // 2. Student registers with a new Team via controller route
            $studSess = $this->actingSession($student['id'], 'student', $collegeHost, $student['name'], $student['email']);
            $regResp  = $this->withSession($studSess)->post("student/events/register/{$eventId}", [
                csrf_token()        => csrf_hash(),
                'registration_type' => 'team',
                'team_mode'         => 'create',
                'team_name'         => "SecretTeam Phoenix {$suffix}",
            ]);
            $regResp->assertRedirect();

            $regRow = $db->table('registrations')->where(['event_id' => $eventId, 'user_id' => $student['id']])->get()->getRowArray();
            $this->assertNotNull($regRow);
            $this->assertSame('pending', $regRow['approval_status']);
            if (! empty($regRow['team_id'])) {
                $created['teams'][] = (int) $regRow['team_id'];
            }

            // 3. President approves Registration & KYC -> auto generates QR Event Pass
            $presSess = $this->actingSession($president['id'], 'college_president', $collegeHost, $president['name'], $president['email']);
            $appResp  = $this->withSession($presSess)->post("teacher/participants/approve/{$regRow['id']}", [
                csrf_token() => csrf_hash(),
                'return_to'  => "teacher/workflow?event_id={$eventId}",
            ]);
            $appResp->assertRedirectTo(base_url("teacher/workflow?event_id={$eventId}"));

            $regAfter = $db->table('registrations')->where('id', (int) $regRow['id'])->get()->getRowArray();
            $this->assertSame('approved', $regAfter['approval_status']);
            $passRow = $db->table('event_passes')->where('registration_id', (int) $regRow['id'])->get()->getRowArray();
            $this->assertNotNull($passRow, 'Approving registration must auto-generate QR Event Pass.');

            // 4. Student submits a project repository & description
            $subResp = $this->withSession($studSess)->post('student/submissions/store', [
                csrf_token()          => csrf_hash(),
                'event_id'            => $eventId,
                'round_id'            => $roundId,
                'project_title'       => "Sentinel Grid AI {$suffix}",
                'problem_statement'   => 'Automate event judging cleanly.',
                'proposed_solution'   => 'Blind evaluation pipeline with audit trail.',
                'project_description' => 'Full stack blind hackathon judging and automation platform prototype.',
                'github_repo_url'     => "https://github.com/example/sentinel-{$suffix}",
            ]);
            $subResp->assertRedirect();

            $subRow = $db->table('project_submissions')->where(['event_id' => $eventId, 'round_id' => $roundId, 'user_id' => $student['id']])->get()->getRowArray();
            $this->assertNotNull($subRow);
            $created['submissions'][] = (int) $subRow['id'];

            // 5A. President opens Workflow Pipeline & Submissions console cleanly
            $wfView = $this->withSession($presSess)->get("teacher/workflow?event_id={$eventId}");
            $wfView->assertOK();
            $wfView->assertSee($subRow['anonymous_eval_code']);
            $wfView->assertSee('Assign');

            // 5B. Same-college Judge is blocked cleanly by COI Guard
            $coiResp = $this->withSession($presSess)->post('teacher/judges/assign', [
                csrf_token()    => csrf_hash(),
                'judge_user_id' => $judgeSame['id'],
                'submission_id' => $subRow['id'],
                'return_to'     => "teacher/workflow?event_id={$eventId}",
            ]);
            $coiResp->assertRedirectTo(base_url("teacher/workflow?event_id={$eventId}"));
            $this->assertSame(0, $db->table('judge_assignments')->where(['submission_id' => $subRow['id'], 'judge_user_id' => $judgeSame['id']])->countAllResults());

            // 5C. President assigns submission to impartial External Judge
            $assignResp = $this->withSession($presSess)->post('teacher/judges/assign', [
                csrf_token()    => csrf_hash(),
                'judge_user_id' => $judgeExt['id'],
                'submission_id' => $subRow['id'],
                'return_to'     => "teacher/workflow?event_id={$eventId}",
            ]);
            $assignResp->assertRedirectTo(base_url("teacher/workflow?event_id={$eventId}"));

            $assignRow = $db->table('judge_assignments')->where(['submission_id' => $subRow['id'], 'judge_user_id' => $judgeExt['id']])->get()->getRowArray();
            $this->assertNotNull($assignRow);
            $this->assertSame('assigned', $assignRow['assignment_status']);

            // 6. Judge opens blind evaluation form (MUST NEVER expose student, team, or college identity!)
            $judgeSess = $this->actingSession($judgeExt['id'], 'judge', $collegeExt, $judgeExt['name'], $judgeExt['email']);
            $evalGet   = $this->withSession($judgeSess)->get("judge/evaluate/{$assignRow['id']}");
            $evalGet->assertOK();
            $evalGet->assertSee($subRow['anonymous_eval_code']);
            $evalGet->assertDontSee("Student SecretName {$suffix}");
            $evalGet->assertDontSee("SecretTeam Phoenix {$suffix}");
            $evalGet->assertDontSee("Host Innovation College {$suffix}");

            // Judge submits & locks scores (46 + 48 = 94 / 100)
            $evalPost = $this->withSession($judgeSess)->post("judge/evaluate/{$assignRow['id']}", [
                csrf_token()       => csrf_hash(),
                'action_mode'      => 'lock',
                'marks'            => [$crit1 => '46', $crit2 => '48'],
                'overall_feedback' => 'Excellent architecture and clean live execution.',
                'is_shortlisted'   => '1',
            ]);
            $evalPost->assertRedirect();

            $lockedAssign = $db->table('judge_assignments')->where('id', (int) $assignRow['id'])->get()->getRowArray();
            $this->assertSame('submitted', $lockedAssign['assignment_status']);

            // President cannot remove a locked judge evaluation
            $unassignBlocked = $this->withSession($presSess)->post("teacher/judges/unassign/{$assignRow['id']}", [
                csrf_token() => csrf_hash(),
                'return_to'  => "teacher/workflow?event_id={$eventId}",
            ]);
            $unassignBlocked->assertRedirect();
            $this->assertSame(1, $db->table('judge_assignments')->where('id', (int) $assignRow['id'])->countAllResults());

            // 7. President calculates & publishes results
            $calcResp = $this->withSession($presSess)->post("teacher/results/calculate/{$eventId}", [
                csrf_token() => csrf_hash(),
                'return_to'  => "teacher/workflow?event_id={$eventId}",
            ]);
            $calcResp->assertRedirectTo(base_url("teacher/workflow?event_id={$eventId}"));

            $calcRow = $db->table('result_calculations')->where('event_id', $eventId)->where('round_id IS NULL', null, false)->get()->getRowArray();
            $this->assertNotNull($calcRow);
            $this->assertSame(94.0, (float) $calcRow['weighted_score']);
            $this->assertSame(1, (int) $calcRow['rank_position']);

            $pubResp = $this->withSession($presSess)->post("teacher/results/publish/{$eventId}", [
                csrf_token() => csrf_hash(),
                'return_to'  => "teacher/workflow?event_id={$eventId}",
            ]);
            $pubResp->assertRedirectTo(base_url("teacher/workflow?event_id={$eventId}"));

            $pubRow = $db->table('published_results')->where(['event_id' => $eventId, 'user_id' => $student['id']])->get()->getRowArray();
            $this->assertNotNull($pubRow);
            $this->assertSame('first', $pubRow['award_category']);

            // Student can now view published marks & rank
            $studResults = $this->withSession($studSess)->get('student/results');
            $studResults->assertOK();
            $studResults->assertSee('94');

            // 8. President generates Winner & Participation Certificates -> Public QR Verification returns VALID
            $certResp = $this->withSession($presSess)->post("certificates/generate/{$eventId}", [
                csrf_token() => csrf_hash(),
                'return_to'  => "teacher/workflow?event_id={$eventId}",
            ]);
            $certResp->assertRedirectTo(base_url("teacher/workflow?event_id={$eventId}"));

            $certRow = $db->table('certificates')->where(['event_id' => $eventId, 'user_id' => $student['id']])->get()->getRowArray();
            $this->assertNotNull($certRow);
            $this->assertSame('first_place', $certRow['category']);

            $studCerts = $this->withSession($studSess)->get('student/certificates');
            $studCerts->assertOK();
            $studCerts->assertSee($certRow['certificate_uid']);

            $verifyPage = $this->get('verify-certificate?uid=' . urlencode($certRow['certificate_uid']));
            $verifyPage->assertOK();
            $verifyPage->assertSee('VALID CERTIFICATE');
            $verifyPage->assertSee($student['name']);
        } finally {
            if ($created['events'] !== []) {
                $db->table('certificate_verification_logs')->whereIn('certificate_id', function ($b) use ($created) {
                    return $b->select('id')->from('certificates')->whereIn('event_id', $created['events']);
                })->delete();
                $db->table('certificates')->whereIn('event_id', $created['events'])->delete();
                $db->table('published_results')->whereIn('event_id', $created['events'])->delete();
                $db->table('result_approvals')->whereIn('event_id', $created['events'])->delete();
                $db->table('result_calculations')->whereIn('event_id', $created['events'])->delete();
                $db->table('result_change_logs')->whereIn('event_id', $created['events'])->delete();
                $db->table('event_passes')->whereIn('event_id', $created['events'])->delete();
                $db->table('notifications')->whereIn('event_id', $created['events'])->delete();
            }
            if ($created['submissions'] !== []) {
                $db->table('evaluation_scores')->whereIn('submission_id', $created['submissions'])->delete();
                $db->table('evaluation_feedback')->whereIn('submission_id', $created['submissions'])->delete();
                $db->table('evaluation_locks')->whereIn('assignment_id', function ($b) use ($created) {
                    return $b->select('id')->from('judge_assignments')->whereIn('submission_id', $created['submissions']);
                })->delete();
                $db->table('judge_assignments')->whereIn('submission_id', $created['submissions'])->delete();
                $db->table('submission_versions')->whereIn('submission_id', $created['submissions'])->delete();
                $db->table('repository_snapshots')->whereIn('submission_id', $created['submissions'])->delete();
                $db->table('project_submissions')->whereIn('id', $created['submissions'])->delete();
            }
            if ($created['events'] !== []) {
                $db->table('registrations')->whereIn('event_id', $created['events'])->delete();
                if ($created['teams'] !== []) {
                    $db->table('team_members')->whereIn('team_id', $created['teams'])->delete();
                    $db->table('teams')->whereIn('id', $created['teams'])->delete();
                }
                $db->table('event_rounds')->whereIn('event_id', $created['events'])->delete();
                $db->table('event_settings')->whereIn('event_id', $created['events'])->delete();
                $db->table('events')->whereIn('id', $created['events'])->delete();
            }
            if ($created['rubrics'] !== []) {
                $db->table('rubric_criteria')->whereIn('rubric_id', $created['rubrics'])->delete();
                $db->table('evaluation_rubrics')->whereIn('id', $created['rubrics'])->delete();
            }
            if ($created['users'] !== []) {
                $db->table('audit_logs')->whereIn('user_id', $created['users'])->delete();
                $db->table('notifications')->whereIn('user_id', $created['users'])->delete();
                $db->table('users')->whereIn('id', $created['users'])->delete();
            }
            if ($created['colleges'] !== []) {
                $db->table('colleges')->whereIn('id', $created['colleges'])->delete();
            }
            if ($origEnvDb !== null) {
                $_ENV['database.tests.database'] = $origEnvDb;
            }
            if ($origServerDb !== null) {
                $_SERVER['database.tests.database'] = $origServerDb;
            }
            \CodeIgniter\Config\Factories::reset('config');
            $ref = new \ReflectionProperty(Database::class, 'instances');
            $ref->setAccessible(true);
            $instances = $ref->getValue();
            unset($instances['tests']);
            $ref->setValue(null, $instances);
        }
    }
}

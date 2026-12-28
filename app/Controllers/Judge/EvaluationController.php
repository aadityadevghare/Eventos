<?php

namespace App\Controllers\Judge;

use App\Controllers\BaseController;
use App\Models\EvaluationRubricModel;
use App\Models\EventRoundModel;
use App\Models\JudgeAssignmentModel;
use App\Models\ProjectSubmissionModel;
use App\Models\UserModel;
use App\Services\JudgeCopilotService;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

class EvaluationController extends BaseController
{
    protected JudgeAssignmentModel $judgeAssignmentModel;
    protected EvaluationRubricModel $rubricModel;
    protected EventRoundModel $roundModel;
    protected ProjectSubmissionModel $submissionModel;

    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);
        $this->judgeAssignmentModel = new JudgeAssignmentModel($this->db);
        $this->rubricModel          = new EvaluationRubricModel($this->db);
        $this->roundModel           = new EventRoundModel($this->db);
        $this->submissionModel      = new ProjectSubmissionModel($this->db);
    }

    public function index(): string
    {
        $assignments = $this->judgeAssignmentModel->getBlindAssignmentsForJudge($this->currentUserId());

        return $this->appTemplate('judge/evaluations', [
            'pageTitle'    => 'Blind Evaluation Queue',
            'pageSubtitle' => 'Evaluate assigned projects anonymously using interactive rubrics, AI Copilot & shortlist tools',
            'assignments'  => $assignments,
        ]);
    }

    public function evaluate(int $assignmentId)
    {
        $judgeId    = $this->currentUserId();
        $assignment = $this->judgeAssignmentModel->getBlindAssignmentDetail($assignmentId, $judgeId);

        if (! $assignment) {
            return redirect()->to(base_url('judge/evaluations'))->with('error', 'Evaluation assignment not found or unauthorized.');
        }

        $rubricId = $assignment['rubric_id'] ?: $this->rubricModel->getDefaultTemplateId();
        $criteria = $rubricId ? $this->rubricModel->getCriteria((int) $rubricId) : [];

        $existingScores = $this->judgeAssignmentModel->getExistingScoresMap($assignmentId);
        $feedback       = $this->judgeAssignmentModel->getFeedbackByAssignment($assignmentId);
        $lock           = $this->judgeAssignmentModel->getLockByAssignment($assignmentId);
        $isRecused      = $assignment['assignment_status'] === 'recused';
        $isLocked       = ($lock && (int) $lock['is_locked'] === 1) || $assignment['assignment_status'] === 'submitted' || $isRecused;
        $files          = $this->submissionModel->getFilesForSubmission((int) $assignment['submission_id'], true);
        $labLocations   = $this->judgeAssignmentModel->getAnonymizedLabLocations($assignmentId, $judgeId);

        $copilotData = null;
        if (! empty($assignment['ai_copilot_summary'])) {
            $decoded = json_decode((string) $assignment['ai_copilot_summary'], true);
            if (is_array($decoded)) {
                $copilotData = $decoded;
            }
        }

        return $this->appTemplate('judge/evaluate_form', [
            'pageTitle'         => 'Blind Evaluation: ' . $assignment['anonymous_eval_code'],
            'pageSubtitle'      => $assignment['event_title'] . ' — ' . $assignment['round_name'],
            'assignment'        => $assignment,
            'criteria'          => $criteria,
            'existingScores'    => $existingScores,
            'feedback'          => $feedback,
            'isLocked'          => $isLocked,
            'isRecused'         => $isRecused,
            'files'             => $files,
            'labLocations'      => $labLocations,
            'copilotData'       => $copilotData,
            'nominationOptions' => JudgeAssignmentModel::NOMINATION_OPTIONS,
        ]);
    }

    public function submit(int $assignmentId)
    {
        $judgeId    = $this->currentUserId();
        $assignment = $this->judgeAssignmentModel->findForJudge($assignmentId, $judgeId);

        if (! $assignment) {
            return redirect()->to(base_url('judge/evaluations'))->with('error', 'Unauthorized evaluation assignment.');
        }

        $lock = $this->judgeAssignmentModel->getLockByAssignment($assignmentId);
        if (($lock && (int) $lock['is_locked'] === 1) || in_array($assignment['assignment_status'], ['submitted', 'recused'], true)) {
            $this->audit->log('evaluation.tamper_blocked', 'security', "Blocked modification attempt on locked evaluation assignment #{$assignmentId}", 'judge_assignments', $assignmentId);
            return redirect()->to(base_url('judge/evaluate/' . $assignmentId))->with('error', 'This evaluation is locked or recused and cannot be edited unless reopened by an authorized coordinator.');
        }

        $subRow = $this->submissionModel->find((int) $assignment['submission_id']);
        if ($subRow && ($subRow['president_verification_status'] ?? 'pending') === 'rejected') {
            return redirect()->to(base_url('judge/evaluate/' . $assignmentId))->with('error', 'This submission was returned for revision by the College President and cannot be evaluated until re-verified.');
        }

        $mode     = strtolower((string) ($this->request->getPost('action_mode') ?: 'lock'));
        $isDraft  = ($mode === 'draft');
        $round    = $this->roundModel->find((int) $assignment['round_id']);
        $rubricId = ($round['rubric_id'] ?? null) ?: $this->rubricModel->getDefaultTemplateId();
        $criteria = $rubricId ? $this->rubricModel->getCriteria((int) $rubricId) : [];

        if ($criteria === []) {
            return redirect()->back()->with('error', 'No scoring rubric criteria configured for this round.');
        }

        $postedMarks   = $this->request->getPost('marks') ?? [];
        $postedRemarks = $this->request->getPost('remarks') ?? [];
        $totalScore    = 0.0;
        $scoreRows     = [];
        $now           = date('Y-m-d H:i:s');

        foreach ($criteria as $c) {
            $cid = (int) $c['id'];
            $hasValue = isset($postedMarks[$cid]) && $postedMarks[$cid] !== '';

            if (! $hasValue) {
                if ($isDraft) {
                    continue;
                }
                return redirect()->back()->withInput()->with('error', 'Please enter marks for all evaluation criteria before locking.');
            }

            $val = (float) $postedMarks[$cid];
            $max = (float) $c['max_marks'];
            if ($val < 0 || $val > $max) {
                return redirect()->back()->withInput()->with('error', "Marks for {$c['criterion_name']} must be between 0 and {$max}.");
            }

            $totalScore += $val;
            $scoreRows[] = [
                'assignment_id' => $assignmentId,
                'event_id'      => (int) $assignment['event_id'],
                'round_id'      => (int) $assignment['round_id'],
                'submission_id' => (int) $assignment['submission_id'],
                'judge_user_id' => $judgeId,
                'criterion_id'  => $cid,
                'marks_awarded' => round($val, 2),
                'max_marks'     => $max,
                'remarks'       => trim((string) ($postedRemarks[$cid] ?? '')),
                'created_at'    => $now,
                'updated_at'    => $now,
            ];
        }

        $nomination = trim((string) $this->request->getPost('nomination_tag'));
        if ($nomination !== '' && ! in_array($nomination, JudgeAssignmentModel::NOMINATION_OPTIONS, true)) {
            $nomination = '';
        }

        $metaUpdates = [
            'is_shortlisted' => $this->request->getPost('is_shortlisted') ? 1 : 0,
            'nomination_tag' => $nomination !== '' ? $nomination : null,
            'pitch_notes'    => trim((string) $this->request->getPost('pitch_notes')),
        ];

        $fbPayload = [
            'assignment_id'    => $assignmentId,
            'submission_id'    => (int) $assignment['submission_id'],
            'round_id'         => (int) $assignment['round_id'],
            'judge_user_id'    => $judgeId,
            'overall_feedback' => trim((string) $this->request->getPost('overall_feedback')),
            'suggestions'      => trim((string) $this->request->getPost('suggestions')),
            'strengths'        => trim((string) $this->request->getPost('strengths')),
            'improvements'     => trim((string) $this->request->getPost('improvements')),
            'total_score'      => round($totalScore, 2),
            'submitted_at'     => $isDraft ? null : $now,
            'updated_at'       => $now,
        ];

        if ($isDraft) {
            $this->judgeAssignmentModel->saveDraftEvaluation($assignmentId, $scoreRows, $fbPayload, $metaUpdates, $now);
            $this->audit->log('evaluation.save_draft', 'evaluations', "Judge saved draft evaluation assignment #{$assignmentId} (Current Sum: {$totalScore})", 'judge_assignments', $assignmentId);
            return redirect()->to(base_url('judge/evaluate/' . $assignmentId))->with('success', 'Draft evaluation saved cleanly. You can continue scoring before locking.');
        }

        $this->judgeAssignmentModel->submitAndLockEvaluation($assignmentId, $scoreRows, $fbPayload, $lock, $now, $metaUpdates);

        $this->audit->log('evaluation.submit_lock', 'evaluations', "Judge submitted & locked evaluation assignment #{$assignmentId} (Total: {$totalScore})", 'judge_assignments', $assignmentId);

        $oversightIds = (new UserModel($this->db))->getEventOversightRecipients((int) $assignment['event_id']);
        $this->notifier->sendBulk(
            $oversightIds,
            'Judge Evaluation Locked',
            'A judge locked blind evaluation (' . round($totalScore, 2) . ' pts) for assignment #' . $assignmentId . '.',
            'evaluation',
            (int) $assignment['event_id'],
            '/teacher/workflow?event_id=' . (int) $assignment['event_id']
        );

        return redirect()->to(base_url('judge/evaluate/' . $assignmentId))->with('success', 'Evaluation submitted and locked securely (Total Score: ' . $totalScore . ').');
    }

    public function aiCopilot(int $assignmentId)
    {
        $judgeId    = $this->currentUserId();
        $assignment = $this->judgeAssignmentModel->getBlindAssignmentDetail($assignmentId, $judgeId);
        if (! $assignment) {
            return $this->jsonErr('Unauthorized evaluation assignment.', 403);
        }

        $rubricId = $assignment['rubric_id'] ?: $this->rubricModel->getDefaultTemplateId();
        $criteria = $rubricId ? $this->rubricModel->getCriteria((int) $rubricId) : [];
        $files    = $this->submissionModel->getFilesForSubmission((int) $assignment['submission_id'], true);

        $res = (new JudgeCopilotService())->analyzeAnonymousSubmission($assignment, $criteria, $files);
        if (empty($res['ok'])) {
            return $this->jsonErr((string) ($res['error'] ?? 'AI Copilot analysis unavailable right now.'), 503);
        }

        $now = date('Y-m-d H:i:s');
        $this->db->table('judge_assignments')->where('id', $assignmentId)->update([
            'ai_copilot_summary' => json_encode($res['copilot']),
            'ai_generated_at'    => $now,
        ]);

        $this->audit->log('evaluation.ai_copilot', 'evaluations', "Generated blind AI Jury Copilot summary for assignment #{$assignmentId}", 'judge_assignments', $assignmentId);

        return $this->jsonOk([
            'copilot'      => $res['copilot'],
            'generated_at' => $now,
        ]);
    }

    public function toggleBookmark(int $assignmentId)
    {
        $judgeId = $this->currentUserId();
        $assign  = $this->judgeAssignmentModel->findForJudge($assignmentId, $judgeId);
        if (! $assign) {
            return $this->jsonErr('Unauthorized evaluation assignment.', 403);
        }

        $next = ((int) ($assign['is_shortlisted'] ?? 0) === 1) ? 0 : 1;
        $this->db->table('judge_assignments')->where('id', $assignmentId)->update([
            'is_shortlisted' => $next,
        ]);

        return $this->jsonOk(['is_shortlisted' => $next]);
    }

    public function recuse(int $assignmentId)
    {
        $judgeId = $this->currentUserId();
        $assign  = $this->judgeAssignmentModel->findForJudge($assignmentId, $judgeId);
        if (! $assign) {
            return redirect()->to(base_url('judge/evaluations'))->with('error', 'Unauthorized evaluation assignment.');
        }

        $lock = $this->judgeAssignmentModel->getLockByAssignment($assignmentId);
        if (($lock && (int) $lock['is_locked'] === 1) || $assign['assignment_status'] === 'submitted') {
            return redirect()->to(base_url('judge/evaluate/' . $assignmentId))->with('error', 'Cannot recuse after locking a final evaluation.');
        }

        $reason = trim((string) $this->request->getPost('recusal_reason'));
        if ($reason === '') {
            return redirect()->back()->with('error', 'Please describe the reason for recusal (e.g. recognized project or conflict of interest).');
        }

        $now = date('Y-m-d H:i:s');
        $this->judgeAssignmentModel->recuseAssignment($assignmentId, substr($reason, 0, 250), $now);

        // Notify event coordinators / admins to reassign another judge
        $event = $this->db->table('events')->select('created_by, title')->where('id', (int) $assign['event_id'])->get()->getRowArray();
        if ($event && ! empty($event['created_by'])) {
            $this->notifier->send(
                (int) $event['created_by'],
                'Judge Recused Assignment — Reassign Needed',
                "A judge flagged a blind conflict/recusal on assignment #{$assignmentId} ({$event['title']}). Reason: {$reason}",
                'warning',
                (int) $assign['event_id'],
                '/teacher/rubrics'
            );
        }

        $this->audit->log('evaluation.recused', 'evaluations', "Judge recused from assignment #{$assignmentId}: {$reason}", 'judge_assignments', $assignmentId);

        return redirect()->to(base_url('judge/evaluations'))->with('warning', 'You have been recused from this project. Event coordinators have been notified for replacement.');
    }

    public function downloadAnonymousFile(int $assignmentId, int $fileId)
    {
        $assign = $this->judgeAssignmentModel->findForJudge($assignmentId, $this->currentUserId());
        if (! $assign) {
            return $this->response->setStatusCode(403)->setBody('Unauthorized.');
        }

        $file = $this->submissionModel->findSubmissionFile($fileId, (int) $assign['submission_id']);
        if (! $file) {
            return $this->response->setStatusCode(404)->setBody('File not found.');
        }

        $fullPath = WRITEPATH . 'uploads/' . ltrim($file['file_path'], '/');
        if (! is_file($fullPath)) {
            return $this->response->setStatusCode(404)->setBody('File missing.');
        }

        $ext      = pathinfo($file['original_filename'], PATHINFO_EXTENSION);
        $anonName = 'ANON_PROJECT_' . $assign['submission_id'] . '_v' . $file['version_number'] . ($ext ? '.' . $ext : '');
        return $this->response->download($fullPath, null)->setFileName($anonName);
    }

    public function streamAnonymousVideo(int $assignmentId, int $fileId)
    {
        $assign = $this->judgeAssignmentModel->findForJudge($assignmentId, $this->currentUserId());
        if (! $assign) {
            return $this->response->setStatusCode(403)->setBody('Unauthorized.');
        }

        $file = $this->submissionModel->findSubmissionFile($fileId, (int) $assign['submission_id']);
        if (! $file || ($file['file_type'] ?? '') !== 'demo_video') {
            return $this->response->setStatusCode(404)->setBody('Video not found.');
        }

        $ext = pathinfo($file['original_filename'], PATHINFO_EXTENSION) ?: 'webm';
        return $this->streamPrivateMedia($file, 'ANON_DEMO_' . $assign['submission_id'] . '_v' . $file['version_number'] . '.' . $ext);
    }
}

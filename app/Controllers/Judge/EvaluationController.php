<?php

namespace App\Controllers\Judge;

use App\Controllers\BaseController;
use App\Models\EvaluationRubricModel;
use App\Models\EventRoundModel;
use App\Models\JudgeAssignmentModel;
use App\Models\ProjectSubmissionModel;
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
            'pageSubtitle' => 'Evaluate assigned projects anonymously using configured round rubrics',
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
        $isLocked       = ($lock && (int) $lock['is_locked'] === 1) || $assignment['assignment_status'] === 'submitted';
        $files          = $this->submissionModel->getFilesForSubmission((int) $assignment['submission_id'], true);

        return $this->appTemplate('judge/evaluate_form', [
            'pageTitle'      => 'Blind Evaluation: ' . $assignment['anonymous_eval_code'],
            'pageSubtitle'   => $assignment['event_title'] . ' — ' . $assignment['round_name'],
            'assignment'     => $assignment,
            'criteria'       => $criteria,
            'existingScores' => $existingScores,
            'feedback'       => $feedback,
            'isLocked'       => $isLocked,
            'files'          => $files,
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
        if (($lock && (int) $lock['is_locked'] === 1) || $assignment['assignment_status'] === 'submitted') {
            $this->audit->log('evaluation.tamper_blocked', 'security', "Blocked modification attempt on locked evaluation assignment #{$assignmentId}", 'judge_assignments', $assignmentId);
            return redirect()->to(base_url('judge/evaluate/' . $assignmentId))->with('error', 'This evaluation is locked and cannot be edited unless reopened by an authorized coordinator.');
        }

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
            if (! isset($postedMarks[$cid]) || $postedMarks[$cid] === '') {
                return redirect()->back()->withInput()->with('error', 'Please enter marks for all evaluation criteria.');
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
            'submitted_at'     => $now,
            'updated_at'       => $now,
        ];

        $this->judgeAssignmentModel->submitAndLockEvaluation($assignmentId, $scoreRows, $fbPayload, $lock, $now);

        $this->audit->log('evaluation.submit_lock', 'evaluations', "Judge submitted & locked evaluation assignment #{$assignmentId} (Total: {$totalScore})", 'judge_assignments', $assignmentId);

        return redirect()->to(base_url('judge/evaluate/' . $assignmentId))->with('success', 'Evaluation submitted and locked securely (Total Score: ' . $totalScore . ').');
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
}

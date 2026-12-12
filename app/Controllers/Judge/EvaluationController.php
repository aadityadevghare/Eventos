<?php

namespace App\Controllers\Judge;

use App\Controllers\BaseController;

class EvaluationController extends BaseController
{
    public function index(): string
    {
        $judgeId = $this->currentUserId();

        // STRICT BLIND QUERY: Only anonymous code & project technical details
        $assignments = $this->db->table('judge_assignments ja')
            ->select('ja.id, ja.event_id, ja.round_id, ja.submission_id, ja.assignment_status, ja.assigned_at, ja.completed_at, e.title AS event_title, r.round_number, r.round_name, r.max_marks, ps.anonymous_eval_code, ps.project_title, ef.total_score')
            ->join('events e', 'e.id = ja.event_id')
            ->join('event_rounds r', 'r.id = ja.round_id')
            ->join('project_submissions ps', 'ps.id = ja.submission_id')
            ->join('evaluation_feedback ef', 'ef.assignment_id = ja.id', 'left')
            ->where('ja.judge_user_id', $judgeId)
            ->orderBy('ja.assignment_status', 'ASC')
            ->orderBy('r.round_number', 'ASC')
            ->get()
            ->getResultArray();

        return $this->render('judge/evaluations', [
            'pageTitle'    => 'Blind Evaluation Queue',
            'pageSubtitle' => 'Evaluate assigned projects anonymously using configured round rubrics',
            'assignments'  => $assignments,
        ]);
    }

    public function evaluate(int $assignmentId)
    {
        $judgeId = $this->currentUserId();

        // STRICT BLIND QUERY: Never select user_id, team_id, college_id, or any personal info!
        $assignment = $this->db->table('judge_assignments ja')
            ->select('ja.id, ja.event_id, ja.round_id, ja.submission_id, ja.assignment_status, ja.assigned_at, ja.completed_at, e.title AS event_title, r.round_number, r.round_name, r.max_marks AS round_max_marks, r.rubric_id, ps.anonymous_eval_code, ps.project_title, ps.project_description, ps.problem_statement, ps.proposed_solution, ps.github_repo_url, ps.extra_repo_urls')
            ->join('events e', 'e.id = ja.event_id')
            ->join('event_rounds r', 'r.id = ja.round_id')
            ->join('project_submissions ps', 'ps.id = ja.submission_id')
            ->where(['ja.id' => $assignmentId, 'ja.judge_user_id' => $judgeId])
            ->get()
            ->getRowArray();

        if (! $assignment) {
            return redirect()->to(base_url('judge/evaluations'))->with('error', 'Evaluation assignment not found or unauthorized.');
        }

        $rubricId = $assignment['rubric_id'];
        if (! $rubricId) {
            $fallback = $this->db->table('evaluation_rubrics')->where('is_template', 1)->get()->getRowArray();
            $rubricId = $fallback['id'] ?? null;
        }

        $criteria = [];
        if ($rubricId) {
            $criteria = $this->db->table('rubric_criteria')
                ->where('rubric_id', $rubricId)
                ->orderBy('sort_order', 'ASC')
                ->get()
                ->getResultArray();
        }

        $existingScores = [];
        foreach ($this->db->table('evaluation_scores')->where('assignment_id', $assignmentId)->get()->getResultArray() as $sc) {
            $existingScores[(int) $sc['criterion_id']] = $sc;
        }

        $feedback = $this->db->table('evaluation_feedback')->where('assignment_id', $assignmentId)->get()->getRowArray();
        $lock     = $this->db->table('evaluation_locks')->where('assignment_id', $assignmentId)->get()->getRowArray();
        $isLocked = ($lock && (int) $lock['is_locked'] === 1) || $assignment['assignment_status'] === 'submitted';

        $files = $this->db->table('submission_files')
            ->select('id, file_type, original_filename, file_size, version_number')
            ->where('submission_id', $assignment['submission_id'])
            ->orderBy('id', 'DESC')
            ->get()
            ->getResultArray();

        return $this->render('judge/evaluate_form', [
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
        $assignment = $this->db->table('judge_assignments')
            ->where(['id' => $assignmentId, 'judge_user_id' => $judgeId])
            ->get()
            ->getRowArray();

        if (! $assignment) {
            return redirect()->to(base_url('judge/evaluations'))->with('error', 'Unauthorized evaluation assignment.');
        }

        $lock = $this->db->table('evaluation_locks')->where('assignment_id', $assignmentId)->get()->getRowArray();
        if (($lock && (int) $lock['is_locked'] === 1) || $assignment['assignment_status'] === 'submitted') {
            $this->audit->log('evaluation.tamper_blocked', 'security', "Blocked modification attempt on locked evaluation assignment #{$assignmentId}", 'judge_assignments', $assignmentId);
            return redirect()->to(base_url('judge/evaluate/' . $assignmentId))->with('error', 'This evaluation is locked and cannot be edited unless reopened by an authorized coordinator.');
        }

        $round    = $this->db->table('event_rounds')->where('id', $assignment['round_id'])->get()->getRowArray();
        $rubricId = $round['rubric_id'] ?? null;
        if (! $rubricId) {
            $fallback = $this->db->table('evaluation_rubrics')->where('is_template', 1)->get()->getRowArray();
            $rubricId = $fallback['id'] ?? null;
        }

        $criteria = $this->db->table('rubric_criteria')->where('rubric_id', $rubricId)->get()->getResultArray();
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

        $this->db->transStart();

        $this->db->table('evaluation_scores')->where('assignment_id', $assignmentId)->delete();
        $this->db->table('evaluation_scores')->insertBatch($scoreRows);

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

        $existingFb = $this->db->table('evaluation_feedback')->where('assignment_id', $assignmentId)->get()->getRowArray();
        if ($existingFb) {
            $this->db->table('evaluation_feedback')->where('id', $existingFb['id'])->update($fbPayload);
        } else {
            $fbPayload['created_at'] = $now;
            $this->db->table('evaluation_feedback')->insert($fbPayload);
        }

        $this->db->table('judge_assignments')->where('id', $assignmentId)->update([
            'assignment_status' => 'submitted',
            'completed_at'      => $now,
        ]);

        if ($lock) {
            $this->db->table('evaluation_locks')->where('id', $lock['id'])->update([
                'is_locked'  => 1,
                'locked_at'  => $now,
                'updated_at' => $now,
            ]);
        } else {
            $this->db->table('evaluation_locks')->insert([
                'assignment_id' => $assignmentId,
                'is_locked'     => 1,
                'locked_at'     => $now,
                'created_at'    => $now,
                'updated_at'    => $now,
            ]);
        }

        $this->db->transComplete();

        $this->audit->log('evaluation.submit_lock', 'evaluations', "Judge submitted & locked evaluation assignment #{$assignmentId} (Total: {$totalScore})", 'judge_assignments', $assignmentId);

        return redirect()->to(base_url('judge/evaluate/' . $assignmentId))->with('success', 'Evaluation submitted and locked securely (Total Score: ' . $totalScore . ').');
    }

    public function downloadAnonymousFile(int $assignmentId, int $fileId)
    {
        $judgeId = $this->currentUserId();
        $assign  = $this->db->table('judge_assignments')->where(['id' => $assignmentId, 'judge_user_id' => $judgeId])->get()->getRowArray();
        if (! $assign) {
            return $this->response->setStatusCode(403)->setBody('Unauthorized.');
        }

        $file = $this->db->table('submission_files')->where(['id' => $fileId, 'submission_id' => $assign['submission_id']])->get()->getRowArray();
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

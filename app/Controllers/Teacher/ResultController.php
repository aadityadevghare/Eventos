<?php

namespace App\Controllers\Teacher;

use App\Controllers\BaseController;
use App\Services\ResultCalculationService;

class ResultController extends BaseController
{
    public function index(): string
    {
        $events  = $this->db->table('events')->where('deleted_at IS NULL', null, false)->orderBy('created_at', 'DESC')->get()->getResultArray();
        $eventId = (int) ($this->request->getGet('event_id') ?: ($events[0]['id'] ?? 0));

        $activeEvent = null;
        $calculations = [];
        $approval     = null;
        $evalLocks    = [];
        $changeLogs   = [];

        if ($eventId > 0) {
            $activeEvent = $this->db->table('events')->where('id', $eventId)->get()->getRowArray();
            $calculations = $this->db->table('result_calculations rc')
                ->select('rc.*, ps.project_title, ps.anonymous_eval_code, ps.submission_code, t.team_name, u.name AS participant_name, c.name AS college_name')
                ->join('project_submissions ps', 'ps.id = rc.submission_id')
                ->join('teams t', 't.id = rc.team_id', 'left')
                ->join('users u', 'u.id = rc.user_id')
                ->join('colleges c', 'c.id = u.college_id', 'left')
                ->where('rc.event_id', $eventId)
                ->where('rc.round_id IS NULL', null, false)
                ->orderBy('rc.rank_position', 'ASC')
                ->get()
                ->getResultArray();

            $approval = $this->db->table('result_approvals')->where('event_id', $eventId)->where('round_id IS NULL', null, false)->get()->getRowArray();

            $evalLocks = $this->db->table('judge_assignments ja')
                ->select('ja.*, u.name AS judge_name, ps.anonymous_eval_code, ps.project_title, r.round_name, ef.total_score, el.is_locked, el.reopen_reason')
                ->join('users u', 'u.id = ja.judge_user_id')
                ->join('project_submissions ps', 'ps.id = ja.submission_id')
                ->join('event_rounds r', 'r.id = ja.round_id')
                ->join('evaluation_feedback ef', 'ef.assignment_id = ja.id', 'left')
                ->join('evaluation_locks el', 'el.assignment_id = ja.id', 'left')
                ->where('ja.event_id', $eventId)
                ->orderBy('r.round_number', 'ASC')
                ->get()
                ->getResultArray();

            $changeLogs = $this->db->table('result_change_logs rcl')
                ->select('rcl.*, u.name AS actor_name, ps.anonymous_eval_code')
                ->join('users u', 'u.id = rcl.changed_by')
                ->join('project_submissions ps', 'ps.id = rcl.submission_id', 'left')
                ->where('rcl.event_id', $eventId)
                ->orderBy('rcl.created_at', 'DESC')
                ->get()
                ->getResultArray();
        }

        return $this->render('teacher/results', [
            'pageTitle'    => 'Automated Results & Tamper Audit',
            'pageSubtitle' => 'Run backend score aggregation, manage evaluation locks, approve & publish results',
            'events'       => $events,
            'activeEvent'  => $activeEvent,
            'activeEventId'=> $eventId,
            'calculations' => $calculations,
            'approval'     => $approval,
            'evalLocks'    => $evalLocks,
            'changeLogs'   => $changeLogs,
        ]);
    }

    public function calculate(int $eventId)
    {
        $res = (new ResultCalculationService($this->db))->calculateForEvent($eventId, $this->currentUserId());
        return redirect()->to(base_url('teacher/results?event_id=' . $eventId))
            ->with($res['ok'] ? 'success' : 'error', $res['message']);
    }

    public function reopenEvaluation(int $assignmentId)
    {
        $reason = trim((string) $this->request->getPost('reason'));
        if ($reason === '') {
            return redirect()->back()->with('error', 'A modification/reopen reason is mandatory for audit integrity.');
        }

        $assign = $this->db->table('judge_assignments')->where('id', $assignmentId)->get()->getRowArray();
        if (! $assign) {
            return redirect()->back()->with('error', 'Evaluation assignment not found.');
        }

        $fb  = $this->db->table('evaluation_feedback')->where('assignment_id', $assignmentId)->get()->getRowArray();
        $now = date('Y-m-d H:i:s');

        $this->db->transStart();
        $this->db->table('judge_assignments')->where('id', $assignmentId)->update(['assignment_status' => 'reopened']);
        $this->db->table('evaluation_locks')->where('assignment_id', $assignmentId)->update([
            'is_locked'     => 0,
            'reopened_by'   => $this->currentUserId(),
            'reopen_reason' => $reason,
            'reopened_at'   => $now,
            'updated_at'    => $now,
        ]);
        $this->audit->logResultChange(
            (int) $assign['event_id'],
            (int) $assign['round_id'],
            (int) $assign['submission_id'],
            $assignmentId,
            null,
            'evaluation_reopen',
            $fb ? (float) $fb['total_score'] : null,
            null,
            $reason
        );
        $this->db->transComplete();

        $this->notifier->send((int) $assign['judge_user_id'], 'Evaluation Reopened', 'Your evaluation for assignment #' . $assignmentId . ' was reopened. Reason: ' . $reason, 'warning', (int) $assign['event_id'], '/judge/evaluate/' . $assignmentId);

        return redirect()->to(base_url('teacher/results?event_id=' . $assign['event_id']))->with('success', 'Evaluation unlocked and logged in audit trail.');
    }

    public function approveAndPublish(int $eventId)
    {
        $calcs = $this->db->table('result_calculations')
            ->where('event_id', $eventId)
            ->where('round_id IS NULL', null, false)
            ->orderBy('rank_position', 'ASC')
            ->get()
            ->getResultArray();

        if ($calcs === []) {
            return redirect()->back()->with('error', 'Calculate results first before publishing.');
        }

        $now     = date('Y-m-d H:i:s');
        $actorId = $this->currentUserId();

        $this->db->transStart();

        $this->db->table('published_results')->where('event_id', $eventId)->delete();
        foreach ($calcs as $c) {
            $awardCat = match ((int) $c['rank_position']) {
                1       => 'first',
                2       => 'second',
                3       => 'third',
                default => 'participant',
            };

            $roundRows = $this->db->table('result_calculations')
                ->where(['event_id' => $eventId, 'submission_id' => $c['submission_id']])
                ->where('round_id IS NOT NULL', null, false)
                ->get()
                ->getResultArray();

            $this->db->table('published_results')->insert([
                'event_id'             => $eventId,
                'submission_id'        => $c['submission_id'],
                'team_id'              => $c['team_id'],
                'user_id'              => $c['user_id'],
                'final_score'          => $c['weighted_score'],
                'percentage'           => $c['percentage'],
                'final_rank'           => $c['rank_position'],
                'award_category'       => $awardCat,
                'round_breakdown_json' => json_encode($roundRows),
                'published_at'         => $now,
            ]);
        }

        $approval = $this->db->table('result_approvals')->where('event_id', $eventId)->where('round_id IS NULL', null, false)->get()->getRowArray();
        $appData  = [
            'approval_status' => 'published',
            'approved_by'     => $actorId,
            'approved_at'     => $now,
            'published_by'    => $actorId,
            'published_at'    => $now,
            'remarks'         => trim((string) $this->request->getPost('remarks')) ?: 'Approved and published officially',
            'updated_at'      => $now,
        ];
        if ($approval) {
            $this->db->table('result_approvals')->where('id', $approval['id'])->update($appData);
        } else {
            $appData['event_id']   = $eventId;
            $appData['created_at'] = $now;
            $this->db->table('result_approvals')->insert($appData);
        }

        $this->db->table('events')->where('id', $eventId)->update([
            'status'               => 'results_published',
            'results_published_at' => $now,
            'marks_revealed'       => 1,
            'updated_at'           => $now,
        ]);

        $this->audit->logResultChange($eventId, null, null, null, null, 'result_publish', null, null, 'Official event results approved and published');
        $this->db->transComplete();

        // Notify registered participants
        $regs    = $this->db->table('registrations')->select('user_id')->where(['event_id' => $eventId, 'approval_status' => 'approved'])->get()->getResultArray();
        $userIds = array_column($regs, 'user_id');
        $event   = $this->db->table('events')->where('id', $eventId)->get()->getRowArray();
        $this->notifier->sendBulk($userIds, 'Results Published: ' . ($event['title'] ?? 'Event'), 'Official rankings, marks, and judge feedback are now available in your dashboard.', 'result', $eventId, '/student/results');

        return redirect()->to(base_url('teacher/results?event_id=' . $eventId))->with('success', 'Results approved, published, and marks revealed to participants!');
    }
}

<?php

namespace App\Controllers\Student;

use App\Controllers\BaseController;

class ResultController extends BaseController
{
    public function index(): string
    {
        $userId = $this->currentUserId();

        $regs = $this->db->table('registrations r')
            ->select('r.event_id, r.team_id, e.title AS event_title, e.status AS event_status, e.marks_revealed')
            ->join('events e', 'e.id = r.event_id')
            ->where('r.user_id', $userId)
            ->where('r.approval_status !=', 'cancelled')
            ->get()
            ->getResultArray();

        $publishedMap = [];
        $myMarksMap   = [];

        foreach ($regs as $reg) {
            $evId = (int) $reg['event_id'];
            if ((int) $reg['marks_revealed'] === 1 || $reg['event_status'] === 'results_published') {
                $publishedMap[$evId] = $this->db->table('published_results pr')
                    ->select('pr.*, ps.project_title, t.team_name, u.name AS participant_name')
                    ->join('project_submissions ps', 'ps.id = pr.submission_id')
                    ->join('teams t', 't.id = pr.team_id', 'left')
                    ->join('users u', 'u.id = pr.user_id')
                    ->where('pr.event_id', $evId)
                    ->orderBy('pr.final_rank', 'ASC')
                    ->get()
                    ->getResultArray();

                $subQ = $this->db->table('project_submissions ps')
                    ->select('ps.id, ps.project_title, r.round_name')
                    ->join('event_rounds r', 'r.id = ps.round_id')
                    ->where('ps.event_id', $evId);
                if (! empty($reg['team_id'])) {
                    $subQ->where('ps.team_id', $reg['team_id']);
                } else {
                    $subQ->where('ps.user_id', $userId);
                }
                $subs = $subQ->get()->getResultArray();

                foreach ($subs as $s) {
                    $scores = $this->db->table('evaluation_scores es')
                        ->select('rc.criterion_name, rc.max_marks, AVG(es.marks_awarded) AS avg_marks')
                        ->join('rubric_criteria rc', 'rc.id = es.criterion_id')
                        ->where('es.submission_id', $s['id'])
                        ->groupBy('es.criterion_id, rc.criterion_name, rc.max_marks')
                        ->get()
                        ->getResultArray();

                    $fbs = $this->db->table('evaluation_feedback')
                        ->select('overall_feedback, suggestions, strengths, improvements, total_score')
                        ->where('submission_id', $s['id'])
                        ->get()
                        ->getResultArray();

                    $myMarksMap[$evId][] = [
                        'round_name'    => $s['round_name'],
                        'project_title' => $s['project_title'],
                        'criteria'      => $scores,
                        'feedbacks'     => $fbs,
                    ];
                }
            }
        }

        return $this->render('student/results', [
            'pageTitle'     => 'Marks & Published Results',
            'pageSubtitle'  => 'View official rankings, parameter-wise scores, and judge suggestions once revealed',
            'registrations' => $regs,
            'publishedMap'  => $publishedMap,
            'myMarksMap'    => $myMarksMap,
        ]);
    }
}

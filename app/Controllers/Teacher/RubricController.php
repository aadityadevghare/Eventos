<?php

namespace App\Controllers\Teacher;

use App\Controllers\BaseController;

class RubricController extends BaseController
{
    public function index(): string
    {
        $rubrics = $this->db->table('evaluation_rubrics er')
            ->select('er.*, e.title AS event_title')
            ->join('events e', 'e.id = er.event_id', 'left')
            ->orderBy('er.is_template', 'DESC')
            ->orderBy('er.id', 'DESC')
            ->get()
            ->getResultArray();

        $criteriaMap = [];
        foreach ($rubrics as $rb) {
            $criteriaMap[(int) $rb['id']] = $this->db->table('rubric_criteria')
                ->where('rubric_id', $rb['id'])
                ->orderBy('sort_order', 'ASC')
                ->get()
                ->getResultArray();
        }

        $events = $this->db->table('events')->where('deleted_at IS NULL', null, false)->orderBy('created_at', 'DESC')->get()->getResultArray();
        $judges = $this->db->table('users u')
            ->select('u.*, jp.organization, jp.designation, jp.expertise_area, (SELECT COUNT(*) FROM judge_assignments ja WHERE ja.judge_user_id = u.id) AS total_assigned, (SELECT COUNT(*) FROM judge_assignments ja WHERE ja.judge_user_id = u.id AND ja.assignment_status = "submitted") AS total_done')
            ->join('roles r', 'r.id = u.role_id')
            ->join('judge_profiles jp', 'jp.user_id = u.id', 'left')
            ->where('r.name', 'judge')
            ->where('u.deleted_at IS NULL', null, false)
            ->orderBy('u.created_at', 'DESC')
            ->get()
            ->getResultArray();

        $rounds = $this->db->table('event_rounds r')
            ->select('r.*, e.title AS event_title')
            ->join('events e', 'e.id = r.event_id')
            ->orderBy('e.id', 'DESC')
            ->orderBy('r.round_number', 'ASC')
            ->get()
            ->getResultArray();

        $submissions = $this->db->table('project_submissions ps')
            ->select('ps.*, e.title AS event_title, r.round_name')
            ->join('events e', 'e.id = ps.event_id')
            ->join('event_rounds r', 'r.id = ps.round_id')
            ->orderBy('ps.id', 'DESC')
            ->get()
            ->getResultArray();

        $assignments = $this->db->table('judge_assignments ja')
            ->select('ja.*, u.name AS judge_name, ps.anonymous_eval_code, ps.project_title, e.title AS event_title, r.round_name')
            ->join('users u', 'u.id = ja.judge_user_id')
            ->join('project_submissions ps', 'ps.id = ja.submission_id')
            ->join('events e', 'e.id = ja.event_id')
            ->join('event_rounds r', 'r.id = ja.round_id')
            ->orderBy('ja.assigned_at', 'DESC')
            ->limit(60)
            ->get()
            ->getResultArray();

        return $this->render('teacher/rubrics_judges', [
            'pageTitle'   => 'Scoring Rubrics & Judge Assignment',
            'pageSubtitle'=> 'Configure evaluation criteria, generate judge credentials, and assign blind evaluations',
            'rubrics'     => $rubrics,
            'criteriaMap' => $criteriaMap,
            'events'      => $events,
            'judges'      => $judges,
            'rounds'      => $rounds,
            'submissions' => $submissions,
            'assignments' => $assignments,
        ]);
    }

    public function storeRubric()
    {
        $title = trim((string) $this->request->getPost('title'));
        if ($title === '') {
            return redirect()->back()->with('error', 'Rubric title is required.');
        }

        $now = date('Y-m-d H:i:s');
        $this->db->table('evaluation_rubrics')->insert([
            'event_id'        => $this->request->getPost('event_id') ? (int) $this->request->getPost('event_id') : null,
            'title'           => $title,
            'description'     => trim((string) $this->request->getPost('description')),
            'is_template'     => $this->request->getPost('is_template') ? 1 : 0,
            'total_max_marks' => 0,
            'created_by'      => $this->currentUserId(),
            'created_at'      => $now,
            'updated_at'      => $now,
        ]);

        $this->audit->log('rubric.create', 'evaluations', 'Created rubric: ' . $title);
        return redirect()->to(base_url('teacher/rubrics'))->with('success', 'Rubric created. Add evaluation criteria below.');
    }

    public function addCriterion(int $rubricId)
    {
        $name = trim((string) $this->request->getPost('criterion_name'));
        $max  = (float) $this->request->getPost('max_marks');
        if ($name === '' || $max <= 0) {
            return redirect()->back()->with('error', 'Criterion name and positive max marks are required.');
        }

        $count = $this->db->table('rubric_criteria')->where('rubric_id', $rubricId)->countAllResults();
        $now   = date('Y-m-d H:i:s');

        $this->db->table('rubric_criteria')->insert([
            'rubric_id'         => $rubricId,
            'criterion_name'    => $name,
            'description'       => trim((string) $this->request->getPost('description')),
            'scoring_guideline' => trim((string) $this->request->getPost('scoring_guideline')),
            'max_marks'         => $max,
            'weightage'         => (float) ($this->request->getPost('weightage') ?: 100),
            'sort_order'        => $count + 1,
            'created_at'        => $now,
            'updated_at'        => $now,
        ]);

        $sumRow = $this->db->table('rubric_criteria')->selectSum('max_marks')->where('rubric_id', $rubricId)->get()->getRowArray();
        $this->db->table('evaluation_rubrics')->where('id', $rubricId)->update([
            'total_max_marks' => (float) ($sumRow['max_marks'] ?? 0),
            'updated_at'      => $now,
        ]);

        return redirect()->to(base_url('teacher/rubrics'))->with('success', 'Evaluation criterion added.');
    }

    public function deleteCriterion(int $criterionId)
    {
        $crit = $this->db->table('rubric_criteria')->where('id', $criterionId)->get()->getRowArray();
        if (! $crit) {
            return redirect()->back();
        }

        $used = $this->db->table('evaluation_scores')->where('criterion_id', $criterionId)->countAllResults();
        if ($used > 0) {
            return redirect()->back()->with('error', 'Cannot delete criterion already used in judge evaluations.');
        }

        $rubricId = (int) $crit['rubric_id'];
        $this->db->table('rubric_criteria')->where('id', $criterionId)->delete();
        $sumRow = $this->db->table('rubric_criteria')->selectSum('max_marks')->where('rubric_id', $rubricId)->get()->getRowArray();
        $this->db->table('evaluation_rubrics')->where('id', $rubricId)->update(['total_max_marks' => (float) ($sumRow['max_marks'] ?? 0)]);

        return redirect()->to(base_url('teacher/rubrics'))->with('success', 'Criterion deleted.');
    }
}

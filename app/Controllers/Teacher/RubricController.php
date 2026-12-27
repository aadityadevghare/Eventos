<?php

namespace App\Controllers\Teacher;

use App\Controllers\BaseController;
use App\Models\EvaluationRubricModel;
use App\Models\EventModel;
use App\Models\EventRoundModel;
use App\Models\JudgeAssignmentModel;
use App\Models\ProjectSubmissionModel;
use App\Models\UserModel;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

class RubricController extends BaseController
{
    protected EvaluationRubricModel $rubricModel;
    protected EventModel $eventModel;
    protected UserModel $userModel;
    protected EventRoundModel $roundModel;
    protected ProjectSubmissionModel $submissionModel;
    protected JudgeAssignmentModel $judgeAssignmentModel;

    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);
        $this->rubricModel          = new EvaluationRubricModel($this->db);
        $this->eventModel           = new EventModel($this->db);
        $this->userModel            = new UserModel($this->db);
        $this->roundModel           = new EventRoundModel($this->db);
        $this->submissionModel      = new ProjectSubmissionModel($this->db);
        $this->judgeAssignmentModel = new JudgeAssignmentModel($this->db);
    }

    public function index(): string
    {
        $rubrics     = $this->rubricModel->getAllWithEvent();
        $criteriaMap = [];
        foreach ($rubrics as $rb) {
            $criteriaMap[(int) $rb['id']] = $this->rubricModel->getCriteria((int) $rb['id']);
        }

        $events          = $this->eventModel->getFilteredEvents($this->currentCollegeId(), has_role('super_admin'));
        $judges          = $this->userModel->getJudgesWithWorkload();
        $rounds          = $this->roundModel->getAllWithEventTitle();
        $submissions     = $this->submissionModel->getAllWithEventAndRound($this->currentCollegeId(), has_role('super_admin'), true);
        $assignments     = $this->judgeAssignmentModel->getAllWithDetails(80);
        $calibrationRows = $this->judgeAssignmentModel->getCalibrationMonitor(0);

        return $this->appTemplate('teacher/rubrics_judges', [
            'pageTitle'       => 'Scoring Rubrics & Judge Assignment',
            'pageSubtitle'    => 'Configure criteria, conflict-of-interest guards, judge assignments & calibration monitor',
            'rubrics'         => $rubrics,
            'criteriaMap'     => $criteriaMap,
            'events'          => $events,
            'judges'          => $judges,
            'rounds'          => $rounds,
            'submissions'     => $submissions,
            'assignments'     => $assignments,
            'calibrationRows' => $calibrationRows,
        ]);
    }

    public function storeRubric()
    {
        $title = trim((string) $this->request->getPost('title'));
        if ($title === '') {
            return redirect()->back()->with('error', 'Rubric title is required.');
        }

        $now = date('Y-m-d H:i:s');
        $this->rubricModel->insert([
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

        $this->rubricModel->addCriterionRecord($rubricId, [
            'criterion_name'    => $name,
            'description'       => trim((string) $this->request->getPost('description')),
            'scoring_guideline' => trim((string) $this->request->getPost('scoring_guideline')),
            'max_marks'         => $max,
            'weightage'         => (float) ($this->request->getPost('weightage') ?: 100),
        ]);

        return redirect()->to(base_url('teacher/rubrics'))->with('success', 'Evaluation criterion added.');
    }

    public function deleteCriterion(int $criterionId)
    {
        $crit = $this->rubricModel->findCriterion($criterionId);
        if (! $crit) {
            return redirect()->back();
        }

        if ($this->rubricModel->isCriterionUsed($criterionId)) {
            return redirect()->back()->with('error', 'Cannot delete criterion already used in judge evaluations.');
        }

        $this->rubricModel->deleteCriterionRecord($criterionId);

        return redirect()->to(base_url('teacher/rubrics'))->with('success', 'Criterion deleted.');
    }
}

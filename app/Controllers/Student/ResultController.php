<?php

namespace App\Controllers\Student;

use App\Controllers\BaseController;
use App\Models\ProjectSubmissionModel;
use App\Models\RegistrationModel;
use App\Models\ResultModel;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

class ResultController extends BaseController
{
    protected RegistrationModel $registrationModel;
    protected ResultModel $resultModel;
    protected ProjectSubmissionModel $submissionModel;

    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);
        $this->registrationModel = new RegistrationModel($this->db);
        $this->resultModel       = new ResultModel($this->db);
        $this->submissionModel   = new ProjectSubmissionModel($this->db);
    }

    public function index(): string
    {
        $userId = $this->currentUserId();
        $regs   = $this->registrationModel->db->table('registrations r')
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
                $publishedMap[$evId] = $this->resultModel->getPublishedForEvent($evId);

                $subQ = $this->submissionModel->db->table('project_submissions ps')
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
                    $myMarksMap[$evId][] = [
                        'round_name'    => $s['round_name'],
                        'project_title' => $s['project_title'],
                        'criteria'      => $this->resultModel->getStudentSubmissionCriterionScores((int) $s['id']),
                        'feedbacks'     => $this->resultModel->getStudentSubmissionFeedback((int) $s['id']),
                    ];
                }
            }
        }

        return $this->appTemplate('student/results', [
            'pageTitle'     => 'Marks & Published Results',
            'pageSubtitle'  => 'View official rankings, parameter-wise scores, and judge suggestions once revealed',
            'registrations' => $regs,
            'publishedMap'  => $publishedMap,
            'myMarksMap'    => $myMarksMap,
        ]);
    }
}

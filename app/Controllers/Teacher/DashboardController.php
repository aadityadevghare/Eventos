<?php

namespace App\Controllers\Teacher;

use App\Controllers\BaseController;
use App\Models\CertificateModel;
use App\Models\EventModel;
use App\Models\EventRoundModel;
use App\Models\JudgeAssignmentModel;
use App\Models\LaboratoryModel;
use App\Models\ProjectSubmissionModel;
use App\Models\RegistrationModel;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

class DashboardController extends BaseController
{
    protected EventModel $eventModel;
    protected ProjectSubmissionModel $submissionModel;
    protected JudgeAssignmentModel $assignmentModel;
    protected LaboratoryModel $labModel;
    protected CertificateModel $certificateModel;
    protected RegistrationModel $registrationModel;
    protected EventRoundModel $roundModel;

    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);
        $this->eventModel        = new EventModel($this->db);
        $this->submissionModel   = new ProjectSubmissionModel($this->db);
        $this->assignmentModel   = new JudgeAssignmentModel($this->db);
        $this->labModel          = new LaboratoryModel($this->db);
        $this->certificateModel  = new CertificateModel($this->db);
        $this->registrationModel = new RegistrationModel($this->db);
        $this->roundModel        = new EventRoundModel($this->db);
    }

    public function index(): string
    {
        $events   = $this->eventModel->getTeacherDashboardEvents($this->currentCollegeId(), has_role('super_admin'));
        $eventIds = array_column($events, 'id');
        $eval     = $this->assignmentModel->getStatsByEvents($eventIds);

        $stats = [
            'events'        => count($events),
            'participants'  => array_sum(array_column($events, 'participant_count')),
            'teams'         => array_sum(array_column($events, 'team_count')),
            'submissions'   => array_sum(array_column($events, 'submission_count')),
            'dup_alerts'    => $this->submissionModel->countPendingDuplicatesByEvents($eventIds),
            'eval_total'    => $eval['total'],
            'eval_done'     => $eval['completed'],
            'lab_allocated' => $this->labModel->countAllocatedByEvents($eventIds),
            'certificates'  => $this->certificateModel->countValidByEvents($eventIds),
            'pending_kyc'   => $this->registrationModel->countPendingKycByEvents($eventIds),
        ];

        return $this->appTemplate('teacher/dashboard', [
            'pageTitle'         => 'Teacher / Coordinator Dashboard',
            'pageSubtitle'      => 'Manage events, rounds, KYC, submissions, blind evaluations, labs, and results',
            'stats'             => $stats,
            'events'            => $events,
            'upcomingDeadlines' => $this->roundModel->getUpcomingDeadlines($eventIds, 5),
            'dupWarnings'       => $this->submissionModel->getPendingDuplicatesByEvents($eventIds, 5),
        ]);
    }
}

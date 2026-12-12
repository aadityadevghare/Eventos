<?php

namespace App\Controllers\Student;

use App\Controllers\BaseController;
use App\Models\CertificateModel;
use App\Models\EventPassModel;
use App\Models\EventRoundModel;
use App\Models\LaboratoryModel;
use App\Models\ProjectSubmissionModel;
use App\Models\RegistrationModel;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

class DashboardController extends BaseController
{
    protected RegistrationModel $registrationModel;
    protected ProjectSubmissionModel $submissionModel;
    protected EventPassModel $passModel;
    protected CertificateModel $certificateModel;
    protected LaboratoryModel $labModel;
    protected EventRoundModel $roundModel;

    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);
        $this->registrationModel = new RegistrationModel($this->db);
        $this->submissionModel   = new ProjectSubmissionModel($this->db);
        $this->passModel         = new EventPassModel($this->db);
        $this->certificateModel  = new CertificateModel($this->db);
        $this->labModel          = new LaboratoryModel($this->db);
        $this->roundModel        = new EventRoundModel($this->db);
    }

    public function index(): string
    {
        $userId        = $this->currentUserId();
        $registrations = $this->registrationModel->getStudentRegistrations($userId);
        $teamIds       = array_values(array_filter(array_column($registrations, 'team_id')));
        $eventIds      = array_column($registrations, 'event_id');

        return $this->appTemplate('student/dashboard', [
            'pageTitle'      => 'Student / Participant Dashboard',
            'pageSubtitle'   => 'Track registered events, teams, submissions, lab seating, passes, marks, and certificates',
            'registrations'  => $registrations,
            'submissions'    => $this->submissionModel->getStudentSubmissions($userId, $teamIds),
            'passes'         => $this->passModel->getForUser($userId),
            'certificates'   => $this->certificateModel->getForUser($userId),
            'labAllocations' => $this->labModel->getStudentAllocations($userId, $teamIds),
            'deadlines'      => $this->roundModel->getUpcomingDeadlines($eventIds, 5),
        ]);
    }
}

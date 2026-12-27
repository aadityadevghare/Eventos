<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Models\AuditLogModel;
use App\Models\CertificateModel;
use App\Models\CollegeModel;
use App\Models\EventModel;
use App\Models\EventPassModel;
use App\Models\RegistrationModel;
use App\Models\RoleModel;
use App\Models\UserModel;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

class DashboardController extends BaseController
{
    protected CollegeModel $collegeModel;
    protected UserModel $userModel;
    protected EventModel $eventModel;
    protected RegistrationModel $registrationModel;
    protected CertificateModel $certificateModel;
    protected EventPassModel $passModel;
    protected RoleModel $roleModel;
    protected AuditLogModel $auditModel;

    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);
        $this->collegeModel      = new CollegeModel($this->db);
        $this->userModel         = new UserModel($this->db);
        $this->eventModel        = new EventModel($this->db);
        $this->registrationModel = new RegistrationModel($this->db);
        $this->certificateModel  = new CertificateModel($this->db);
        $this->passModel         = new EventPassModel($this->db);
        $this->roleModel         = new RoleModel($this->db);
        $this->auditModel        = new AuditLogModel($this->db);
    }

    public function index(): string
    {
        $stats = [
            'colleges'      => $this->collegeModel->countActive(),
            'users'         => $this->userModel->countActiveUsers(),
            'teachers'      => $this->userModel->countByRoleName('teacher'),
            'events'        => $this->eventModel->countTotal(),
            'active_events' => $this->eventModel->countActiveNow(),
            'participants'  => $this->registrationModel->countApproved(),
            'certificates'  => $this->certificateModel->countValid(),
            'passes'        => $this->passModel->countActivePasses(),
            'core_members'  => $this->db->tableExists('core_members') ? (int) $this->db->table('core_members')->where('is_active', 1)->countAllResults() : 0,
            'core_tasks'    => $this->db->tableExists('core_tasks') ? (int) $this->db->table('core_tasks')->countAllResults() : 0,
            'meetings_live' => $this->db->tableExists('meetings') ? (int) $this->db->table('meetings')->where('status !=', 'ended')->countAllResults() : 0,
            'report_fmts'   => $this->db->tableExists('report_formats') ? (int) $this->db->table('report_formats')->countAllResults() : 0,
        ];

        return $this->appTemplate('admin/dashboard', [
            'pageTitle'    => 'Super Admin Dashboard',
            'pageSubtitle' => 'Platform-wide governance, accounts, events, and audit telemetry',
            'stats'        => $stats,
            'roleCounts'   => $this->roleModel->getUserCountsByRole(),
            'recentEvents' => $this->eventModel->getRecentWithDetails(6),
            'recentAudit'  => $this->auditModel->getRecentWithActor(10),
        ]);
    }
}

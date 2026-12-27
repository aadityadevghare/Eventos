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

        $pendingEvents = $this->eventModel->getPendingApprovalEvents();

        return $this->appTemplate('admin/dashboard', [
            'pageTitle'          => 'Super Admin Dashboard',
            'pageSubtitle'       => 'Platform-wide governance, accounts, event approvals, and audit telemetry',
            'stats'              => $stats,
            'roleCounts'         => $this->roleModel->getUserCountsByRole(),
            'pendingEvents'      => $pendingEvents,
            'pendingEventsCount' => count($pendingEvents),
            'recentEvents'       => $this->eventModel->getRecentWithDetails(6),
            'recentAudit'        => $this->auditModel->getRecentWithActor(10),
        ]);
    }

    public function approveEvent(int $id)
    {
        if (! has_role('super_admin')) {
            return redirect()->back()->with('error', 'Only Super Admin can approve events for public posting.');
        }

        $event = $this->eventModel->findActive($id);
        if (! $event) {
            return redirect()->back()->with('error', 'Event not found.');
        }

        $now          = date('Y-m-d H:i:s');
        $targetStatus = trim((string) $this->request->getPost('target_status'));
        if ($targetStatus === '') {
            $targetStatus = trim((string) ($event['requested_status'] ?? ''));
        }
        $allowedLive = ['upcoming', 'registration_open', 'registration_closed', 'ongoing', 'evaluation', 'results_published', 'completed'];
        if (! in_array($targetStatus, $allowedLive, true)) {
            $targetStatus = 'registration_open';
        }

        $remarks = trim((string) $this->request->getPost('approval_remarks')) ?: 'Approved by Super Admin for public posting.';

        $this->eventModel->update($id, [
            'approval_status'  => 'approved',
            'status'           => $targetStatus,
            'approved_by'      => $this->currentUserId(),
            'approved_at'      => $now,
            'approval_remarks' => $remarks,
            'updated_at'       => $now,
        ]);

        $recipients = array_filter([(int) ($event['created_by'] ?? 0)]);
        if (! empty($event['college_id'])) {
            $presidents = $this->db->table('users u')
                ->select('u.id')
                ->join('roles r', 'r.id = u.role_id')
                ->where('r.name', 'college_president')
                ->where('u.college_id', (int) $event['college_id'])
                ->where('u.is_active', 1)
                ->get()
                ->getResultArray();
            foreach ($presidents as $p) {
                $recipients[] = (int) $p['id'];
            }
        }
        foreach (array_unique($recipients) as $uid) {
            $this->notifier->send(
                $uid,
                'Event Approved & Posted',
                "Super Admin approved \"{$event['title']}\". It is now live (" . ucwords(str_replace('_', ' ', $targetStatus)) . ').',
                'success',
                $id,
                '/teacher/events/manage/' . $id
            );
        }

        $this->audit->log('event.approve', 'events', "Super Admin approved & posted event #{$id}: {$event['title']} ({$targetStatus})", 'events', $id);
        return redirect()->back()->with('success', "Event \"{$event['title']}\" approved and posted (" . ucwords(str_replace('_', ' ', $targetStatus)) . ').');
    }

    public function rejectEvent(int $id)
    {
        if (! has_role('super_admin')) {
            return redirect()->back()->with('error', 'Only Super Admin can reject event requests.');
        }

        $event = $this->eventModel->findActive($id);
        if (! $event) {
            return redirect()->back()->with('error', 'Event not found.');
        }

        $now     = date('Y-m-d H:i:s');
        $remarks = trim((string) $this->request->getPost('approval_remarks')) ?: 'Rejected by Super Admin. Please update event details and resubmit.';

        $this->eventModel->update($id, [
            'approval_status'  => 'rejected',
            'status'           => 'draft',
            'approved_by'      => $this->currentUserId(),
            'approved_at'      => $now,
            'approval_remarks' => $remarks,
            'updated_at'       => $now,
        ]);

        $recipients = array_filter([(int) ($event['created_by'] ?? 0)]);
        if (! empty($event['college_id'])) {
            $presidents = $this->db->table('users u')
                ->select('u.id')
                ->join('roles r', 'r.id = u.role_id')
                ->where('r.name', 'college_president')
                ->where('u.college_id', (int) $event['college_id'])
                ->where('u.is_active', 1)
                ->get()
                ->getResultArray();
            foreach ($presidents as $p) {
                $recipients[] = (int) $p['id'];
            }
        }
        foreach (array_unique($recipients) as $uid) {
            $this->notifier->send(
                $uid,
                'Event Approval Rejected',
                "Super Admin rejected \"{$event['title']}\". Reason: {$remarks}",
                'danger',
                $id,
                '/teacher/events/manage/' . $id
            );
        }

        $this->audit->log('event.reject', 'events', "Super Admin rejected event #{$id}: {$remarks}", 'events', $id);
        return redirect()->back()->with('warning', "Event \"{$event['title']}\" rejected and returned to draft.");
    }
}

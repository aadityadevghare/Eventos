<?php

namespace App\Controllers\Teacher;

use App\Controllers\BaseController;
use App\Models\CollegeModel;
use App\Models\EvaluationRubricModel;
use App\Models\EventModel;
use App\Models\EventRoundModel;
use App\Models\EventRuleModel;
use App\Models\EventSettingModel;
use App\Models\ProjectTopicModel;
use App\Services\FileUploadService;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

class EventController extends BaseController
{
    protected EventModel $eventModel;
    protected EventSettingModel $eventSettingModel;
    protected EventRoundModel $roundModel;
    protected EventRuleModel $ruleModel;
    protected ProjectTopicModel $topicModel;
    protected EvaluationRubricModel $rubricModel;
    protected CollegeModel $collegeModel;

    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);
        $this->eventModel        = new EventModel($this->db);
        $this->eventSettingModel = new EventSettingModel($this->db);
        $this->roundModel        = new EventRoundModel($this->db);
        $this->ruleModel         = new EventRuleModel($this->db);
        $this->topicModel        = new ProjectTopicModel($this->db);
        $this->rubricModel       = new EvaluationRubricModel($this->db);
        $this->collegeModel      = new CollegeModel($this->db);
    }

    public function index(): string
    {
        $status         = (string) $this->request->getGet('status');
        $approvalStatus = (string) $this->request->getGet('approval_status');
        $category       = (string) $this->request->getGet('category');
        $q              = trim((string) $this->request->getGet('q'));

        $events = $this->eventModel->getFilteredEvents(
            $this->currentCollegeId(),
            has_role('super_admin'),
            ['status' => $status, 'approval_status' => $approvalStatus, 'category' => $category, 'q' => $q]
        );
        $categories = $this->eventModel->getActiveCategories();

        return $this->appTemplate('events/index', [
            'pageTitle'    => 'Event Management',
            'pageSubtitle' => 'Create, configure, filter, and monitor events and hackathons',
            'events'       => $events,
            'categories'   => $categories,
            'filters'      => ['status' => $status, 'approval_status' => $approvalStatus, 'category' => $category, 'q' => $q],
        ]);
    }

    public function create(): string
    {
        $categories = $this->eventModel->getActiveCategories();
        $colleges   = $this->collegeModel->getActiveList();

        return $this->appTemplate('events/form', [
            'pageTitle'    => 'Create New Event',
            'pageSubtitle' => 'Configure event metadata, registration rules, and initial rounds',
            'event'        => null,
            'settings'     => null,
            'categories'   => $categories,
            'colleges'     => $colleges,
        ]);
    }

    public function store()
    {
        $rules = [
            'title'                 => 'required|min_length[3]|max_length[200]',
            'description'           => 'required|min_length[10]',
            'college_id'            => 'required|integer',
            'venue'                 => 'required|max_length[200]',
            'start_date'            => 'required',
            'end_date'              => 'required',
            'registration_start'    => 'required',
            'registration_deadline' => 'required',
            'max_participants'      => 'required|integer|greater_than[0]',
            'max_team_size'         => 'required|integer|greater_than[0]',
            'total_rounds'          => 'required|integer|greater_than[0]|less_than_equal_to[10]',
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('error', implode(' ', $this->validator->getErrors()));
        }

        $bannerPath = null;
        $bannerFile = $this->request->getFile('banner');
        if ($bannerFile && $bannerFile->isValid() && ! $bannerFile->hasMoved()) {
            $up = (new FileUploadService($this->db))->storePublic($bannerFile, 'banners', ['png', 'jpg', 'jpeg', 'webp'], 4096);
            if (! $up['ok']) {
                return redirect()->back()->withInput()->with('error', $up['error']);
            }
            $bannerPath = $up['relative_path'];
        }

        $now             = date('Y-m-d H:i:s');
        $title           = trim((string) $this->request->getPost('title'));
        $slug            = url_title($title, '-', true) . '-' . random_int(100, 999);
        $roundCount      = (int) $this->request->getPost('total_rounds');
        $startDate       = date('Y-m-d H:i:s', strtotime((string) $this->request->getPost('start_date')));
        $endDate         = date('Y-m-d H:i:s', strtotime((string) $this->request->getPost('end_date')));
        $regStart        = date('Y-m-d H:i:s', strtotime((string) $this->request->getPost('registration_start')));
        $regDeadline     = date('Y-m-d H:i:s', strtotime((string) $this->request->getPost('registration_deadline')));
        $minTeamSize     = max(1, (int) ($this->request->getPost('min_team_size') ?: 1));
        $maxTeamSize     = (int) $this->request->getPost('max_team_size');
        $regFee          = (float) ($this->request->getPost('registration_fee') ?: 0);

        if (strtotime($endDate) < strtotime($startDate)) {
            return redirect()->back()->withInput()->with('error', 'Event end date cannot be earlier than start date.');
        }
        if (strtotime($regDeadline) < strtotime($regStart)) {
            return redirect()->back()->withInput()->with('error', 'Registration deadline cannot be earlier than registration start.');
        }
        if ($minTeamSize > $maxTeamSize) {
            return redirect()->back()->withInput()->with('error', 'Minimum team size cannot exceed maximum team size.');
        }
        if ($regFee < 0) {
            return redirect()->back()->withInput()->with('error', 'Registration fee cannot be negative.');
        }
        $isSuperAdmin    = has_role('super_admin');
        $requestedStatus = (string) ($this->request->getPost('status') ?: 'registration_open');
        $allowedStatuses = ['draft', 'upcoming', 'registration_open', 'registration_closed', 'ongoing', 'evaluation', 'results_published', 'completed', 'cancelled'];
        if (! in_array($requestedStatus, $allowedStatuses, true)) {
            $requestedStatus = 'registration_open';
        }

        $eventData = [
            'college_id'            => (int) $this->request->getPost('college_id'),
            'category_id'           => $this->request->getPost('category_id') ? (int) $this->request->getPost('category_id') : null,
            'created_by'            => $this->currentUserId(),
            'title'                 => $title,
            'slug'                  => $slug,
            'description'           => trim((string) $this->request->getPost('description')),
            'banner_path'           => $bannerPath,
            'event_type'            => (string) ($this->request->getPost('event_type') ?: 'hackathon'),
            'custom_event_label'    => trim((string) $this->request->getPost('custom_event_label')) ?: null,
            'delivery_mode'         => in_array((string) $this->request->getPost('delivery_mode'), ['offline', 'online', 'hybrid'], true) ? (string) $this->request->getPost('delivery_mode') : 'offline',
            'organizing_department' => trim((string) $this->request->getPost('organizing_department')),
            'venue'                 => trim((string) $this->request->getPost('venue')),
            'online_meeting_url'    => trim((string) $this->request->getPost('online_meeting_url')) ?: null,
            'start_date'            => $startDate,
            'end_date'              => $endDate,
            'registration_start'    => $regStart,
            'registration_deadline' => $regDeadline,
            'max_participants'      => (int) $this->request->getPost('max_participants'),
            'is_team_event'         => $this->request->getPost('is_team_event') ? 1 : 0,
            'min_team_size'         => $minTeamSize,
            'max_team_size'         => $maxTeamSize,
            'registration_fee'      => $regFee,
            'total_rounds'          => $roundCount,
            'status'                => $isSuperAdmin ? $requestedStatus : 'draft',
            'approval_status'       => $isSuperAdmin ? 'approved' : 'pending_approval',
            'requested_status'      => $requestedStatus,
            'approved_by'           => $isSuperAdmin ? $this->currentUserId() : null,
            'approved_at'           => $isSuperAdmin ? $now : null,
            'is_active'             => 1,
            'created_at'            => $now,
            'updated_at'            => $now,
        ];

        $settingsData = [
            'auto_approve_registration'  => $this->request->getPost('auto_approve_registration') ? 1 : 0,
            'require_kyc'                => $this->request->getPost('require_kyc') ? 1 : 0,
            'auto_generate_pass'         => $this->request->getPost('auto_generate_pass') ? 1 : 0,
            'anonymous_evaluation'       => 1,
            'score_aggregation_method'   => (string) ($this->request->getPost('score_aggregation_method') ?: 'weighted_average'),
            'tie_breaker_rule'           => (string) ($this->request->getPost('tie_breaker_rule') ?: 'final_round_score'),
            'allow_late_submission'      => 0,
            'generate_group_credentials' => $this->request->getPost('generate_group_credentials') ? 1 : 0,
            'updated_at'                 => $now,
        ];

        $eventId = $this->eventModel->createEventWithStarterRounds(
            $eventData,
            $settingsData,
            $roundCount,
            $this->rubricModel->getDefaultTemplateId(),
            $startDate,
            $endDate,
            $now
        );

        $this->audit->log('event.create', 'events', 'Created event: ' . $title . ($isSuperAdmin ? ' (Auto-approved)' : ' (Pending Super Admin approval)'), 'events', $eventId);

        if (! $isSuperAdmin) {
            $superAdmins = $this->db->table('users u')
                ->select('u.id')
                ->join('roles r', 'r.id = u.role_id')
                ->where('r.name', 'super_admin')
                ->where('u.is_active', 1)
                ->get()
                ->getResultArray();
            $creatorName = current_user()['name'] ?? 'College Organizer';
            foreach ($superAdmins as $sa) {
                $this->notifier->send(
                    (int) $sa['id'],
                    'Event Awaiting Super Admin Approval',
                    "{$creatorName} created \"{$title}\". Approve or reject it before it goes live on OUTPLAY.",
                    'warning',
                    $eventId,
                    '/admin/dashboard'
                );
            }

            return redirect()->to(base_url('teacher/events/manage/' . $eventId))
                ->with('success', "Event created with {$roundCount} rounds and sent to Super Admin for approval. It will not be posted publicly until Super Admin approves it.");
        }

        return redirect()->to(base_url('teacher/events/manage/' . $eventId))->with('success', 'Event created with ' . $roundCount . ' configurable rounds.');
    }

    public function edit(int $id)
    {
        $event = $this->eventModel->findActive($id);
        if (! $event) {
            return redirect()->to(base_url('teacher/events'))->with('error', 'Event not found.');
        }

        return $this->appTemplate('events/form', [
            'pageTitle'    => 'Edit Event: ' . $event['title'],
            'pageSubtitle' => 'Modify event configuration, dates, and evaluation settings',
            'event'        => $event,
            'settings'     => $this->eventSettingModel->getByEvent($id),
            'categories'   => $this->eventModel->getActiveCategories(),
            'colleges'     => $this->collegeModel->getActiveList(),
        ]);
    }

    public function update(int $id)
    {
        $event = $this->eventModel->findActive($id);
        if (! $event) {
            return redirect()->to(base_url('teacher/events'))->with('error', 'Event not found.');
        }

        $bannerPath = $event['banner_path'];
        $bannerFile = $this->request->getFile('banner');
        if ($bannerFile && $bannerFile->isValid() && ! $bannerFile->hasMoved()) {
            $uploadSvc = new FileUploadService($this->db);
            $up        = $uploadSvc->storePublic($bannerFile, 'banners', ['png', 'jpg', 'jpeg', 'webp'], 4096);
            if ($up['ok']) {
                if (! empty($event['banner_path']) && $event['banner_path'] !== $up['relative_path']) {
                    $uploadSvc->deletePublic($event['banner_path']);
                }
                $bannerPath = $up['relative_path'];
            }
        }

        $now             = date('Y-m-d H:i:s');
        $isSuperAdmin    = has_role('super_admin');
        $postedStatus    = (string) ($this->request->getPost('status') ?: ($event['status'] ?? 'draft'));
        $currentApproval = (string) ($event['approval_status'] ?? 'approved');

        $startDate   = date('Y-m-d H:i:s', strtotime((string) $this->request->getPost('start_date')));
        $endDate     = date('Y-m-d H:i:s', strtotime((string) $this->request->getPost('end_date')));
        $regStart    = date('Y-m-d H:i:s', strtotime((string) $this->request->getPost('registration_start')));
        $regDeadline = date('Y-m-d H:i:s', strtotime((string) $this->request->getPost('registration_deadline')));
        $minTeamSize = max(1, (int) ($this->request->getPost('min_team_size') ?: 1));
        $maxTeamSize = (int) $this->request->getPost('max_team_size');
        $regFee      = (float) ($this->request->getPost('registration_fee') ?: 0);

        if (strtotime($endDate) < strtotime($startDate)) {
            return redirect()->back()->withInput()->with('error', 'Event end date cannot be earlier than start date.');
        }
        if (strtotime($regDeadline) < strtotime($regStart)) {
            return redirect()->back()->withInput()->with('error', 'Registration deadline cannot be earlier than registration start.');
        }
        if ($minTeamSize > $maxTeamSize || $maxTeamSize <= 0) {
            return redirect()->back()->withInput()->with('error', 'Team sizes must be valid positive integers with min <= max.');
        }
        if ($regFee < 0) {
            return redirect()->back()->withInput()->with('error', 'Registration fee cannot be negative.');
        }

        $updatePayload = [
            'college_id'            => (int) $this->request->getPost('college_id'),
            'category_id'           => $this->request->getPost('category_id') ? (int) $this->request->getPost('category_id') : null,
            'title'                 => trim((string) $this->request->getPost('title')),
            'description'           => trim((string) $this->request->getPost('description')),
            'banner_path'           => $bannerPath,
            'event_type'            => (string) ($this->request->getPost('event_type') ?: 'hackathon'),
            'custom_event_label'    => trim((string) $this->request->getPost('custom_event_label')) ?: null,
            'delivery_mode'         => in_array((string) $this->request->getPost('delivery_mode'), ['offline', 'online', 'hybrid'], true) ? (string) $this->request->getPost('delivery_mode') : 'offline',
            'organizing_department' => trim((string) $this->request->getPost('organizing_department')),
            'venue'                 => trim((string) $this->request->getPost('venue')),
            'online_meeting_url'    => trim((string) $this->request->getPost('online_meeting_url')) ?: null,
            'start_date'            => $startDate,
            'end_date'              => $endDate,
            'registration_start'    => $regStart,
            'registration_deadline' => $regDeadline,
            'max_participants'      => max(1, (int) $this->request->getPost('max_participants')),
            'is_team_event'         => $this->request->getPost('is_team_event') ? 1 : 0,
            'min_team_size'         => $minTeamSize,
            'max_team_size'         => $maxTeamSize,
            'registration_fee'      => $regFee,
            'requested_status'      => $postedStatus,
            'updated_at'            => $now,
        ];

        if ($isSuperAdmin || $currentApproval === 'approved') {
            $updatePayload['status'] = $postedStatus;
        } else {
            // Keep unapproved or previously rejected events hidden until Super Admin approves
            $updatePayload['status']          = 'draft';
            $updatePayload['approval_status'] = 'pending_approval';
        }

        $this->eventModel->update($id, $updatePayload);

        $this->eventSettingModel->updateByEvent($id, [
            'auto_approve_registration'  => $this->request->getPost('auto_approve_registration') ? 1 : 0,
            'require_kyc'                => $this->request->getPost('require_kyc') ? 1 : 0,
            'auto_generate_pass'         => $this->request->getPost('auto_generate_pass') ? 1 : 0,
            'score_aggregation_method'   => (string) ($this->request->getPost('score_aggregation_method') ?: 'weighted_average'),
            'tie_breaker_rule'           => (string) ($this->request->getPost('tie_breaker_rule') ?: 'final_round_score'),
            'generate_group_credentials' => $this->request->getPost('generate_group_credentials') ? 1 : 0,
            'updated_at'                 => $now,
        ]);

        $this->audit->log('event.update', 'events', 'Updated event ID ' . $id, 'events', $id);
        return redirect()->to(base_url('teacher/events/manage/' . $id))->with('success', 'Event details updated.');
    }

    public function manage(int $id)
    {
        $event = $this->eventModel->findActiveWithDetails($id);
        if (! $event) {
            return redirect()->to(base_url('teacher/events'))->with('error', 'Event not found.');
        }

        $rounds  = $this->roundModel->getByEventWithRubricTitle($id);
        $rules   = $this->ruleModel->getByEvent($id);
        $topics  = $this->topicModel->getByEvent($id);
        $rubrics = $this->rubricModel->getAllOrderedForSelect();
        $stats   = $this->eventModel->getManageStats($id);

        return $this->appTemplate('events/manage', [
            'pageTitle'    => $event['title'],
            'pageSubtitle' => 'Event control center: rounds, rules, project topics, and lifecycle status',
            'event'        => $event,
            'rounds'       => $rounds,
            'rules'        => $rules,
            'topics'       => $topics,
            'rubrics'      => $rubrics,
            'stats'        => $stats,
        ]);
    }

    public function updateStatus(int $id)
    {
        $event = $this->eventModel->findActive($id);
        if (! $event) {
            return redirect()->to(base_url('teacher/events'))->with('error', 'Event not found.');
        }

        $status  = (string) $this->request->getPost('status');
        $allowed = ['draft', 'upcoming', 'registration_open', 'registration_closed', 'ongoing', 'evaluation', 'results_published', 'completed', 'cancelled'];
        if (! in_array($status, $allowed, true)) {
            return redirect()->back()->with('error', 'Invalid status.');
        }

        if (! has_role('super_admin') && ($event['approval_status'] ?? 'approved') !== 'approved' && $status !== 'draft') {
            $this->eventModel->update($id, [
                'requested_status' => $status,
                'status'           => 'draft',
                'approval_status'  => 'pending_approval',
                'updated_at'       => date('Y-m-d H:i:s'),
            ]);

            return redirect()->to(base_url('teacher/events/manage/' . $id))
                ->with('warning', 'This event cannot be posted publicly until Super Admin approves it. Desired status "' . ucwords(str_replace('_', ' ', $status)) . '" was saved for after approval.');
        }

        $this->eventModel->update($id, ['status' => $status, 'updated_at' => date('Y-m-d H:i:s')]);
        $this->audit->log('event.status', 'events', "Changed event {$id} status to {$status}", 'events', $id);
        return redirect()->to($this->safeRedirectUrl(base_url('teacher/events/manage/' . $id)))
            ->with('success', 'Event status updated to ' . ucwords(str_replace('_', ' ', $status)) . '.');
    }

    public function delete(int $id)
    {
        if (! has_permission('events.delete')) {
            return redirect()->back()->with('error', 'Unauthorized.');
        }
        $event = $this->eventModel->findActive($id);
        if ($event && ! empty($event['banner_path'])) {
            (new FileUploadService($this->db))->deletePublic((string) $event['banner_path']);
        }
        $this->eventModel->update($id, ['deleted_at' => date('Y-m-d H:i:s'), 'is_active' => 0, 'banner_path' => null]);
        $this->audit->log('event.delete', 'events', "Archived/deleted event ID {$id}", 'events', $id);
        return redirect()->to(base_url('teacher/events'))->with('success', 'Event deleted.');
    }

    public function addRule(int $eventId)
    {
        $title = trim((string) $this->request->getPost('rule_title'));
        $desc  = trim((string) $this->request->getPost('rule_description'));
        if ($title === '' || $desc === '') {
            return redirect()->back()->with('error', 'Rule title and description are required.');
        }
        $count = $this->ruleModel->where('event_id', $eventId)->countAllResults();
        $now   = date('Y-m-d H:i:s');
        $this->ruleModel->insert([
            'event_id'         => $eventId,
            'rule_title'       => $title,
            'rule_description' => $desc,
            'sort_order'       => $count + 1,
            'created_at'       => $now,
            'updated_at'       => $now,
        ]);
        return redirect()->to(base_url('teacher/events/manage/' . $eventId))->with('success', 'Event rule added.');
    }

    public function deleteRule(int $ruleId)
    {
        $rule = $this->ruleModel->find($ruleId);
        if ($rule) {
            $this->ruleModel->delete($ruleId);
            return redirect()->to(base_url('teacher/events/manage/' . $rule['event_id']))->with('success', 'Rule removed.');
        }
        return redirect()->back();
    }

    public function addTopic(int $eventId)
    {
        $title  = trim((string) $this->request->getPost('title'));
        $domain = trim((string) $this->request->getPost('domain'));
        $desc   = trim((string) $this->request->getPost('description'));
        if ($title === '' || $domain === '') {
            return redirect()->back()->with('error', 'Topic title and domain are required.');
        }
        $now = date('Y-m-d H:i:s');
        $this->topicModel->insert([
            'event_id'             => $eventId,
            'title'                => $title,
            'domain'               => $domain,
            'difficulty'           => (string) ($this->request->getPost('difficulty') ?: 'intermediate'),
            'description'          => $desc,
            'suggested_tech_stack' => trim((string) $this->request->getPost('suggested_tech_stack')),
            'created_by'           => $this->currentUserId(),
            'created_at'           => $now,
            'updated_at'           => $now,
        ]);
        return redirect()->to(base_url('teacher/events/manage/' . $eventId))->with('success', 'Project topic added.');
    }

    public function generateTopics(int $eventId)
    {
        $domain = trim((string) $this->request->getPost('domain')) ?: 'Smart Campus';
        $count  = min(10, max(1, (int) ($this->request->getPost('count') ?: 3)));

        $templates = [
            ['Automated %s Compliance & Audit Portal',       'Build a role-based workflow platform with tamper-evident audit trails and PDF reporting.', 'PHP 8, CodeIgniter 4, MySQL, Bootstrap 5'],
            ['Predictive %s Resource & Capacity Optimizer',  'Forecast demand spikes and optimize allocation across campus assets using historical analytics.', 'CodeIgniter 4, MySQL, Chart.js'],
            ['Real-Time %s Verification & QR Pass Engine',   'Create a mobile-first QR verification and duplicate-prevention gate system.', 'PHP, MySQL, HTML5 QR Scanner'],
            ['Transparent %s Peer Evaluation & Rubric Suite','Eliminate bias in competitive reviews using blinded IDs and weighted scoring.', 'CodeIgniter 4, MySQL, AJAX'],
            ['Interactive 3D %s Spatial Operations Monitor', 'Provide an interactive 3D terminal layout and capacity alert dashboard.', 'Three.js, Bootstrap 5, PHP, MySQL'],
        ];

        $now = date('Y-m-d H:i:s');
        for ($i = 0; $i < $count; $i++) {
            $tpl = $templates[$i % count($templates)];
            $this->topicModel->insert([
                'event_id'             => $eventId,
                'title'                => sprintf($tpl[0], $domain) . ' #' . random_int(10, 99),
                'domain'               => $domain,
                'difficulty'           => ['beginner', 'intermediate', 'advanced'][$i % 3],
                'description'          => $tpl[1],
                'suggested_tech_stack' => $tpl[2],
                'created_by'           => $this->currentUserId(),
                'created_at'           => $now,
                'updated_at'           => $now,
            ]);
        }

        $this->audit->log('topics.generate', 'events', "Generated {$count} topics for event {$eventId}", 'events', $eventId);
        return redirect()->to(base_url('teacher/events/manage/' . $eventId))->with('success', "Generated {$count} project topics under {$domain}.");
    }
}

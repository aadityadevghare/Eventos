<?php

namespace App\Controllers\Teacher;

use App\Controllers\BaseController;
use App\Services\FileUploadService;

class EventController extends BaseController
{
    public function index(): string
    {
        $status   = (string) $this->request->getGet('status');
        $category = (string) $this->request->getGet('category');
        $q        = trim((string) $this->request->getGet('q'));

        $b = $this->db->table('events e')
            ->select('e.*, c.name AS college_name, ec.name AS category_name, u.name AS creator_name, (SELECT COUNT(*) FROM registrations r WHERE r.event_id = e.id AND r.approval_status = "approved") AS participant_count')
            ->join('colleges c', 'c.id = e.college_id', 'left')
            ->join('event_categories ec', 'ec.id = e.category_id', 'left')
            ->join('users u', 'u.id = e.created_by', 'left')
            ->where('e.deleted_at IS NULL', null, false);

        if ($this->currentCollegeId() && ! has_role('super_admin')) {
            $b->where('e.college_id', $this->currentCollegeId());
        }
        if ($status !== '') {
            $b->where('e.status', $status);
        }
        if ($category !== '') {
            $b->where('e.category_id', (int) $category);
        }
        if ($q !== '') {
            $b->groupStart()->like('e.title', $q)->orLike('e.venue', $q)->orLike('e.organizing_department', $q)->groupEnd();
        }

        $events     = $b->orderBy('e.created_at', 'DESC')->get()->getResultArray();
        $categories = $this->db->table('event_categories')->where('is_active', 1)->get()->getResultArray();

        return $this->render('events/index', [
            'pageTitle'    => 'Event Management',
            'pageSubtitle' => 'Create, configure, filter, and monitor events and hackathons',
            'events'       => $events,
            'categories'   => $categories,
            'filters'      => ['status' => $status, 'category' => $category, 'q' => $q],
        ]);
    }

    public function create(): string
    {
        $categories = $this->db->table('event_categories')->where('is_active', 1)->get()->getResultArray();
        $colleges   = $this->db->table('colleges')->where('is_active', 1)->get()->getResultArray();

        return $this->render('events/form', [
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

        $now        = date('Y-m-d H:i:s');
        $title      = trim((string) $this->request->getPost('title'));
        $slug       = url_title($title, '-', true) . '-' . random_int(100, 999);
        $roundCount = (int) $this->request->getPost('total_rounds');

        $this->db->transStart();

        $this->db->table('events')->insert([
            'college_id'            => (int) $this->request->getPost('college_id'),
            'category_id'           => $this->request->getPost('category_id') ? (int) $this->request->getPost('category_id') : null,
            'created_by'            => $this->currentUserId(),
            'title'                 => $title,
            'slug'                  => $slug,
            'description'           => trim((string) $this->request->getPost('description')),
            'banner_path'           => $bannerPath,
            'event_type'            => (string) ($this->request->getPost('event_type') ?: 'hackathon'),
            'organizing_department' => trim((string) $this->request->getPost('organizing_department')),
            'venue'                 => trim((string) $this->request->getPost('venue')),
            'start_date'            => date('Y-m-d H:i:s', strtotime((string) $this->request->getPost('start_date'))),
            'end_date'              => date('Y-m-d H:i:s', strtotime((string) $this->request->getPost('end_date'))),
            'registration_start'    => date('Y-m-d H:i:s', strtotime((string) $this->request->getPost('registration_start'))),
            'registration_deadline' => date('Y-m-d H:i:s', strtotime((string) $this->request->getPost('registration_deadline'))),
            'max_participants'      => (int) $this->request->getPost('max_participants'),
            'is_team_event'         => $this->request->getPost('is_team_event') ? 1 : 0,
            'min_team_size'         => max(1, (int) ($this->request->getPost('min_team_size') ?: 1)),
            'max_team_size'         => (int) $this->request->getPost('max_team_size'),
            'registration_fee'      => (float) ($this->request->getPost('registration_fee') ?: 0),
            'total_rounds'          => $roundCount,
            'status'                => (string) ($this->request->getPost('status') ?: 'draft'),
            'is_active'             => 1,
            'created_at'            => $now,
            'updated_at'            => $now,
        ]);
        $eventId = (int) $this->db->insertID();

        $this->db->table('event_settings')->insert([
            'event_id'                   => $eventId,
            'auto_approve_registration'  => $this->request->getPost('auto_approve_registration') ? 1 : 0,
            'require_kyc'                => $this->request->getPost('require_kyc') ? 1 : 0,
            'auto_generate_pass'         => $this->request->getPost('auto_generate_pass') ? 1 : 0,
            'anonymous_evaluation'       => 1,
            'score_aggregation_method'   => (string) ($this->request->getPost('score_aggregation_method') ?: 'weighted_average'),
            'tie_breaker_rule'           => (string) ($this->request->getPost('tie_breaker_rule') ?: 'final_round_score'),
            'allow_late_submission'      => 0,
            'generate_group_credentials' => $this->request->getPost('generate_group_credentials') ? 1 : 0,
            'updated_at'                 => $now,
        ]);

        // Create configurable N rounds automatically as starter structure
        $defaultRubric = $this->db->table('evaluation_rubrics')->where('is_template', 1)->get()->getRowArray();
        $weightEach    = round(100 / max(1, $roundCount), 2);
        for ($i = 1; $i <= $roundCount; $i++) {
            $this->db->table('event_rounds')->insert([
                'event_id'            => $eventId,
                'round_number'        => $i,
                'round_name'          => $i === $roundCount ? "Round {$i}: Final Evaluation" : "Round {$i}: Evaluation Stage {$i}",
                'description'         => "Configurable evaluation round {$i}",
                'start_date'          => date('Y-m-d H:i:s', strtotime((string) $this->request->getPost('start_date'))),
                'end_date'            => date('Y-m-d H:i:s', strtotime((string) $this->request->getPost('end_date'))),
                'submission_deadline' => date('Y-m-d H:i:s', strtotime((string) $this->request->getPost('end_date'))),
                'max_marks'           => 100.00,
                'weightage'           => $weightEach,
                'judges_required'     => 2,
                'qualification_type'  => $i === $roundCount ? 'top_n' : 'all',
                'qualification_value' => $i === $roundCount ? 3 : null,
                'is_final_round'      => $i === $roundCount ? 1 : 0,
                'rubric_id'           => $defaultRubric['id'] ?? null,
                'status'              => $i === 1 ? 'active' : 'upcoming',
                'created_at'          => $now,
                'updated_at'          => $now,
            ]);
        }

        $this->db->transComplete();

        $this->audit->log('event.create', 'events', 'Created event: ' . $title, 'events', $eventId);

        return redirect()->to(base_url('teacher/events/manage/' . $eventId))->with('success', 'Event created with ' . $roundCount . ' configurable rounds.');
    }

    public function edit(int $id)
    {
        $event = $this->db->table('events')->where('id', $id)->where('deleted_at IS NULL', null, false)->get()->getRowArray();
        if (! $event) {
            return redirect()->to(base_url('teacher/events'))->with('error', 'Event not found.');
        }

        return $this->render('events/form', [
            'pageTitle'    => 'Edit Event: ' . $event['title'],
            'pageSubtitle' => 'Modify event configuration, dates, and evaluation settings',
            'event'        => $event,
            'settings'     => $this->db->table('event_settings')->where('event_id', $id)->get()->getRowArray(),
            'categories'   => $this->db->table('event_categories')->where('is_active', 1)->get()->getResultArray(),
            'colleges'     => $this->db->table('colleges')->where('is_active', 1)->get()->getResultArray(),
        ]);
    }

    public function update(int $id)
    {
        $event = $this->db->table('events')->where('id', $id)->where('deleted_at IS NULL', null, false)->get()->getRowArray();
        if (! $event) {
            return redirect()->to(base_url('teacher/events'))->with('error', 'Event not found.');
        }

        $bannerPath = $event['banner_path'];
        $bannerFile = $this->request->getFile('banner');
        if ($bannerFile && $bannerFile->isValid() && ! $bannerFile->hasMoved()) {
            $up = (new FileUploadService($this->db))->storePublic($bannerFile, 'banners', ['png', 'jpg', 'jpeg', 'webp'], 4096);
            if ($up['ok']) {
                $bannerPath = $up['relative_path'];
            }
        }

        $now = date('Y-m-d H:i:s');
        $this->db->table('events')->where('id', $id)->update([
            'college_id'            => (int) $this->request->getPost('college_id'),
            'category_id'           => $this->request->getPost('category_id') ? (int) $this->request->getPost('category_id') : null,
            'title'                 => trim((string) $this->request->getPost('title')),
            'description'           => trim((string) $this->request->getPost('description')),
            'banner_path'           => $bannerPath,
            'event_type'            => (string) $this->request->getPost('event_type'),
            'organizing_department' => trim((string) $this->request->getPost('organizing_department')),
            'venue'                 => trim((string) $this->request->getPost('venue')),
            'start_date'            => date('Y-m-d H:i:s', strtotime((string) $this->request->getPost('start_date'))),
            'end_date'              => date('Y-m-d H:i:s', strtotime((string) $this->request->getPost('end_date'))),
            'registration_start'    => date('Y-m-d H:i:s', strtotime((string) $this->request->getPost('registration_start'))),
            'registration_deadline' => date('Y-m-d H:i:s', strtotime((string) $this->request->getPost('registration_deadline'))),
            'max_participants'      => (int) $this->request->getPost('max_participants'),
            'is_team_event'         => $this->request->getPost('is_team_event') ? 1 : 0,
            'min_team_size'         => max(1, (int) ($this->request->getPost('min_team_size') ?: 1)),
            'max_team_size'         => (int) $this->request->getPost('max_team_size'),
            'registration_fee'      => (float) ($this->request->getPost('registration_fee') ?: 0),
            'status'                => (string) $this->request->getPost('status'),
            'updated_at'            => $now,
        ]);

        $this->db->table('event_settings')->where('event_id', $id)->update([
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
        $event = $this->db->table('events e')
            ->select('e.*, c.name AS college_name, ec.name AS category_name')
            ->join('colleges c', 'c.id = e.college_id', 'left')
            ->join('event_categories ec', 'ec.id = e.category_id', 'left')
            ->where('e.id', $id)
            ->where('e.deleted_at IS NULL', null, false)
            ->get()
            ->getRowArray();

        if (! $event) {
            return redirect()->to(base_url('teacher/events'))->with('error', 'Event not found.');
        }

        $rounds = $this->db->table('event_rounds r')
            ->select('r.*, er.title AS rubric_title')
            ->join('evaluation_rubrics er', 'er.id = r.rubric_id', 'left')
            ->where('r.event_id', $id)
            ->orderBy('r.round_number', 'ASC')
            ->get()
            ->getResultArray();

        $rules   = $this->db->table('event_rules')->where('event_id', $id)->orderBy('sort_order', 'ASC')->get()->getResultArray();
        $topics  = $this->db->table('project_topics')->where('event_id', $id)->orderBy('id', 'DESC')->get()->getResultArray();
        $rubrics = $this->db->table('evaluation_rubrics')->orderBy('is_template', 'DESC')->orderBy('title', 'ASC')->get()->getResultArray();

        $stats = [
            'registrations' => $this->db->table('registrations')->where('event_id', $id)->countAllResults(),
            'approved'      => $this->db->table('registrations')->where(['event_id' => $id, 'approval_status' => 'approved'])->countAllResults(),
            'teams'         => $this->db->table('teams')->where('event_id', $id)->countAllResults(),
            'submissions'   => $this->db->table('project_submissions')->where('event_id', $id)->countAllResults(),
        ];

        return $this->render('events/manage', [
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
        $status  = (string) $this->request->getPost('status');
        $allowed = ['draft', 'upcoming', 'registration_open', 'registration_closed', 'ongoing', 'evaluation', 'results_published', 'completed', 'cancelled'];
        if (! in_array($status, $allowed, true)) {
            return redirect()->back()->with('error', 'Invalid status.');
        }
        $this->db->table('events')->where('id', $id)->update(['status' => $status, 'updated_at' => date('Y-m-d H:i:s')]);
        $this->audit->log('event.status', 'events', "Changed event {$id} status to {$status}", 'events', $id);
        return redirect()->to(base_url('teacher/events/manage/' . $id))->with('success', 'Event status updated to ' . ucwords(str_replace('_', ' ', $status)) . '.');
    }

    public function delete(int $id)
    {
        if (! has_role(['super_admin', 'college_president', 'teacher'])) {
            return redirect()->back()->with('error', 'Unauthorized.');
        }
        $this->db->table('events')->where('id', $id)->update(['deleted_at' => date('Y-m-d H:i:s'), 'is_active' => 0]);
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
        $count = $this->db->table('event_rules')->where('event_id', $eventId)->countAllResults();
        $now   = date('Y-m-d H:i:s');
        $this->db->table('event_rules')->insert([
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
        $rule = $this->db->table('event_rules')->where('id', $ruleId)->get()->getRowArray();
        if ($rule) {
            $this->db->table('event_rules')->where('id', $ruleId)->delete();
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
        $this->db->table('project_topics')->insert([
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
            $this->db->table('project_topics')->insert([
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

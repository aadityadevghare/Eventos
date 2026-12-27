<?php

namespace App\Models;

use CodeIgniter\Model;

class EventModel extends Model
{
    protected $table            = 'events';
    protected $primaryKey       = 'id';
    protected $returnType       = 'array';
    protected $useAutoIncrement = true;
    protected $allowedFields    = [
        'college_id',
        'category_id',
        'created_by',
        'title',
        'slug',
        'description',
        'banner_path',
        'event_type',
        'custom_event_label',
        'delivery_mode',
        'organizing_department',
        'venue',
        'online_meeting_url',
        'start_date',
        'end_date',
        'registration_start',
        'registration_deadline',
        'max_participants',
        'is_team_event',
        'min_team_size',
        'max_team_size',
        'registration_fee',
        'total_rounds',
        'status',
        'approval_status',
        'requested_status',
        'approved_by',
        'approved_at',
        'approval_remarks',
        'results_published_at',
        'marks_revealed',
        'is_active',
        'created_at',
        'updated_at',
        'deleted_at',
    ];

    public function getPublicFeatured(int $limit = 6): array
    {
        return $this->db->table($this->table . ' e')
            ->select('e.*, c.name AS college_name, ec.name AS category_name')
            ->join('colleges c', 'c.id = e.college_id', 'left')
            ->join('event_categories ec', 'ec.id = e.category_id', 'left')
            ->where('e.deleted_at IS NULL', null, false)
            ->where('e.approval_status', 'approved')
            ->whereIn('e.status', ['upcoming', 'registration_open', 'ongoing', 'evaluation', 'results_published'])
            ->orderBy('e.start_date', 'ASC')
            ->limit($limit)
            ->get()
            ->getResultArray();
    }

    public function getAllActiveEvents(): array
    {
        return $this->db->table($this->table)
            ->where('deleted_at IS NULL', null, false)
            ->orderBy('created_at', 'DESC')
            ->get()
            ->getResultArray();
    }

    public function getFilteredEvents(?int $collegeId, bool $isSuperAdmin, array $filters = []): array
    {
        $b = $this->db->table($this->table . ' e')
            ->select('e.*, c.name AS college_name, ec.name AS category_name, u.name AS creator_name, ap.name AS approver_name, (SELECT COUNT(*) FROM registrations r WHERE r.event_id = e.id AND r.approval_status = "approved") AS participant_count')
            ->join('colleges c', 'c.id = e.college_id', 'left')
            ->join('event_categories ec', 'ec.id = e.category_id', 'left')
            ->join('users u', 'u.id = e.created_by', 'left')
            ->join('users ap', 'ap.id = e.approved_by', 'left')
            ->where('e.deleted_at IS NULL', null, false);

        if ($collegeId && ! $isSuperAdmin) {
            $b->where('e.college_id', $collegeId);
        }
        if (! empty($filters['approval_status'])) {
            $b->where('e.approval_status', (string) $filters['approval_status']);
        }
        if (! empty($filters['status'])) {
            $b->where('e.status', (string) $filters['status']);
        }
        if (! empty($filters['category'])) {
            $b->where('e.category_id', (int) $filters['category']);
        }
        if (! empty($filters['q'])) {
            $q = (string) $filters['q'];
            $b->groupStart()->like('e.title', $q)->orLike('e.venue', $q)->orLike('e.organizing_department', $q)->groupEnd();
        }

        return $b->orderBy('e.created_at', 'DESC')->get()->getResultArray();
    }

    public function getTeacherDashboardEvents(?int $collegeId, bool $isSuperAdmin): array
    {
        $b = $this->db->table($this->table . ' e')
            ->select('e.*, (SELECT COUNT(*) FROM registrations r WHERE r.event_id = e.id AND r.approval_status = "approved") AS participant_count, (SELECT COUNT(*) FROM teams t WHERE t.event_id = e.id) AS team_count, (SELECT COUNT(*) FROM project_submissions ps WHERE ps.event_id = e.id) AS submission_count')
            ->where('e.deleted_at IS NULL', null, false);

        if ($collegeId && ! $isSuperAdmin) {
            $b->where('e.college_id', $collegeId);
        }

        return $b->orderBy('e.created_at', 'DESC')->get()->getResultArray();
    }

    public function getPresidentDashboardEvents(?int $collegeId): array
    {
        $b = $this->db->table($this->table . ' e')
            ->select('e.*, ec.name AS category_name, u.name AS coordinator_name, (SELECT COUNT(*) FROM registrations r WHERE r.event_id = e.id AND r.approval_status = "approved") AS participant_count, (SELECT COUNT(*) FROM registrations r2 WHERE r2.event_id = e.id AND r2.approval_status = "pending") AS pending_reg_count, (SELECT COUNT(*) FROM project_submissions ps WHERE ps.event_id = e.id) AS submission_count, (SELECT COUNT(*) FROM judge_assignments ja WHERE ja.event_id = e.id) AS assigned_evals, (SELECT COUNT(*) FROM judge_assignments ja2 WHERE ja2.event_id = e.id AND ja2.assignment_status = "submitted") AS completed_evals, (SELECT COUNT(*) FROM certificates ct WHERE ct.event_id = e.id AND ct.status = "valid") AS certificate_count, (SELECT COALESCE(SUM(ee.amount), 0) FROM event_expenses ee WHERE ee.event_id = e.id AND ee.deleted_at IS NULL) AS total_expense')
            ->join('event_categories ec', 'ec.id = e.category_id', 'left')
            ->join('users u', 'u.id = e.created_by', 'left')
            ->where('e.deleted_at IS NULL', null, false);

        if ($collegeId) {
            $b->where('e.college_id', $collegeId);
        }

        return $b->orderBy('e.start_date', 'DESC')->get()->getResultArray();
    }

    public function getRecentWithDetails(int $limit = 6): array
    {
        return $this->db->table($this->table . ' e')
            ->select('e.*, c.name AS college_name, u.name AS creator_name, ap.name AS approver_name')
            ->join('colleges c', 'c.id = e.college_id', 'left')
            ->join('users u', 'u.id = e.created_by', 'left')
            ->join('users ap', 'ap.id = e.approved_by', 'left')
            ->where('e.deleted_at IS NULL', null, false)
            ->orderBy('e.created_at', 'DESC')
            ->limit($limit)
            ->get()
            ->getResultArray();
    }

    public function getPendingApprovalEvents(): array
    {
        return $this->db->table($this->table . ' e')
            ->select('e.*, c.name AS college_name, ec.name AS category_name, u.name AS creator_name, r.display_name AS creator_role')
            ->join('colleges c', 'c.id = e.college_id', 'left')
            ->join('event_categories ec', 'ec.id = e.category_id', 'left')
            ->join('users u', 'u.id = e.created_by', 'left')
            ->join('roles r', 'r.id = u.role_id', 'left')
            ->where('e.deleted_at IS NULL', null, false)
            ->where('e.approval_status', 'pending_approval')
            ->orderBy('e.created_at', 'DESC')
            ->get()
            ->getResultArray();
    }

    public function countPendingApproval(): int
    {
        return (int) $this->db->table($this->table)
            ->where('deleted_at IS NULL', null, false)
            ->where('approval_status', 'pending_approval')
            ->countAllResults();
    }

    public function countTotal(): int
    {
        return (int) $this->db->table($this->table)->where('deleted_at IS NULL', null, false)->countAllResults();
    }

    public function countActiveNow(): int
    {
        return (int) $this->db->table($this->table)
            ->where('approval_status', 'approved')
            ->whereIn('status', ['registration_open', 'ongoing', 'evaluation'])
            ->where('deleted_at IS NULL', null, false)
            ->countAllResults();
    }

    public function getActiveCategories(): array
    {
        return $this->db->table('event_categories')->where('is_active', 1)->get()->getResultArray();
    }

    public function findActiveWithDetails(int $eventId): ?array
    {
        $row = $this->db->table($this->table . ' e')
            ->select('e.*, c.name AS college_name, ec.name AS category_name, u.name AS creator_name, ap.name AS approver_name')
            ->join('colleges c', 'c.id = e.college_id', 'left')
            ->join('event_categories ec', 'ec.id = e.category_id', 'left')
            ->join('users u', 'u.id = e.created_by', 'left')
            ->join('users ap', 'ap.id = e.approved_by', 'left')
            ->where('e.id', $eventId)
            ->where('e.deleted_at IS NULL', null, false)
            ->get()
            ->getRowArray();

        return $row ?: null;
    }

    public function findActive(int $eventId): ?array
    {
        $row = $this->db->table($this->table)
            ->where('id', $eventId)
            ->where('deleted_at IS NULL', null, false)
            ->get()
            ->getRowArray();

        return $row ?: null;
    }

    public function getManageStats(int $eventId): array
    {
        return [
            'registrations' => (int) $this->db->table('registrations')->where('event_id', $eventId)->countAllResults(),
            'approved'      => (int) $this->db->table('registrations')->where(['event_id' => $eventId, 'approval_status' => 'approved'])->countAllResults(),
            'teams'         => (int) $this->db->table('teams')->where('event_id', $eventId)->countAllResults(),
            'submissions'   => (int) $this->db->table('project_submissions')->where('event_id', $eventId)->countAllResults(),
        ];
    }

    public function createEventWithStarterRounds(array $eventData, array $settingsData, int $roundCount, ?int $defaultRubricId, string $startDate, string $endDate, string $now): int
    {
        $this->db->transStart();
        $this->db->table($this->table)->insert($eventData);
        $eventId = (int) $this->db->insertID();

        $settingsData['event_id'] = $eventId;
        $this->db->table('event_settings')->insert($settingsData);

        $weightEach = round(100 / max(1, $roundCount), 2);
        for ($i = 1; $i <= $roundCount; $i++) {
            $this->db->table('event_rounds')->insert([
                'event_id'            => $eventId,
                'round_number'        => $i,
                'round_name'          => $i === $roundCount ? "Round {$i}: Final Evaluation" : "Round {$i}: Evaluation Stage {$i}",
                'description'         => "Configurable evaluation round {$i}",
                'start_date'          => $startDate,
                'end_date'            => $endDate,
                'submission_deadline' => $endDate,
                'max_marks'           => 100.00,
                'weightage'           => $weightEach,
                'judges_required'     => 2,
                'qualification_type'  => $i === $roundCount ? 'top_n' : 'all',
                'qualification_value' => $i === $roundCount ? 3 : null,
                'is_final_round'      => $i === $roundCount ? 1 : 0,
                'rubric_id'           => $defaultRubricId,
                'status'              => $i === 1 ? 'active' : 'upcoming',
                'created_at'          => $now,
                'updated_at'          => $now,
            ]);
        }
        $this->db->transComplete();

        return $eventId;
    }

    public function getStudentBrowseEvents(): array
    {
        return $this->db->table($this->table . ' e')
            ->select('e.*, c.name AS college_name, ec.name AS category_name, (SELECT COUNT(*) FROM registrations r WHERE r.event_id = e.id AND r.approval_status != "cancelled") AS registered_count')
            ->join('colleges c', 'c.id = e.college_id', 'left')
            ->join('event_categories ec', 'ec.id = e.category_id', 'left')
            ->where('e.deleted_at IS NULL', null, false)
            ->where('e.is_active', 1)
            ->where('e.approval_status', 'approved')
            ->whereIn('e.status', ['upcoming', 'registration_open', 'ongoing', 'evaluation', 'results_published'])
            ->orderBy('e.start_date', 'ASC')
            ->get()
            ->getResultArray();
    }
}

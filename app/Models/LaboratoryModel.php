<?php

namespace App\Models;

use CodeIgniter\Model;

class LaboratoryModel extends Model
{
    protected $table            = 'laboratories';
    protected $primaryKey       = 'id';
    protected $returnType       = 'array';
    protected $useAutoIncrement = true;
    protected $allowedFields    = [
        'college_id',
        'name',
        'room_code',
        'building',
        'floor',
        'lab_image_path',
        'ai_status',
        'ai_feedback',
        'ai_analysis_json',
        'layout_type',
        'layout_config',
        'rows_count',
        'cols_count',
        'total_capacity',
        'available_systems',
        'is_active',
        'created_at',
        'updated_at',
    ];

    public function getStudentAllocations(int $userId, array $teamIds = []): array
    {
        $b = $this->db->table('laboratory_allocations la')
            ->select('la.*, l.name AS lab_name, l.room_code, l.building, ls.seat_label, ls.system_code, e.title AS event_title')
            ->join('laboratories l', 'l.id = la.laboratory_id')
            ->join('laboratory_seats ls', 'ls.id = la.seat_id')
            ->join('events e', 'e.id = la.event_id')
            ->groupStart()
                ->where('la.user_id', $userId);

        if ($teamIds !== []) {
            $b->orWhereIn('la.team_id', $teamIds);
        }

        return $b->groupEnd()->get()->getResultArray();
    }

    public function getSummaryByEvent(int $eventId): array
    {
        return $this->db->table('laboratory_allocations la')
            ->select('l.name AS lab_name, l.room_code, l.total_capacity, COUNT(la.id) AS allocated_count')
            ->join('laboratories l', 'l.id = la.laboratory_id')
            ->where('la.event_id', $eventId)
            ->groupBy('la.laboratory_id, l.name, l.room_code, l.total_capacity')
            ->get()
            ->getResultArray();
    }

    public function countAllocatedByEvents(array $eventIds): int
    {
        if ($eventIds === []) {
            return 0;
        }
        return (int) $this->db->table('laboratory_allocations')->whereIn('event_id', $eventIds)->countAllResults();
    }

    public function getActiveLabsOrdered(): array
    {
        return $this->db->table($this->table)->where('is_active', 1)->orderBy('id', 'ASC')->get()->getResultArray();
    }

    public function roomCodeExists(string $roomCode): bool
    {
        return $this->db->table($this->table)->where('room_code', $roomCode)->countAllResults() > 0;
    }

    public function getUnassignedParticipants(int $eventId, array $allocatedUserIds): array
    {
        $b = $this->db->table('registrations r')
            ->select('r.user_id, r.team_id, r.approval_status, u.name, t.team_name')
            ->join('users u', 'u.id = r.user_id')
            ->join('teams t', 't.id = r.team_id', 'left')
            ->where('r.event_id', $eventId)
            ->whereIn('r.approval_status', ['approved', 'pending']);

        if ($allocatedUserIds !== []) {
            $b->whereNotIn('r.user_id', $allocatedUserIds);
        }

        return $b->get()->getResultArray();
    }

    public function getEventParticipantDemandCounts(int $eventId): array
    {
        return [
            'approved_participants' => (int) $this->db->table('registrations')->where(['event_id' => $eventId, 'approval_status' => 'approved'])->countAllResults(),
            'pending_participants'  => (int) $this->db->table('registrations')->where(['event_id' => $eventId, 'approval_status' => 'pending'])->countAllResults(),
            'teams_count'           => (int) $this->db->table('teams')->where('event_id', $eventId)->countAllResults(),
        ];
    }

    public function getRegisteredUsersForAssignment(int $eventId): array
    {
        return $this->db->table('registrations r')
            ->select('u.id AS user_id, u.name, u.email, r.team_id, r.approval_status, t.team_name, "student" AS role_name, "Participant" AS role_label')
            ->join('users u', 'u.id = r.user_id')
            ->join('teams t', 't.id = r.team_id', 'left')
            ->where('r.event_id', $eventId)
            ->whereIn('r.approval_status', ['approved', 'pending'])
            ->where('u.deleted_at IS NULL', null, false)
            ->orderBy('u.name', 'ASC')
            ->get()
            ->getResultArray();
    }

    public function getStaffAndJudgesForAssignment(): array
    {
        return $this->db->table('users u')
            ->select('u.id AS user_id, u.name, u.email, r.name AS role_name, r.display_name AS role_label')
            ->join('roles r', 'r.id = u.role_id')
            ->whereIn('r.name', ['judge', 'verifier', 'teacher', 'college_president', 'super_admin'])
            ->where('u.is_active', 1)
            ->where('u.deleted_at IS NULL', null, false)
            ->orderBy('r.id', 'ASC')
            ->orderBy('u.name', 'ASC')
            ->get()
            ->getResultArray();
    }

    public function getEventCoreUserIds(int $eventId, bool $includeAllStaff = false): array
    {
        $event   = $this->db->table('events')->where('id', $eventId)->get()->getRowArray();
        $coreIds = [];
        if ($event && ! empty($event['created_by'])) {
            $coreIds[] = (int) $event['created_by'];
        }
        foreach ($this->db->table('verification_staff_permissions')->where(['event_id' => $eventId, 'is_active' => 1])->get()->getResultArray() as $vp) {
            $coreIds[] = (int) $vp['user_id'];
        }
        foreach ($this->db->table('event_permissions')->where(['event_id' => $eventId, 'is_active' => 1])->get()->getResultArray() as $ep) {
            $coreIds[] = (int) $ep['user_id'];
        }
        if ($this->db->tableExists('core_members')) {
            foreach ($this->db->table('core_members')->where(['event_id' => $eventId, 'is_active' => 1])->where('user_id IS NOT NULL', null, false)->get()->getResultArray() as $cm) {
                $coreIds[] = (int) $cm['user_id'];
            }
        }
        if ($includeAllStaff) {
            $staffRows = $this->db->table('users u')
                ->select('u.id')
                ->join('roles r', 'r.id = u.role_id')
                ->whereIn('r.name', ['college_president', 'teacher', 'verifier'])
                ->where('u.is_active', 1)
                ->where('u.deleted_at IS NULL', null, false)
                ->get()
                ->getResultArray();
            foreach ($staffRows as $sr) {
                $coreIds[] = (int) $sr['id'];
            }
        }
        return array_values(array_unique($coreIds));
    }

    public function getEventJudgeUserIds(int $eventId): array
    {
        $assigned = array_map('intval', array_column(
            $this->db->table('judge_assignments')->select('judge_user_id')->where('event_id', $eventId)->get()->getResultArray(),
            'judge_user_id'
        ));
        $profiled = array_map('intval', array_column(
            $this->db->table('judge_profiles')->select('user_id')->where('event_id', $eventId)->get()->getResultArray(),
            'user_id'
        ));
        return array_values(array_unique(array_merge($assigned, $profiled)));
    }

    public function getParticipantsForAllocation(int $eventId, bool $includePending): array
    {
        $allowedStatuses = $includePending ? ['approved', 'pending'] : ['approved'];
        return $this->db->table('registrations')
            ->where('event_id', $eventId)
            ->whereIn('approval_status', $allowedStatuses)
            ->orderBy('team_id', 'ASC')
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();
    }

    public function findUserWithRoleName(int $userId): ?array
    {
        $row = $this->db->table('users u')
            ->select('u.id, u.name, r.name AS role_name')
            ->join('roles r', 'r.id = u.role_id')
            ->where('u.id', $userId)
            ->get()
            ->getRowArray();

        return $row ?: null;
    }

    public function findUserRegistrationForEvent(int $eventId, int $userId): ?array
    {
        $row = $this->db->table('registrations')->where(['event_id' => $eventId, 'user_id' => $userId])->get()->getRowArray();
        return $row ?: null;
    }
}

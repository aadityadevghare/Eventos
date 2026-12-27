<?php

namespace App\Models;

use CodeIgniter\Model;

class RegistrationModel extends Model
{
    protected $table            = 'registrations';
    protected $primaryKey       = 'id';
    protected $returnType       = 'array';
    protected $useAutoIncrement = true;
    protected $allowedFields    = [
        'registration_code',
        'event_id',
        'user_id',
        'team_id',
        'college_id',
        'registration_type',
        'kyc_status',
        'approval_status',
        'rejection_reason',
        'approved_by',
        'approved_at',
        'event_login_username',
        'created_at',
        'updated_at',
    ];

    public function getStudentRegistrations(int $userId): array
    {
        return $this->db->table($this->table . ' r')
            ->select('r.*, e.title AS event_title, e.start_date, e.end_date, e.venue, e.status AS event_status, e.marks_revealed, t.team_name, t.team_code, t.group_login_code')
            ->join('events e', 'e.id = r.event_id')
            ->join('teams t', 't.id = r.team_id', 'left')
            ->where('r.user_id', $userId)
            ->orderBy('e.start_date', 'ASC')
            ->get()
            ->getResultArray();
    }

    public function getForParticipantReview(int $eventId = 0): array
    {
        $b = $this->db->table($this->table . ' r')
            ->select('r.*, e.title AS event_title, u.name AS student_name, u.email AS student_email, u.department, c.name AS college_name, t.team_name, t.team_code, k.id AS kyc_id, k.full_name_on_id, k.college_id_number, k.original_filename, k.verification_status AS doc_status')
            ->join('events e', 'e.id = r.event_id')
            ->join('users u', 'u.id = r.user_id')
            ->join('colleges c', 'c.id = r.college_id', 'left')
            ->join('teams t', 't.id = r.team_id', 'left')
            ->join('kyc_documents k', 'k.registration_id = r.id', 'left');

        if ($eventId > 0) {
            $b->where('r.event_id', $eventId);
        }

        return $b->orderBy('r.created_at', 'DESC')->get()->getResultArray();
    }

    public function getCollegeParticipationStats(int $eventId): array
    {
        return $this->db->table($this->table . ' r')
            ->select('COALESCE(c.name, "Unspecified") AS college_name, COUNT(r.id) AS total_participants, SUM(CASE WHEN r.approval_status = "approved" THEN 1 ELSE 0 END) AS approved_count')
            ->join('colleges c', 'c.id = r.college_id', 'left')
            ->where('r.event_id', $eventId)
            ->groupBy('c.id, c.name')
            ->orderBy('total_participants', 'DESC')
            ->get()
            ->getResultArray();
    }

    public function getMultiEventParticipationTrace(int $limit = 50): array
    {
        return $this->db->table($this->table . ' r')
            ->select('u.name AS student_name, u.email, c.name AS college_name, COUNT(DISTINCT r.event_id) AS events_count, GROUP_CONCAT(DISTINCT e.title SEPARATOR " | ") AS event_list')
            ->join('users u', 'u.id = r.user_id')
            ->join('events e', 'e.id = r.event_id')
            ->join('colleges c', 'c.id = r.college_id', 'left')
            ->groupBy('r.user_id, u.name, u.email, c.name')
            ->orderBy('events_count', 'DESC')
            ->limit($limit)
            ->get()
            ->getResultArray();
    }

    public function countApproved(): int
    {
        return (int) $this->db->table($this->table)->where('approval_status', 'approved')->countAllResults();
    }

    public function countPendingKycByEvents(array $eventIds): int
    {
        if ($eventIds === []) {
            return 0;
        }
        return (int) $this->db->table($this->table)->whereIn('event_id', $eventIds)->where('kyc_status', 'pending')->countAllResults();
    }

    public function getByEventForExport(int $eventId): array
    {
        return $this->db->table($this->table . ' r')
            ->select('r.*, u.name, u.email, c.name AS college_name, t.team_name')
            ->join('users u', 'u.id = r.user_id')
            ->join('colleges c', 'c.id = r.college_id', 'left')
            ->join('teams t', 't.id = r.team_id', 'left')
            ->where('r.event_id', $eventId)
            ->get()
            ->getResultArray();
    }

    public function getApprovedForCertificateGeneration(int $eventId): array
    {
        return $this->db->table($this->table . ' r')
            ->select('r.*, u.name AS holder_name, u.email AS holder_email, c.name AS college_name, t.team_name')
            ->join('users u', 'u.id = r.user_id')
            ->join('colleges c', 'c.id = r.college_id', 'left')
            ->join('teams t', 't.id = r.team_id', 'left')
            ->where(['r.event_id' => $eventId, 'r.approval_status' => 'approved'])
            ->get()
            ->getResultArray();
    }

    public function getApprovedUserIdsByEvent(int $eventId): array
    {
        $rows = $this->db->table($this->table)
            ->select('user_id')
            ->where(['event_id' => $eventId, 'approval_status' => 'approved'])
            ->get()
            ->getResultArray();

        return array_column($rows, 'user_id');
    }

    public function getStudentRegMapByEvent(int $userId): array
    {
        $map = [];
        foreach ($this->db->table($this->table)->where('user_id', $userId)->get()->getResultArray() as $r) {
            $map[(int) $r['event_id']] = $r;
        }
        return $map;
    }

    public function findStudentActiveRegistration(int $eventId, int $userId): ?array
    {
        $row = $this->db->table($this->table)
            ->where(['event_id' => $eventId, 'user_id' => $userId])
            ->where('approval_status !=', 'cancelled')
            ->get()
            ->getRowArray();

        return $row ?: null;
    }

    public function countActiveByEvent(int $eventId): int
    {
        return (int) $this->db->table($this->table)
            ->where('event_id', $eventId)
            ->where('approval_status !=', 'cancelled')
            ->countAllResults();
    }

    public function getStudentTeamsOverview(int $userId): array
    {
        return $this->db->table($this->table . ' r')
            ->select('r.*, e.title AS event_title, e.max_team_size, e.is_team_event, t.team_name, t.team_code, t.group_login_code, t.leader_user_id, k.verification_status AS doc_status, k.college_id_number, k.original_filename')
            ->join('events e', 'e.id = r.event_id')
            ->join('teams t', 't.id = r.team_id', 'left')
            ->join('kyc_documents k', 'k.registration_id = r.id', 'left')
            ->where('r.user_id', $userId)
            ->orderBy('r.created_at', 'DESC')
            ->get()
            ->getResultArray();
    }

    public function getStudentActiveRegistrationsWithTeam(int $userId): array
    {
        return $this->db->table($this->table . ' r')
            ->select('r.*, e.title AS event_title, t.team_name')
            ->join('events e', 'e.id = r.event_id')
            ->join('teams t', 't.id = r.team_id', 'left')
            ->where('r.user_id', $userId)
            ->where('r.approval_status !=', 'cancelled')
            ->get()
            ->getResultArray();
    }

    public function findForUser(int $registrationId, int $userId): ?array
    {
        $row = $this->db->table($this->table)->where(['id' => $registrationId, 'user_id' => $userId])->get()->getRowArray();
        return $row ?: null;
    }
}

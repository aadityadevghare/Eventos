<?php

namespace App\Models;

use CodeIgniter\Model;

class TeamModel extends Model
{
    protected $table            = 'teams';
    protected $primaryKey       = 'id';
    protected $returnType       = 'array';
    protected $useAutoIncrement = true;
    protected $allowedFields    = [
        'event_id',
        'team_code',
        'team_name',
        'leader_user_id',
        'group_login_code',
        'topic_id',
        'status',
        'created_at',
        'updated_at',
    ];

    public function getMembers(int $teamId): array
    {
        return $this->db->table('team_members tm')
            ->select('tm.*, u.name, u.email, u.department')
            ->join('users u', 'u.id = tm.user_id')
            ->where('tm.team_id', $teamId)
            ->orderBy('tm.role_in_team', 'ASC')
            ->get()
            ->getResultArray();
    }

    public function getMemberRosterForTeam(int $teamId): array
    {
        return $this->db->table('team_members tm')
            ->select('tm.*, u.name, u.email, c.name AS college_name')
            ->join('users u', 'u.id = tm.user_id')
            ->join('colleges c', 'c.id = u.college_id', 'left')
            ->where('tm.team_id', $teamId)
            ->get()
            ->getResultArray();
    }

    public function findByEventAndCode(int $eventId, string $teamCode): ?array
    {
        $row = $this->db->table($this->table)->where(['event_id' => $eventId, 'team_code' => $teamCode])->get()->getRowArray();
        return $row ?: null;
    }

    public function countMembers(int $teamId): int
    {
        return (int) $this->db->table('team_members')->where('team_id', $teamId)->countAllResults();
    }

    public function addMemberRecord(int $teamId, int $userId, string $roleInTeam, string $now): void
    {
        $this->db->table('team_members')->insert([
            'team_id'      => $teamId,
            'user_id'      => $userId,
            'role_in_team' => $roleInTeam,
            'joined_at'    => $now,
        ]);
    }

    public function getTeamWithMaxSize(int $teamId): ?array
    {
        $row = $this->db->table($this->table . ' t')
            ->select('t.*, e.max_team_size')
            ->join('events e', 'e.id = t.event_id')
            ->where('t.id', $teamId)
            ->get()
            ->getRowArray();

        return $row ?: null;
    }

    public function addMemberWithRegistration(int $teamId, array $team, array $member, string $now): void
    {
        $this->db->transStart();
        $this->addMemberRecord($teamId, (int) $member['id'], 'member', $now);
        $this->db->table('registrations')->insert([
            'registration_code'    => 'REG-E' . $team['event_id'] . '-' . strtoupper(bin2hex(random_bytes(3))),
            'event_id'             => (int) $team['event_id'],
            'user_id'              => (int) $member['id'],
            'team_id'              => $teamId,
            'college_id'           => $member['college_id'],
            'registration_type'    => 'team',
            'kyc_status'           => 'pending',
            'approval_status'      => 'pending',
            'event_login_username' => 'EVT' . $team['event_id'] . '-U' . $member['id'],
            'created_at'           => $now,
            'updated_at'           => $now,
        ]);
        $this->db->transComplete();
    }

    public function removeMemberAndCancelRegistration(int $teamId, int $memberUserId, string $now): void
    {
        $this->db->transStart();
        $this->db->table('team_members')->where(['team_id' => $teamId, 'user_id' => $memberUserId])->delete();
        $regIds = array_column(
            $this->db->table('registrations')->select('id')->where(['team_id' => $teamId, 'user_id' => $memberUserId])->get()->getResultArray(),
            'id'
        );
        $this->db->table('registrations')->where(['team_id' => $teamId, 'user_id' => $memberUserId])->update([
            'team_id'         => null,
            'approval_status' => 'cancelled',
            'updated_at'      => $now,
        ]);
        if ($regIds !== []) {
            $this->db->table('event_passes')->whereIn('registration_id', $regIds)->update([
                'status'     => 'cancelled',
                'updated_at' => $now,
            ]);
        }
        $this->db->transComplete();
    }
}

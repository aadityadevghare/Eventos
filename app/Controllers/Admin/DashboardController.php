<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;

class DashboardController extends BaseController
{
    public function index(): string
    {
        $stats = [
            'colleges'     => $this->db->table('colleges')->where('is_active', 1)->countAllResults(),
            'users'        => $this->db->table('users')->where('deleted_at IS NULL', null, false)->countAllResults(),
            'teachers'     => $this->db->table('users u')->join('roles r', 'r.id = u.role_id')->where('r.name', 'teacher')->where('u.deleted_at IS NULL', null, false)->countAllResults(),
            'events'       => $this->db->table('events')->where('deleted_at IS NULL', null, false)->countAllResults(),
            'active_events'=> $this->db->table('events')->whereIn('status', ['registration_open', 'ongoing', 'evaluation'])->where('deleted_at IS NULL', null, false)->countAllResults(),
            'participants' => $this->db->table('registrations')->where('approval_status', 'approved')->countAllResults(),
            'certificates' => $this->db->table('certificates')->where('status', 'valid')->countAllResults(),
            'passes'       => $this->db->table('event_passes')->where('status !=', 'cancelled')->countAllResults(),
        ];

        $roleCounts = $this->db->table('roles r')
            ->select('r.display_name, COUNT(u.id) AS total')
            ->join('users u', 'u.role_id = r.id AND u.deleted_at IS NULL', 'left')
            ->groupBy('r.id, r.display_name')
            ->get()
            ->getResultArray();

        $recentEvents = $this->db->table('events e')
            ->select('e.*, c.name AS college_name, u.name AS creator_name')
            ->join('colleges c', 'c.id = e.college_id', 'left')
            ->join('users u', 'u.id = e.created_by', 'left')
            ->where('e.deleted_at IS NULL', null, false)
            ->orderBy('e.created_at', 'DESC')
            ->limit(6)
            ->get()
            ->getResultArray();

        $recentAudit = $this->db->table('audit_logs a')
            ->select('a.*, u.name AS actor_name')
            ->join('users u', 'u.id = a.user_id', 'left')
            ->orderBy('a.created_at', 'DESC')
            ->limit(10)
            ->get()
            ->getResultArray();

        return $this->render('admin/dashboard', [
            'pageTitle'    => 'Super Admin Dashboard',
            'pageSubtitle' => 'Platform-wide governance, accounts, events, and audit telemetry',
            'stats'        => $stats,
            'roleCounts'   => $roleCounts,
            'recentEvents' => $recentEvents,
            'recentAudit'  => $recentAudit,
        ]);
    }
}

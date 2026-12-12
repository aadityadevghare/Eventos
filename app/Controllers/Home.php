<?php

namespace App\Controllers;

use App\Services\AuthService;

/**
 * Home Controller
 * Renders the public landing page with live events and handles role-based dashboard redirects.
 */
class Home extends BaseController
{
    // =========================================================================
    // SECTION 1: PUBLIC LANDING PAGE
    // =========================================================================
    public function index(): string
    {
        $events     = [];
        $stats      = ['events' => 0, 'colleges' => 0, 'participants' => 0, 'certificates' => 0];
        $needsSetup = false;

        try {
            $events = $this->db->table('events e')
                ->select('e.*, c.name AS college_name, ec.name AS category_name')
                ->join('colleges c', 'c.id = e.college_id', 'left')
                ->join('event_categories ec', 'ec.id = e.category_id', 'left')
                ->where('e.deleted_at IS NULL', null, false)
                ->whereIn('e.status', ['upcoming', 'registration_open', 'ongoing', 'evaluation', 'results_published'])
                ->orderBy('e.start_date', 'ASC')
                ->limit(6)
                ->get()
                ->getResultArray();

            $stats['events']       = $this->db->table('events')->where('deleted_at IS NULL', null, false)->countAllResults();
            $stats['colleges']     = $this->db->table('colleges')->where('is_active', 1)->countAllResults();
            $stats['participants'] = $this->db->table('registrations')->where('approval_status', 'approved')->countAllResults();
            $stats['certificates'] = $this->db->table('certificates')->where('status', 'valid')->countAllResults();
        } catch (\Throwable $e) {
            $needsSetup = true;
        }

        return view('layouts/public', [
            'pageTitle'   => 'Drishya EventOS — Hackathon & Event Management Platform',
            'pageContent' => view('public/home', [
                'events'     => $events,
                'stats'      => $stats,
                'needsSetup' => $needsSetup,
            ]),
        ]);
    }

    // =========================================================================
    // SECTION 2: AUTHENTICATED ROLE DASHBOARD REDIRECT
    // =========================================================================
    public function dashboardRedirect()
    {
        $role = $this->currentRole();
        if (! $role) {
            return redirect()->to(base_url('login'));
        }

        return redirect()->to((new AuthService())->roleHomeUrl($role));
    }
}

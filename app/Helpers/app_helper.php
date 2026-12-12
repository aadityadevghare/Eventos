<?php

if (! function_exists('current_user')) {
    function current_user(): array
    {
        $session = session();
        if (! $session->get('auth_logged_in')) {
            return [];
        }
        return [
            'id'           => (int) $session->get('auth_user_id'),
            'name'         => (string) $session->get('auth_name'),
            'email'        => (string) $session->get('auth_email'),
            'username'     => (string) $session->get('auth_username'),
            'role'         => (string) $session->get('auth_role'),
            'role_display' => (string) $session->get('auth_role_display'),
            'college_id'   => $session->get('auth_college_id'),
            'college_name' => (string) $session->get('auth_college_name'),
            'permissions'  => $session->get('auth_permissions') ?? [],
        ];
    }
}

if (! function_exists('has_role')) {
    function has_role(string|array $roles): bool
    {
        $role = session()->get('auth_role');
        if (! $role) {
            return false;
        }
        return is_array($roles) ? in_array($role, $roles, true) : $role === $roles;
    }
}

if (! function_exists('has_permission')) {
    function has_permission(string $permission): bool
    {
        if (has_role('super_admin')) {
            return true;
        }
        $roleName = (string) session()->get('auth_role');
        if ($roleName === '') {
            return false;
        }

        // Load live role_permissions once per request so Role Matrix changes apply immediately
        static $liveRolePerms = [];
        if (! isset($liveRolePerms[$roleName])) {
            try {
                $db   = \Config\Database::connect();
                $rows = $db->table('role_permissions rp')
                    ->select('p.name')
                    ->join('roles r', 'r.id = rp.role_id')
                    ->join('permissions p', 'p.id = rp.permission_id')
                    ->where('r.name', $roleName)
                    ->get()
                    ->getResultArray();
                $liveRolePerms[$roleName] = array_column($rows, 'name');
                session()->set('auth_permissions', $liveRolePerms[$roleName]);
            } catch (\Throwable $e) {
                $liveRolePerms[$roleName] = session()->get('auth_permissions') ?? [];
            }
        }

        return in_array($permission, $liveRolePerms[$roleName], true);
    }
}

if (! function_exists('status_badge')) {
    function status_badge(string $status): string
    {
        $map = [
            'draft'               => 'secondary',
            'upcoming'            => 'info',
            'registration_open'   => 'success',
            'registration_closed' => 'warning',
            'ongoing'             => 'primary',
            'active'              => 'success',
            'evaluation'          => 'purple',
            'evaluating'          => 'purple',
            'results_published'   => 'success',
            'completed'           => 'dark',
            'cancelled'           => 'danger',
            'pending'             => 'warning',
            'approved'            => 'success',
            'verified'            => 'success',
            'valid'               => 'success',
            'checked_in'          => 'info',
            'submitted'           => 'primary',
            'locked'              => 'dark',
            'reopened'            => 'warning',
            'flagged'             => 'danger',
            'rejected'            => 'danger',
            'revoked'             => 'danger',
            'invalid'             => 'danger',
            'assigned'            => 'info',
            'in_progress'         => 'warning',
            'qualified'           => 'success',
            'eliminated'          => 'secondary',
            'cleared'             => 'success',
            'confirmed_duplicate' => 'danger',
        ];
        $cls   = $map[strtolower($status)] ?? 'secondary';
        $label = ucwords(str_replace('_', ' ', $status));
        if ($cls === 'purple') {
            return '<span class="badge rounded-pill bg-purple-soft text-purple">' . esc($label) . '</span>';
        }
        return '<span class="badge rounded-pill bg-' . $cls . '-subtle text-' . $cls . ' border border-' . $cls . '-subtle">' . esc($label) . '</span>';
    }
}

if (! function_exists('format_money')) {
    function format_money(float|string $amount): string
    {
        return '₹' . number_format((float) $amount, 2);
    }
}

if (! function_exists('time_ago')) {
    function time_ago(?string $datetime): string
    {
        if (! $datetime) {
            return '—';
        }
        $diff = time() - strtotime($datetime);
        if ($diff < 60) {
            return 'Just now';
        }
        if ($diff < 3600) {
            return floor($diff / 60) . 'm ago';
        }
        if ($diff < 86400) {
            return floor($diff / 3600) . 'h ago';
        }
        return date('d M Y', strtotime($datetime));
    }
}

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
        $userId = (int) (session()->get('auth_user_id') ?? 0);
        if ($userId <= 0) {
            return false;
        }

        $effective = (new \App\Services\PermissionService())->getEffectivePermissionsForUser($userId);
        if ($effective !== []) {
            session()->set('auth_permissions', $effective);
            return in_array($permission, $effective, true);
        }

        return in_array($permission, (array) (session()->get('auth_permissions') ?? []), true);
    }
}

if (! function_exists('has_any_permission')) {
    /**
     * @param list<string> $permissions
     */
    function has_any_permission(array $permissions): bool
    {
        if (has_role('super_admin')) {
            return true;
        }
        foreach ($permissions as $perm) {
            if (has_permission((string) $perm)) {
                return true;
            }
        }
        return false;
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
            'pending_approval'    => 'warning',
            'approved'            => 'success',
            'verified'            => 'success',
            'forwarded_to_judge'  => 'success',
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
            'recused'             => 'danger',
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

if (! function_exists('format_ist')) {
    function format_ist(?string $datetime, string $format = 'd M Y, h:i:s A', bool $withZoneSuffix = true): string
    {
        if (! $datetime || trim($datetime) === '' || str_starts_with($datetime, '0000-00-00')) {
            return '—';
        }
        try {
            $tz = new \DateTimeZone('Asia/Kolkata');
            $dt = new \DateTimeImmutable($datetime, $tz);
            return $dt->format($format) . ($withZoneSuffix ? ' IST' : '');
        } catch (\Throwable $e) {
            $ts = strtotime($datetime);
            return $ts ? (date($format, $ts) . ($withZoneSuffix ? ' IST' : '')) : esc($datetime);
        }
    }
}

if (! function_exists('time_ago')) {
    function time_ago(?string $datetime): string
    {
        if (! $datetime) {
            return '—';
        }
        try {
            $tz   = new \DateTimeZone('Asia/Kolkata');
            $dt   = new \DateTimeImmutable($datetime, $tz);
            $now  = new \DateTimeImmutable('now', $tz);
            $diff = $now->getTimestamp() - $dt->getTimestamp();
            if ($diff < 60) {
                return 'Just now';
            }
            if ($diff < 3600) {
                return floor($diff / 60) . 'm ago';
            }
            if ($diff < 86400) {
                return floor($diff / 3600) . 'h ago';
            }
            return $dt->format('d M Y, h:i A');
        } catch (\Throwable $e) {
            return '—';
        }
    }
}

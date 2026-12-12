<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;

class SettingsController extends BaseController
{
    public function colleges(): string
    {
        $colleges = $this->db->table('colleges c')
            ->select('c.*, (SELECT COUNT(*) FROM events e WHERE e.college_id = c.id AND e.deleted_at IS NULL) AS event_count, (SELECT COUNT(*) FROM users u WHERE u.college_id = c.id AND u.deleted_at IS NULL) AS user_count')
            ->orderBy('c.name', 'ASC')
            ->get()
            ->getResultArray();

        return $this->render('admin/colleges', [
            'pageTitle'    => 'College & Institution Registry',
            'pageSubtitle' => 'Manage participating institutions across the platform',
            'colleges'     => $colleges,
        ]);
    }

    public function storeCollege()
    {
        $rules = [
            'name' => 'required|min_length[3]|max_length[180]',
            'code' => 'required|alpha_dash|max_length[40]|is_unique[colleges.code]',
        ];
        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('error', implode(' ', $this->validator->getErrors()));
        }

        $now = date('Y-m-d H:i:s');
        $this->db->table('colleges')->insert([
            'name'          => trim((string) $this->request->getPost('name')),
            'code'          => strtoupper(trim((string) $this->request->getPost('code'))),
            'city'          => trim((string) $this->request->getPost('city')),
            'state'         => trim((string) $this->request->getPost('state')),
            'contact_email' => trim((string) $this->request->getPost('contact_email')),
            'contact_phone' => trim((string) $this->request->getPost('contact_phone')),
            'website'       => trim((string) $this->request->getPost('website')),
            'is_active'     => 1,
            'created_at'    => $now,
            'updated_at'    => $now,
        ]);

        $this->audit->log('college.create', 'colleges', 'Added college ' . $this->request->getPost('name'));
        return redirect()->to(base_url('admin/colleges'))->with('success', 'College added successfully.');
    }

    public function toggleCollege(int $id)
    {
        $col = $this->db->table('colleges')->where('id', $id)->get()->getRowArray();
        if (! $col) {
            return redirect()->back()->with('error', 'College not found.');
        }
        $next = (int) $col['is_active'] === 1 ? 0 : 1;
        $this->db->table('colleges')->where('id', $id)->update(['is_active' => $next, 'updated_at' => date('Y-m-d H:i:s')]);
        $this->audit->log('college.toggle', 'colleges', 'Toggled college ' . $col['name'], 'colleges', $id);
        return redirect()->to(base_url('admin/colleges'))->with('success', 'College status updated.');
    }

    public function expenseCategories(): string
    {
        $categories = $this->db->table('expense_categories ec')
            ->select('ec.*, (SELECT COUNT(*) FROM event_expenses ee WHERE ee.category_id = ec.id AND ee.deleted_at IS NULL) AS usage_count')
            ->orderBy('ec.name', 'ASC')
            ->get()
            ->getResultArray();

        return $this->render('admin/expense_categories', [
            'pageTitle'    => 'Expense Categories (Super Admin)',
            'pageSubtitle' => 'Define standardized expense types used across all event budgets',
            'categories'   => $categories,
        ]);
    }

    public function storeExpenseCategory()
    {
        $name = trim((string) $this->request->getPost('name'));
        if ($name === '') {
            return redirect()->back()->with('error', 'Category name is required.');
        }
        $slug = url_title($name, '-', true);
        if ($this->db->table('expense_categories')->where('slug', $slug)->countAllResults() > 0) {
            return redirect()->back()->with('error', 'Expense category already exists.');
        }

        $now = date('Y-m-d H:i:s');
        $this->db->table('expense_categories')->insert([
            'name'        => $name,
            'slug'        => $slug,
            'description' => trim((string) $this->request->getPost('description')),
            'is_active'   => 1,
            'created_by'  => $this->currentUserId(),
            'created_at'  => $now,
            'updated_at'  => $now,
        ]);

        $this->audit->log('expense_category.create', 'expenses', 'Created expense category: ' . $name);
        return redirect()->to(base_url('admin/expense-categories'))->with('success', 'Expense category added.');
    }

    public function toggleExpenseCategory(int $id)
    {
        $cat = $this->db->table('expense_categories')->where('id', $id)->get()->getRowArray();
        if (! $cat) {
            return redirect()->back()->with('error', 'Category not found.');
        }
        $next = (int) $cat['is_active'] === 1 ? 0 : 1;
        $this->db->table('expense_categories')->where('id', $id)->update(['is_active' => $next, 'updated_at' => date('Y-m-d H:i:s')]);
        return redirect()->to(base_url('admin/expense-categories'))->with('success', 'Expense category status updated.');
    }

    public function settings(): string
    {
        $settings    = $this->db->table('system_settings')->orderBy('setting_key', 'ASC')->get()->getResultArray();
        $roles       = $this->db->table('roles')->orderBy('id', 'ASC')->get()->getResultArray();
        $permissions = $this->db->table('permissions')->orderBy('module', 'ASC')->orderBy('name', 'ASC')->get()->getResultArray();
        $rpRows      = $this->db->table('role_permissions')->get()->getResultArray();
        $rolePerms   = [];
        foreach ($rpRows as $rp) {
            $rolePerms[(int) $rp['role_id']][] = (int) $rp['permission_id'];
        }

        return $this->render('admin/settings', [
            'pageTitle'    => 'Platform Configuration & Permissions',
            'pageSubtitle' => 'Configure security timeouts, SMTP, registration rules, and RBAC matrix',
            'settings'     => $settings,
            'roles'        => $roles,
            'permissions'  => $permissions,
            'rolePerms'    => $rolePerms,
        ]);
    }

    public function saveSettings()
    {
        $posted = $this->request->getPost('settings') ?? [];
        $now    = date('Y-m-d H:i:s');
        foreach ($posted as $key => $val) {
            $this->db->table('system_settings')->where('setting_key', $key)->update([
                'setting_value' => trim((string) $val),
                'updated_by'    => $this->currentUserId(),
                'updated_at'    => $now,
            ]);
        }
        $this->audit->log('settings.update', 'settings', 'Updated platform configuration settings');
        return redirect()->to(base_url('admin/settings'))->with('success', 'Platform settings saved.');
    }

    public function saveRolePermissions()
    {
        $roleId  = (int) $this->request->getPost('role_id');
        $permIds = array_values(array_unique(array_filter(array_map('intval', (array) ($this->request->getPost('permission_ids') ?? [])))));
        if ($roleId <= 0) {
            return redirect()->back()->with('error', 'Invalid role selected.');
        }

        $this->persistRolePermissions($roleId, $permIds);
        $this->audit->log('permissions.update', 'settings', 'Updated role permissions for role ID ' . $roleId);
        return redirect()->to(base_url('admin/settings'))->with('success', 'Role permissions updated cleanly.');
    }

    public function saveMatrixPermissions()
    {
        $postedMatrix = (array) ($this->request->getPost('matrix') ?? []);
        $roles        = $this->db->table('roles')->get()->getResultArray();
        $validPermIds = array_map('intval', array_column($this->db->table('permissions')->select('id')->get()->getResultArray(), 'id'));

        $this->db->transStart();
        foreach ($roles as $r) {
            $rid     = (int) $r['id'];
            $rawIds  = array_keys((array) ($postedMatrix[$rid] ?? []));
            $permIds = array_values(array_intersect($validPermIds, array_map('intval', $rawIds)));

            // Prevent Super Admin from accidentally locking themselves out of core governance
            if (($r['name'] ?? '') === 'super_admin') {
                $permIds = $validPermIds;
            }

            $this->persistRolePermissions($rid, $permIds, false);
        }
        $this->db->transComplete();

        $this->audit->log('permissions.matrix_update', 'settings', 'Saved full Role Permission Matrix across ' . count($roles) . ' roles');
        return redirect()->to(base_url('admin/settings'))->with('success', 'Full Role Permission Matrix saved across all roles.');
    }

    public function resetRoleDefaults(int $roleId)
    {
        $role = $this->db->table('roles')->where('id', $roleId)->get()->getRowArray();
        if (! $role) {
            return redirect()->back()->with('error', 'Role not found.');
        }

        $defaults = [
            'super_admin'       => array_column($this->db->table('permissions')->select('name')->get()->getResultArray(), 'name'),
            'college_president' => ['events.create', 'events.manage', 'participants.manage', 'submissions.manage', 'results.calculate', 'reports.view', 'audit.view', 'certificates.manage', 'passes.verify'],
            'teacher'           => ['events.create', 'events.manage', 'participants.manage', 'submissions.manage', 'rubrics.manage', 'judges.assign', 'results.calculate', 'labs.manage', 'certificates.manage', 'passes.verify', 'expenses.manage', 'reports.view', 'chatbot.manage'],
            'judge'             => ['evaluations.score'],
            'student'           => ['student.participate'],
            'verifier'          => ['passes.verify'],
        ];

        $names   = $defaults[$role['name']] ?? [];
        $permIds = [];
        if ($names !== []) {
            $rows    = $this->db->table('permissions')->select('id')->whereIn('name', $names)->get()->getResultArray();
            $permIds = array_map('intval', array_column($rows, 'id'));
        }

        $this->persistRolePermissions($roleId, $permIds);
        $this->audit->log('permissions.reset', 'settings', 'Reset default permissions for role ' . $role['name']);
        return redirect()->to(base_url('admin/settings'))->with('success', $role['display_name'] . ' permissions restored to defaults.');
    }

    protected function persistRolePermissions(int $roleId, array $permIds, bool $useTransaction = true): void
    {
        $now = date('Y-m-d H:i:s');
        if ($useTransaction) {
            $this->db->transStart();
        }
        $this->db->table('role_permissions')->where('role_id', $roleId)->delete();
        foreach (array_values(array_unique($permIds)) as $pid) {
            if ($pid > 0) {
                $this->db->table('role_permissions')->insert([
                    'role_id'       => $roleId,
                    'permission_id' => $pid,
                    'created_at'    => $now,
                ]);
            }
        }
        if ($useTransaction) {
            $this->db->transComplete();
        }
    }

    public function auditLogs(): string
    {
        $module = (string) $this->request->getGet('module');
        $b = $this->db->table('audit_logs a')
            ->select('a.*, u.name AS actor_name, u.email AS actor_email')
            ->join('users u', 'u.id = a.user_id', 'left');
        if ($module !== '') {
            $b->where('a.module', $module);
        }
        $logs = $b->orderBy('a.created_at', 'DESC')->limit(150)->get()->getResultArray();

        $loginLogs = $this->db->table('login_logs')
            ->orderBy('created_at', 'DESC')
            ->limit(60)
            ->get()
            ->getResultArray();

        $modules = $this->db->table('audit_logs')->select('module')->distinct()->orderBy('module', 'ASC')->get()->getResultArray();

        return $this->render('admin/audit_logs', [
            'pageTitle'    => 'System Audit & Login Security Logs',
            'pageSubtitle' => 'Immutable trail of user actions, role violations, and authentication attempts',
            'logs'         => $logs,
            'loginLogs'    => $loginLogs,
            'modules'      => array_column($modules, 'module'),
            'activeModule' => $module,
        ]);
    }
}

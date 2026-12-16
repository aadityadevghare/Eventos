<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Models\AuditLogModel;
use App\Models\CollegeModel;
use App\Models\ExpenseModel;
use App\Models\RoleModel;
use App\Models\SystemSettingModel;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

class SettingsController extends BaseController
{
    protected CollegeModel $collegeModel;
    protected ExpenseModel $expenseModel;
    protected SystemSettingModel $settingModel;
    protected RoleModel $roleModel;
    protected AuditLogModel $auditModel;

    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);
        $this->collegeModel = new CollegeModel($this->db);
        $this->expenseModel = new ExpenseModel($this->db);
        $this->settingModel = new SystemSettingModel($this->db);
        $this->roleModel    = new RoleModel($this->db);
        $this->auditModel   = new AuditLogModel($this->db);
    }

    public function colleges(): string
    {
        return $this->appTemplate('admin/colleges', [
            'pageTitle'       => 'College & Institution Registry',
            'pageSubtitle'    => 'Manage participating institutions across the platform',
            'colleges'        => $this->collegeModel->getAllWithCounts(),
            'deletedColleges' => $this->collegeModel->getDeletedWithCounts(),
        ]);
    }

    protected function formatCollegePhone(string $countryCode, string $phone): string
    {
        $cleanPhone = preg_replace('/\s+/', ' ', trim($phone)) ?? '';
        if ($cleanPhone === '') {
            return '';
        }
        if (str_starts_with($cleanPhone, '+')) {
            return substr($cleanPhone, 0, 30);
        }

        $cleanCode = preg_replace('/[^0-9+]/', '', trim($countryCode)) ?? '';
        if ($cleanCode !== '' && ! str_starts_with($cleanCode, '+')) {
            $cleanCode = '+' . $cleanCode;
        }

        return substr(trim($cleanCode . ' ' . $cleanPhone), 0, 30);
    }

    public function storeCollege()
    {
        $rules = [
            'name'          => 'required|min_length[3]|max_length[180]',
            'code'          => 'required|alpha_dash|max_length[40]|is_unique[colleges.code]',
            'contact_email' => 'permit_empty|real_email|max_length[150]',
        ];
        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('error', implode(' ', $this->validator->getErrors()));
        }

        $now   = date('Y-m-d H:i:s');
        $phone = $this->formatCollegePhone(
            (string) $this->request->getPost('country_code'),
            (string) $this->request->getPost('contact_phone')
        );

        $this->collegeModel->insert([
            'name'          => trim((string) $this->request->getPost('name')),
            'code'          => strtoupper(trim((string) $this->request->getPost('code'))),
            'city'          => trim((string) $this->request->getPost('city')),
            'state'         => trim((string) $this->request->getPost('state')),
            'address'       => trim((string) $this->request->getPost('address')),
            'contact_email' => trim((string) $this->request->getPost('contact_email')),
            'contact_phone' => $phone,
            'website'       => trim((string) $this->request->getPost('website')),
            'is_active'     => 1,
            'created_at'    => $now,
            'updated_at'    => $now,
        ]);

        $this->audit->log('college.create', 'colleges', 'Added college ' . $this->request->getPost('name'));
        return redirect()->to(base_url('admin/colleges'))->with('success', 'College added successfully.');
    }

    public function updateCollege(int $id)
    {
        $col = $this->collegeModel->find($id);
        if (! $col || ! empty($col['deleted_at'])) {
            return redirect()->back()->with('error', 'College not found.');
        }

        $rules = [
            'name'          => 'required|min_length[3]|max_length[180]',
            'code'          => "required|alpha_dash|max_length[40]|is_unique[colleges.code,id,{$id}]",
            'contact_email' => 'permit_empty|real_email|max_length[150]',
        ];
        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('error', implode(' ', $this->validator->getErrors()));
        }

        $name  = trim((string) $this->request->getPost('name'));
        $phone = $this->formatCollegePhone(
            (string) $this->request->getPost('country_code'),
            (string) $this->request->getPost('contact_phone')
        );

        $this->collegeModel->update($id, [
            'name'          => $name,
            'code'          => strtoupper(trim((string) $this->request->getPost('code'))),
            'city'          => trim((string) $this->request->getPost('city')),
            'state'         => trim((string) $this->request->getPost('state')),
            'address'       => trim((string) $this->request->getPost('address')),
            'contact_email' => trim((string) $this->request->getPost('contact_email')),
            'contact_phone' => $phone,
            'website'       => trim((string) $this->request->getPost('website')),
            'is_active'     => (int) ($this->request->getPost('is_active') ?? 1) === 1 ? 1 : 0,
            'updated_at'    => date('Y-m-d H:i:s'),
        ]);

        $this->audit->log('college.update', 'colleges', 'Updated college ' . $name, 'colleges', $id);
        return redirect()->to(base_url('admin/colleges'))->with('success', 'College details updated.');
    }

    public function toggleCollege(int $id)
    {
        $col = $this->collegeModel->find($id);
        if (! $col || ! empty($col['deleted_at'])) {
            return redirect()->back()->with('error', 'College not found.');
        }
        $next = (int) $col['is_active'] === 1 ? 0 : 1;
        $this->collegeModel->update($id, ['is_active' => $next, 'updated_at' => date('Y-m-d H:i:s')]);
        $this->audit->log('college.toggle', 'colleges', 'Toggled college ' . $col['name'], 'colleges', $id);
        return redirect()->to(base_url('admin/colleges'))->with('success', 'College status updated.');
    }

    public function deleteCollege(int $id)
    {
        $col = $this->collegeModel->find($id);
        if (! $col || ! empty($col['deleted_at'])) {
            return redirect()->back()->with('error', 'College not found.');
        }

        $now = date('Y-m-d H:i:s');
        $this->collegeModel->update($id, [
            'is_active'  => 0,
            'deleted_at' => $now,
            'updated_at' => $now,
        ]);
        $this->audit->log('college.delete', 'colleges', 'Deleted college ' . $col['name'], 'colleges', $id);
        return redirect()->to(base_url('admin/colleges'))->with('success', 'College "' . $col['name'] . '" deleted. You can restore it anytime from Deleted Colleges.');
    }

    public function restoreCollege(int $id)
    {
        $col = $this->collegeModel->find($id);
        if (! $col || empty($col['deleted_at'])) {
            return redirect()->back()->with('error', 'Deleted college record not found.');
        }

        $this->collegeModel->update($id, [
            'is_active'  => 1,
            'deleted_at' => null,
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
        $this->audit->log('college.restore', 'colleges', 'Restored college ' . $col['name'], 'colleges', $id);
        return redirect()->to(base_url('admin/colleges'))->with('success', 'College "' . $col['name'] . '" restored successfully.');
    }

    public function expenseCategories(): string
    {
        return $this->appTemplate('admin/expense_categories', [
            'pageTitle'    => 'Expense Categories (Super Admin)',
            'pageSubtitle' => 'Define standardized expense types used across all event budgets',
            'categories'   => $this->expenseModel->getCategoriesWithUsage(),
        ]);
    }

    public function storeExpenseCategory()
    {
        $name = trim((string) $this->request->getPost('name'));
        if ($name === '') {
            return redirect()->back()->with('error', 'Category name is required.');
        }
        $slug = url_title($name, '-', true);
        if ($this->expenseModel->categorySlugExists($slug)) {
            return redirect()->back()->with('error', 'Expense category already exists.');
        }

        $now = date('Y-m-d H:i:s');
        $this->expenseModel->insertCategory([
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

    public function updateExpenseCategory(int $id)
    {
        $cat = $this->expenseModel->findCategoryById($id);
        if (! $cat) {
            return redirect()->back()->with('error', 'Category not found.');
        }

        $name = trim((string) $this->request->getPost('name'));
        if ($name === '') {
            return redirect()->back()->with('error', 'Category name is required.');
        }

        $slug = url_title($name, '-', true);
        if ($this->expenseModel->categorySlugExists($slug, $id)) {
            return redirect()->back()->with('error', 'Another expense category already uses that name.');
        }

        $this->expenseModel->updateCategory($id, [
            'name'        => $name,
            'slug'        => $slug,
            'description' => trim((string) $this->request->getPost('description')),
            'is_active'   => (int) ($this->request->getPost('is_active') ?? 1) === 1 ? 1 : 0,
            'updated_at'  => date('Y-m-d H:i:s'),
        ]);

        $this->audit->log('expense_category.update', 'expenses', 'Updated expense category: ' . $name, 'expense_categories', $id);
        return redirect()->to(base_url('admin/expense-categories'))->with('success', 'Expense category updated.');
    }

    public function settings(): string
    {
        return $this->appTemplate('admin/settings', [
            'pageTitle'    => 'Platform Configuration & Permissions',
            'pageSubtitle' => 'Configure security timeouts, SMTP, registration rules, and RBAC matrix',
            'settings'     => $this->settingModel->getAllOrdered(),
            'roles'        => $this->roleModel->getAllOrdered(),
            'permissions'  => $this->roleModel->getAllPermissionsOrdered(),
            'rolePerms'    => $this->roleModel->getRolePermissionMap(),
        ]);
    }

    public function saveSettings()
    {
        $posted = $this->request->getPost('settings') ?? [];
        foreach ($posted as $key => $val) {
            $k        = (string) $key;
            $v        = trim((string) $val);
            $isSecret = str_contains($k, 'pass') || str_contains($k, 'secret') || str_contains($k, 'api_key') || str_contains($k, 'token') || str_contains($k, 'sid');
            if ($isSecret && $v === '') {
                continue;
            }
            $this->settingModel->updateSetting($k, $v, $this->currentUserId());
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

        $this->roleModel->replaceRolePermissions($roleId, $permIds);
        $this->audit->log('permissions.update', 'settings', 'Updated role permissions for role ID ' . $roleId);
        return redirect()->to(base_url('admin/settings'))->with('success', 'Role permissions updated cleanly.');
    }

    public function saveMatrixPermissions()
    {
        $postedMatrix = (array) ($this->request->getPost('matrix') ?? []);
        $roles        = $this->roleModel->getAllOrdered();
        $validPermIds = array_map('intval', array_column($this->roleModel->getAllPermissionsOrdered(), 'id'));

        $this->db->transStart();
        foreach ($roles as $r) {
            $rid     = (int) $r['id'];
            $rawIds  = array_keys((array) ($postedMatrix[$rid] ?? []));
            $permIds = array_values(array_intersect($validPermIds, array_map('intval', $rawIds)));

            if (($r['name'] ?? '') === 'super_admin') {
                $permIds = $validPermIds;
            }

            $this->roleModel->replaceRolePermissions($rid, $permIds, false);
        }
        $this->db->transComplete();

        $this->audit->log('permissions.matrix_update', 'settings', 'Saved full Role Permission Matrix across ' . count($roles) . ' roles');
        return redirect()->to(base_url('admin/settings'))->with('success', 'Full Role Permission Matrix saved across all roles.');
    }

    public function resetRoleDefaults(int $roleId)
    {
        $role = $this->roleModel->find($roleId);
        if (! $role) {
            return redirect()->back()->with('error', 'Role not found.');
        }

        $allPerms = $this->roleModel->getAllPermissionsOrdered();
        $nameToId = array_column($allPerms, 'id', 'name');
        $defaults = [
            'super_admin'       => array_keys($nameToId),
            'college_president' => ['events.create', 'events.manage', 'participants.manage', 'submissions.manage', 'results.calculate', 'reports.view', 'audit.view', 'certificates.manage', 'passes.verify'],
            'teacher'           => ['events.create', 'events.manage', 'participants.manage', 'submissions.manage', 'rubrics.manage', 'judges.assign', 'results.calculate', 'labs.manage', 'certificates.manage', 'passes.verify', 'expenses.manage', 'reports.view', 'chatbot.manage'],
            'judge'             => ['evaluations.score'],
            'student'           => ['student.participate'],
            'verifier'          => ['passes.verify'],
        ];

        $names   = $defaults[$role['name']] ?? [];
        $permIds = array_values(array_filter(array_map(static fn ($n) => isset($nameToId[$n]) ? (int) $nameToId[$n] : 0, $names)));

        $this->roleModel->replaceRolePermissions($roleId, $permIds);
        $this->audit->log('permissions.reset', 'settings', 'Reset default permissions for role ' . $role['name']);
        return redirect()->to(base_url('admin/settings'))->with('success', $role['display_name'] . ' permissions restored to defaults.');
    }

    public function auditLogs(): string
    {
        $module = (string) $this->request->getGet('module');

        return $this->appTemplate('admin/audit_logs', [
            'pageTitle'    => 'System Audit & Login Security Logs',
            'pageSubtitle' => 'Immutable trail of user actions, role violations, and authentication attempts',
            'logs'         => $this->auditModel->getLogsFiltered($module, 150),
            'loginLogs'    => $this->auditModel->getRecentLoginLogs(60),
            'modules'      => $this->auditModel->getDistinctModules(),
            'activeModule' => $module,
        ]);
    }
}

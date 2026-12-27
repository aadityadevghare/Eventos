<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Models\AuditLogModel;
use App\Models\CollegeModel;
use App\Models\ExpenseModel;
use App\Models\RoleModel;
use App\Models\SystemSettingModel;
use App\Models\UserModel;
use App\Services\PermissionService;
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
    protected UserModel $userModel;
    protected PermissionService $permissionService;

    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);
        $this->collegeModel      = new CollegeModel($this->db);
        $this->expenseModel      = new ExpenseModel($this->db);
        $this->settingModel      = new SystemSettingModel($this->db);
        $this->roleModel         = new RoleModel($this->db);
        $this->auditModel        = new AuditLogModel($this->db);
        $this->userModel         = new UserModel($this->db);
        $this->permissionService = new PermissionService($this->db);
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
        $users        = $this->userModel->getUsersWithRoleAndCollege('');
        $tabParam     = (string) $this->request->getGet('tab');
        $activeTab    = in_array($tabParam, ['matrix', 'users', 'config'], true) ? $tabParam : 'matrix';
        $selectedUid  = (int) ($this->request->getGet('user_id') ?: 0);
        $selectedUser = null;

        if ($selectedUid > 0) {
            foreach ($users as $u) {
                if ((int) $u['id'] === $selectedUid) {
                    $selectedUser = $u;
                    break;
                }
            }
        }
        // Default to first non-super-admin user so Individual Permissions tab is immediately usable
        if (! $selectedUser) {
            foreach ($users as $u) {
                if (($u['role_name'] ?? '') !== 'super_admin') {
                    $selectedUser = $u;
                    $selectedUid  = (int) $u['id'];
                    break;
                }
            }
            if (! $selectedUser && ! empty($users[0])) {
                $selectedUser = $users[0];
                $selectedUid  = (int) $users[0]['id'];
            }
        }

        return $this->appTemplate('admin/settings', [
            'pageTitle'         => 'Platform Configuration & Permissions',
            'pageSubtitle'      => 'Configure security timeouts, SMTP, granular RBAC matrix, and per-user permission overrides',
            'settings'          => $this->settingModel->getAllOrdered(),
            'roles'             => $this->roleModel->getAllOrdered(),
            'permissions'       => $this->roleModel->getAllPermissionsOrdered(),
            'rolePerms'         => $this->roleModel->getRolePermissionMap(),
            'users'             => $users,
            'overrideSummaries' => $this->permissionService->getAllOverrideSummaries(),
            'selectedUser'      => $selectedUser,
            'selectedUserId'    => $selectedUid,
            'userOverrides'     => $selectedUid > 0 ? $this->permissionService->getUserOverrideMap($selectedUid) : [],
            'activeTab'         => $activeTab,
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
        return redirect()->to(base_url('admin/settings?tab=config'))->with('success', 'Platform settings saved.');
    }

    public function saveRolePermissions()
    {
        $roleId  = (int) $this->request->getPost('role_id');
        $permIds = array_values(array_unique(array_filter(array_map('intval', (array) ($this->request->getPost('permission_ids') ?? [])))));
        if ($roleId <= 0) {
            return redirect()->back()->with('error', 'Invalid role selected.');
        }

        if ($this->roleModel->isSuperAdminRoleId($roleId)) {
            $this->audit->log('security.super_admin_lock', 'security', 'Blocked attempt to modify fixed Super Admin role permissions');
            return redirect()->to(base_url('admin/settings'))->with('error', 'Super Admin access is fixed and locked. Permissions cannot be edited.');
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
        $editedCount = 0;
        foreach ($roles as $r) {
            $rid = (int) $r['id'];
            // Security invariant: Super Admin permissions remain fixed, full, and completely immutable
            if (($r['name'] ?? '') === 'super_admin') {
                if (isset($postedMatrix[$rid])) {
                    $this->audit->log('security.super_admin_lock', 'security', 'Ignored tampered matrix payload targeting locked Super Admin role');
                }
                continue;
            }

            $rawIds  = array_keys((array) ($postedMatrix[$rid] ?? []));
            $permIds = array_values(array_intersect($validPermIds, array_map('intval', $rawIds)));

            $this->roleModel->replaceRolePermissions($rid, $permIds, false);
            $editedCount++;
        }
        $this->db->transComplete();

        PermissionService::clearCache();
        $this->audit->log('permissions.matrix_update', 'settings', 'Saved Role Permission Matrix across ' . $editedCount . ' editable roles (Super Admin locked)');
        return redirect()->to(base_url('admin/settings?tab=matrix'))->with('success', 'Role Permission Matrix saved. Super Admin access remains permanently locked.');
    }

    public function saveUserPermissions()
    {
        $userId      = (int) $this->request->getPost('user_id');
        $permEffects = (array) ($this->request->getPost('user_perms') ?? []);

        if ($userId <= 0) {
            return redirect()->to(base_url('admin/settings?tab=users'))->with('error', 'Please select a user account first.');
        }

        $res = $this->permissionService->replaceUserOverrides($userId, $permEffects, $this->currentUserId());
        if (empty($res['ok'])) {
            $this->audit->log('security.user_override_blocked', 'security', 'Blocked invalid individual override for user #' . $userId . ': ' . ($res['error'] ?? ''));
            return redirect()->to(base_url('admin/settings?tab=users&user_id=' . $userId))->with('error', $res['error'] ?? 'Unable to update user permissions.');
        }

        $u = $res['user'];
        $this->audit->log(
            'permissions.user_override',
            'settings',
            "Updated individual permissions for {$u['name']} ({$u['role_display']}): {$res['allow_count']} Allow, {$res['deny_count']} Deny",
            'user_permissions',
            $userId
        );

        return redirect()
            ->to(base_url('admin/settings?tab=users&user_id=' . $userId))
            ->with('success', "Individual permissions saved for {$u['name']} ({$res['allow_count']} Allow, {$res['deny_count']} Deny overrides).");
    }

    public function resetUserPermissions(int $userId)
    {
        $res = $this->permissionService->replaceUserOverrides($userId, [], $this->currentUserId());
        if (empty($res['ok'])) {
            return redirect()->to(base_url('admin/settings?tab=users&user_id=' . $userId))->with('error', $res['error'] ?? 'Unable to reset user overrides.');
        }

        $u = $res['user'];
        $this->audit->log('permissions.user_override_reset', 'settings', "Cleared all individual permission overrides for {$u['name']}", 'user_permissions', $userId);
        return redirect()->to(base_url('admin/settings?tab=users&user_id=' . $userId))->with('success', "{$u['name']} restored to Role Default permissions.");
    }

    public function resetRoleDefaults(int $roleId)
    {
        $role = $this->roleModel->find($roleId);
        if (! $role) {
            return redirect()->back()->with('error', 'Role not found.');
        }

        if (($role['name'] ?? '') === 'super_admin') {
            $this->audit->log('security.super_admin_lock', 'security', 'Blocked reset attempt on locked Super Admin role');
            return redirect()->to(base_url('admin/settings?tab=matrix'))->with('error', 'Super Admin access is fixed and locked and cannot be modified or reset.');
        }

        $allPerms = $this->roleModel->getAllPermissionsOrdered();
        $nameToId = array_column($allPerms, 'id', 'name');
        $defaults = [
            'college_president' => [
                'events.view', 'events.manage_view', 'events.create', 'events.edit', 'events.status',
                'events.rounds_add', 'events.rounds_edit', 'events.rounds_delete',
                'events.rules_add', 'events.rules_delete', 'events.topics_add', 'events.topics_generate',
                'participants.view', 'participants.kyc_view', 'participants.approve', 'participants.reject',
                'submissions.view', 'submissions.download', 'submissions.lock', 'submissions.reopen',
                'submissions.duplicate_scan', 'submissions.duplicate_resolve', 'submissions.repo_verify',
                'rubrics.view', 'rubrics.create', 'rubrics.criteria_add', 'rubrics.criteria_delete',
                'judges.create', 'judges.assign', 'judges.auto_assign',
                'results.view', 'results.calculate', 'results.reopen_eval', 'results.publish',
                'core.view', 'core.members_manage', 'core.tasks_create', 'core.tasks_update', 'core.tasks_templates',
                'offline.import', 'meetings.view', 'meetings.create', 'meetings.join', 'meetings.moderate',
                'labs.view', 'labs.create', 'labs.image_analyze', 'labs.structure_edit',
                'labs.seat_toggle', 'labs.seat_type', 'labs.seat_rotate', 'labs.seat_move', 'labs.seat_add',
                'labs.auto_allocate', 'labs.multi_allocate', 'labs.manual_assign', 'labs.unassign',
                'certificates.view', 'certificates.template_view', 'certificates.design', 'certificates.preview', 'certificates.issue', 'certificates.download', 'certificates.revoke',
                'passes.scanner_view', 'passes.scan_checkin', 'passes.checkins_view',
                'expenses.view', 'expenses.attachment_view', 'expenses.export_pdf',
                'reports.view', 'reports.export_csv', 'reports.export_pdf', 'reports.formats_manage',
                'audit.logs_view', 'audit.login_view', 'notifications.broadcast',
            ],
            'teacher' => [
                'events.view', 'events.manage_view', 'events.create', 'events.edit', 'events.status', 'events.delete',
                'events.rounds_add', 'events.rounds_edit', 'events.rounds_delete',
                'events.rules_add', 'events.rules_delete', 'events.topics_add', 'events.topics_generate',
                'participants.view', 'participants.kyc_view', 'participants.approve', 'participants.reject',
                'submissions.view', 'submissions.download', 'submissions.lock', 'submissions.reopen',
                'submissions.duplicate_scan', 'submissions.duplicate_resolve', 'submissions.repo_verify',
                'rubrics.view', 'rubrics.create', 'rubrics.criteria_add', 'rubrics.criteria_delete',
                'judges.create', 'judges.assign', 'judges.auto_assign',
                'results.view', 'results.calculate', 'results.reopen_eval', 'results.publish',
                'core.view', 'core.members_manage', 'core.tasks_create', 'core.tasks_update', 'core.tasks_templates',
                'offline.import', 'meetings.view', 'meetings.create', 'meetings.join', 'meetings.moderate',
                'labs.view', 'labs.create', 'labs.image_analyze', 'labs.structure_edit',
                'labs.seat_toggle', 'labs.seat_type', 'labs.seat_rotate', 'labs.seat_move', 'labs.seat_add',
                'labs.auto_allocate', 'labs.multi_allocate', 'labs.manual_assign', 'labs.unassign',
                'certificates.view', 'certificates.template_view', 'certificates.design', 'certificates.preview', 'certificates.issue', 'certificates.download', 'certificates.revoke',
                'passes.scanner_view', 'passes.scan_checkin', 'passes.checkins_view',
                'expenses.view', 'expenses.attachment_view', 'expenses.export_pdf', 'expenses.create', 'expenses.edit', 'expenses.delete',
                'reports.view', 'reports.export_csv', 'reports.export_pdf', 'reports.formats_manage',
                'chatbot.studio', 'notifications.broadcast',
            ],
            'judge'    => ['evaluations.score', 'meetings.view', 'meetings.join'],
            'student'  => [
                'student.events_browse', 'student.event_register', 'student.teams_view', 'student.teams_add_member',
                'student.teams_remove_member', 'student.kyc_submit', 'student.submission_view', 'student.submission_submit',
                'student.passes_view', 'student.results_view', 'student.certificates_view',
                'meetings.view', 'meetings.join',
            ],
            'verifier' => [
                'core.view', 'core.tasks_update', 'meetings.view', 'meetings.join', 'reports.view',
                'passes.scanner_view', 'passes.scan_checkin', 'passes.checkins_view',
                'labs.view', 'labs.create', 'labs.image_analyze', 'labs.structure_edit',
                'labs.seat_toggle', 'labs.seat_type', 'labs.seat_rotate', 'labs.seat_move', 'labs.seat_add',
                'labs.auto_allocate', 'labs.multi_allocate', 'labs.manual_assign', 'labs.unassign',
            ],
        ];

        $names   = $defaults[$role['name']] ?? [];
        $permIds = array_values(array_filter(array_map(static fn ($n) => isset($nameToId[$n]) ? (int) $nameToId[$n] : 0, $names)));

        $this->roleModel->replaceRolePermissions($roleId, $permIds);
        $this->audit->log('permissions.reset', 'settings', 'Reset default granular permissions for role ' . $role['name']);
        return redirect()->to(base_url('admin/settings?tab=matrix'))->with('success', $role['display_name'] . ' permissions restored to defaults.');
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

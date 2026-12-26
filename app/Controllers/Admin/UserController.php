<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Models\CollegeModel;
use App\Models\RoleModel;
use App\Models\UserModel;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

class UserController extends BaseController
{
    protected UserModel $userModel;
    protected RoleModel $roleModel;
    protected CollegeModel $collegeModel;

    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);
        $this->userModel    = new UserModel($this->db);
        $this->roleModel    = new RoleModel($this->db);
        $this->collegeModel = new CollegeModel($this->db);
    }

    public function index(): string
    {
        $roleFilter = (string) $this->request->getGet('role');

        return $this->appTemplate('admin/users', [
            'pageTitle'    => 'User & Role Account Management',
            'pageSubtitle' => 'Create, edit, activate/deactivate, and assign roles across colleges',
            'users'        => $this->userModel->getUsersWithRoleAndCollege($roleFilter),
            'roles'        => $this->roleModel->getAllOrdered(),
            'colleges'     => $this->collegeModel->getActiveList(),
            'roleFilter'   => $roleFilter,
        ]);
    }

    public function store()
    {
        $rules = [
            'name'     => 'required|min_length[2]|max_length[150]',
            'email'    => 'required|real_email|is_unique[users.email]',
            'username' => 'permit_empty|alpha_dash|min_length[3]|max_length[60]|is_unique[users.username]',
            'role_id'  => 'required|integer',
            'password' => 'required|min_length[8]|max_length[100]',
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('error', implode(' ', $this->validator->getErrors()));
        }

        $now      = date('Y-m-d H:i:s');
        $email    = strtolower(trim((string) $this->request->getPost('email')));
        $username = trim((string) $this->request->getPost('username'));
        if ($username === '') {
            $username = preg_replace('/[^a-z0-9_]/', '', strtolower(explode('@', $email)[0])) . '_' . random_int(10, 99);
        }

        $roleId    = (int) $this->request->getPost('role_id');
        $collegeId = $this->request->getPost('college_id') ? (int) $this->request->getPost('college_id') : null;

        if ($this->roleModel->isSuperAdminRoleId($roleId) && ! has_role('super_admin')) {
            return redirect()->back()->withInput()->with('error', 'Only an active Super Admin can assign the Super Admin role.');
        }

        $newId = $this->userModel->createUserWithRole([
            'college_id'        => $collegeId,
            'role_id'           => $roleId,
            'name'              => trim((string) $this->request->getPost('name')),
            'email'             => $email,
            'username'          => $username,
            'phone'             => trim((string) $this->request->getPost('phone')),
            'department'        => trim((string) $this->request->getPost('department')),
            'password_hash'     => password_hash((string) $this->request->getPost('password'), PASSWORD_BCRYPT),
            'is_active'         => 1,
            'email_verified_at' => $now,
            'created_by'        => $this->currentUserId(),
        ], $this->currentUserId());

        $this->audit->log('user.create', 'users', 'Created user ' . $email, 'users', $newId, null, ['role_id' => $roleId]);

        return redirect()->to(base_url('admin/users'))->with('success', 'User account created successfully.');
    }

    public function update(int $id)
    {
        $user = $this->userModel->findActiveById($id);
        if (! $user) {
            return redirect()->to(base_url('admin/users'))->with('error', 'User not found.');
        }

        $rules = [
            'name'    => 'required|min_length[2]|max_length[150]',
            'role_id' => 'required|integer',
        ];
        if (! $this->validate($rules)) {
            return redirect()->back()->with('error', implode(' ', $this->validator->getErrors()));
        }

        $roleId    = (int) $this->request->getPost('role_id');
        $collegeId = $this->request->getPost('college_id') ? (int) $this->request->getPost('college_id') : null;

        // Protect Super Admin accounts from role alteration or unauthorized modification
        $targetIsSuper = $this->roleModel->isSuperAdminRoleId((int) $user['role_id']);
        $nextIsSuper   = $this->roleModel->isSuperAdminRoleId($roleId);
        if (($targetIsSuper || $nextIsSuper) && ! has_role('super_admin')) {
            return redirect()->back()->with('error', 'Super Admin accounts and roles are locked and cannot be modified by non-Super Admin users.');
        }
        if ($targetIsSuper && ! $nextIsSuper) {
            return redirect()->back()->with('error', 'Super Admin role access is fixed and locked and cannot be downgraded here.');
        }

        $update    = [
            'name'       => trim((string) $this->request->getPost('name')),
            'role_id'    => $roleId,
            'college_id' => $collegeId,
            'phone'      => trim((string) $this->request->getPost('phone')),
            'department' => trim((string) $this->request->getPost('department')),
            'updated_at' => date('Y-m-d H:i:s'),
        ];

        $newPass = (string) $this->request->getPost('password');
        if ($newPass !== '') {
            if (strlen($newPass) < 8) {
                return redirect()->back()->with('error', 'New password must be at least 8 characters.');
            }
            $update['password_hash'] = password_hash($newPass, PASSWORD_BCRYPT);
        }

        $this->userModel->updateUserAndRole($id, $update);
        $this->audit->log('user.update', 'users', 'Updated user ' . $user['email'], 'users', $id, ['role_id' => $user['role_id']], ['role_id' => $roleId]);

        return redirect()->to(base_url('admin/users'))->with('success', 'User account updated.');
    }

    public function toggleStatus(int $id)
    {
        if ($id === $this->currentUserId()) {
            return redirect()->back()->with('error', 'You cannot deactivate your own active Super Admin account.');
        }

        $user = $this->userModel->find($id);
        if (! $user) {
            return redirect()->back()->with('error', 'User not found.');
        }
        if ($this->roleModel->isSuperAdminRoleId((int) $user['role_id'])) {
            return redirect()->back()->with('error', 'Super Admin accounts are locked and cannot be deactivated here.');
        }

        $next = (int) $user['is_active'] === 1 ? 0 : 1;
        $this->userModel->update($id, [
            'is_active'  => $next,
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        if ($next === 0) {
            $this->userModel->revokeUserSessions($id);
        }

        $this->audit->log('user.status_toggle', 'users', ($next ? 'Activated' : 'Deactivated') . ' user ' . $user['email'], 'users', $id);

        return redirect()->to(base_url('admin/users'))->with('success', 'User account ' . ($next ? 'activated' : 'deactivated') . '.');
    }

    public function delete(int $id)
    {
        if ($id === $this->currentUserId()) {
            return redirect()->back()->with('error', 'You cannot delete your own account.');
        }

        $user = $this->userModel->find($id);
        if (! $user) {
            return redirect()->back()->with('error', 'User not found.');
        }

        $this->userModel->update($id, [
            'is_active'  => 0,
            'deleted_at' => date('Y-m-d H:i:s'),
        ]);
        $this->userModel->revokeUserSessions($id);
        $this->audit->log('user.delete', 'users', 'Soft-deleted user ' . $user['email'], 'users', $id);

        return redirect()->to(base_url('admin/users'))->with('success', 'User account removed.');
    }
}

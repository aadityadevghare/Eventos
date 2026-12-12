<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;

class UserController extends BaseController
{
    public function index(): string
    {
        $roleFilter = (string) $this->request->getGet('role');
        $builder    = $this->db->table('users u')
            ->select('u.*, r.name AS role_name, r.display_name AS role_display, c.name AS college_name')
            ->join('roles r', 'r.id = u.role_id')
            ->join('colleges c', 'c.id = u.college_id', 'left')
            ->where('u.deleted_at IS NULL', null, false);

        if ($roleFilter !== '') {
            $builder->where('r.name', $roleFilter);
        }

        $users    = $builder->orderBy('u.created_at', 'DESC')->get()->getResultArray();
        $roles    = $this->db->table('roles')->orderBy('id', 'ASC')->get()->getResultArray();
        $colleges = $this->db->table('colleges')->where('is_active', 1)->orderBy('name', 'ASC')->get()->getResultArray();

        return $this->render('admin/users', [
            'pageTitle'    => 'User & Role Account Management',
            'pageSubtitle' => 'Create, edit, activate/deactivate, and assign roles across colleges',
            'users'        => $users,
            'roles'        => $roles,
            'colleges'     => $colleges,
            'roleFilter'   => $roleFilter,
        ]);
    }

    public function store()
    {
        $rules = [
            'name'     => 'required|min_length[2]|max_length[150]',
            'email'    => 'required|valid_email|is_unique[users.email]',
            'username' => 'permit_empty|alpha_dash|min_length[3]|max_length[60]|is_unique[users.username]',
            'role_id'  => 'required|integer',
            'password' => 'required|min_length[8]|max_length[100]',
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('error', implode(' ', $this->validator->getErrors()));
        }

        $now       = date('Y-m-d H:i:s');
        $email     = strtolower(trim((string) $this->request->getPost('email')));
        $username  = trim((string) $this->request->getPost('username'));
        if ($username === '') {
            $username = preg_replace('/[^a-z0-9_]/', '', strtolower(explode('@', $email)[0])) . '_' . random_int(10, 99);
        }

        $roleId    = (int) $this->request->getPost('role_id');
        $collegeId = $this->request->getPost('college_id') ? (int) $this->request->getPost('college_id') : null;

        $this->db->transStart();
        $this->db->table('users')->insert([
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
            'created_at'        => $now,
            'updated_at'        => $now,
        ]);
        $newId = (int) $this->db->insertID();
        $this->db->table('user_roles')->insert([
            'user_id'     => $newId,
            'role_id'     => $roleId,
            'assigned_by' => $this->currentUserId(),
            'created_at'  => $now,
        ]);
        $this->db->transComplete();

        $this->audit->log('user.create', 'users', 'Created user ' . $email, 'users', $newId, null, ['role_id' => $roleId]);

        return redirect()->to(base_url('admin/users'))->with('success', 'User account created successfully.');
    }

    public function update(int $id)
    {
        $user = $this->db->table('users')->where('id', $id)->where('deleted_at IS NULL', null, false)->get()->getRowArray();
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

        $this->db->table('users')->where('id', $id)->update($update);
        $this->audit->log('user.update', 'users', 'Updated user ' . $user['email'], 'users', $id, ['role_id' => $user['role_id']], ['role_id' => $roleId]);

        return redirect()->to(base_url('admin/users'))->with('success', 'User account updated.');
    }

    public function toggleStatus(int $id)
    {
        if ($id === $this->currentUserId()) {
            return redirect()->back()->with('error', 'You cannot deactivate your own active Super Admin account.');
        }

        $user = $this->db->table('users')->where('id', $id)->get()->getRowArray();
        if (! $user) {
            return redirect()->back()->with('error', 'User not found.');
        }

        $next = (int) $user['is_active'] === 1 ? 0 : 1;
        $this->db->table('users')->where('id', $id)->update([
            'is_active'  => $next,
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        if ($next === 0) {
            $this->db->table('user_sessions')->where('user_id', $id)->update(['is_revoked' => 1]);
        }

        $this->audit->log('user.status_toggle', 'users', ($next ? 'Activated' : 'Deactivated') . ' user ' . $user['email'], 'users', $id);

        return redirect()->to(base_url('admin/users'))->with('success', 'User account ' . ($next ? 'activated' : 'deactivated') . '.');
    }

    public function delete(int $id)
    {
        if ($id === $this->currentUserId()) {
            return redirect()->back()->with('error', 'You cannot delete your own account.');
        }

        $user = $this->db->table('users')->where('id', $id)->get()->getRowArray();
        if (! $user) {
            return redirect()->back()->with('error', 'User not found.');
        }

        $this->db->table('users')->where('id', $id)->update([
            'is_active'  => 0,
            'deleted_at' => date('Y-m-d H:i:s'),
        ]);
        $this->db->table('user_sessions')->where('user_id', $id)->update(['is_revoked' => 1]);
        $this->audit->log('user.delete', 'users', 'Soft-deleted user ' . $user['email'], 'users', $id);

        return redirect()->to(base_url('admin/users'))->with('success', 'User account removed.');
    }
}

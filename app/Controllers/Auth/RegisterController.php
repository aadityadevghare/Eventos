<?php

namespace App\Controllers\Auth;

use App\Controllers\BaseController;
use App\Services\AuthService;
use App\Services\GmailOtpService;

/**
 * RegisterController (Page 1 — Participant Portal)
 * Handles participant-only registration, stores full profile & college data,
 * and enforces Gmail 6-digit OTP verification (or Google Sign-In verification).
 */
class RegisterController extends BaseController
{
    // =========================================================================
    // SECTION 1: SHOW PARTICIPANT REGISTRATION FORM
    // =========================================================================
    public function index(): string
    {
        $colleges = [];
        try {
            $colleges = $this->db->table('colleges')->where('is_active', 1)->orderBy('name', 'ASC')->get()->getResultArray();
        } catch (\Throwable $e) {
        }

        return view('layouts/public', [
            'pageTitle'   => 'Participant Registration — OUTPLAY',
            'pageContent' => view('auth/register', [
                'colleges'       => $colleges,
                'googleClientId' => trim((string) env('app.googleClientId', '')),
            ]),
        ]);
    }

    // =========================================================================
    // SECTION 2: STORE PARTICIPANT REGISTRATION & SEND GMAIL OTP
    // =========================================================================
    public function store()
    {
        // Trim all submitted fields first so trailing keyboard spaces do not fail validation
        $cleanInput = [
            'name'             => trim((string) $this->request->getPost('name')),
            'email'            => strtolower(trim((string) $this->request->getPost('email'))),
            'username'         => trim((string) $this->request->getPost('username')),
            'phone'            => trim((string) $this->request->getPost('phone')),
            'college_id'       => trim((string) $this->request->getPost('college_id')),
            'new_college_name' => trim((string) $this->request->getPost('new_college_name')),
            'new_college_city' => trim((string) $this->request->getPost('new_college_city')),
            'roll_number'      => trim((string) $this->request->getPost('roll_number')),
            'department'       => trim((string) $this->request->getPost('department')),
            'academic_year'    => trim((string) $this->request->getPost('academic_year')),
            'github_url'       => trim((string) $this->request->getPost('github_url')),
            'portfolio_url'    => trim((string) $this->request->getPost('portfolio_url')),
            'skills'           => trim((string) $this->request->getPost('skills')),
            'bio'              => trim((string) $this->request->getPost('bio')),
            'password'         => (string) $this->request->getPost('password'),
            'password_confirm' => (string) $this->request->getPost('password_confirm'),
        ];

        // Allow retrying registration if a previous participant attempt with this email is still unverified
        $existingPending = null;
        if ($cleanInput['email'] !== '') {
            $existingPending = $this->db->table('users u')
                ->select('u.id, r.name AS role_name, u.is_active, u.email_verified_at')
                ->join('roles r', 'r.id = u.role_id')
                ->where('u.email', $cleanInput['email'])
                ->where('u.deleted_at IS NULL', null, false)
                ->get()
                ->getRowArray();
        }

        $isPendingRetry = $existingPending
            && ($existingPending['role_name'] ?? '') === 'student'
            && (int) ($existingPending['is_active'] ?? 0) === 0
            && empty($existingPending['email_verified_at']);
        $ignoreUserId = $isPendingRetry ? (int) $existingPending['id'] : 0;

        $emailUniqueRule    = $ignoreUserId > 0 ? "is_unique[users.email,id,{$ignoreUserId}]" : 'is_unique[users.email]';
        $usernameUniqueRule = $ignoreUserId > 0 ? "is_unique[users.username,id,{$ignoreUserId}]" : 'is_unique[users.username]';

        $rules = [
            'name'             => ['label' => 'Full Name', 'rules' => 'required|min_length[2]|max_length[150]'],
            'email'            => ['label' => 'Gmail Address', 'rules' => 'required|real_email|max_length[150]|' . $emailUniqueRule],
            'username'         => [
                'label'  => 'Preferred Username',
                'rules'  => 'permit_empty|alpha_dash|min_length[3]|max_length[60]|' . $usernameUniqueRule,
                'errors' => [
                    'alpha_dash' => 'Preferred Username may only contain letters, numbers, underscores (_), and hyphens (-), with no spaces.',
                ],
            ],
            'roll_number'      => ['label' => 'College Roll / ID Number', 'rules' => 'required|max_length[60]'],
            'department'       => ['label' => 'Department', 'rules' => 'required|max_length[120]'],
            'academic_year'    => ['label' => 'Academic Year', 'rules' => 'required|max_length[40]'],
            'phone'            => ['label' => 'Phone Number', 'rules' => 'required|min_length[8]|max_length[20]'],
            'password'         => ['label' => 'Password', 'rules' => 'required|min_length[8]|max_length[100]'],
            'password_confirm' => ['label' => 'Confirm Password', 'rules' => 'required|matches[password]'],
        ];

        $validation = \Config\Services::validation();
        if (! $validation->setRules($rules)->run($cleanInput)) {
            return redirect()->back()->withInput()->with('error', implode(' ', $validation->getErrors()));
        }

        // Participant self-registration always assigns 'student' role only
        $studentRole = $this->db->table('roles')->where('name', 'student')->get()->getRowArray();
        if (! $studentRole) {
            return redirect()->back()->withInput()->with('error', 'Participant role not configured in database.');
        }

        $now      = date('Y-m-d H:i:s');
        $email    = $cleanInput['email'];
        $username = $cleanInput['username'];
        if ($username === '') {
            $baseUser = preg_replace('/[^a-z0-9_]/', '', strtolower(explode('@', $email)[0])) ?: 'participant';
            do {
                $username = substr($baseUser, 0, 48) . '_' . random_int(100, 999);
            } while ($this->db->table('users')->where('username', $username)->countAllResults() > 0);
        }

        $collegeId      = $cleanInput['college_id'] !== '' ? (int) $cleanInput['college_id'] : null;
        $newCollegeName = $cleanInput['new_college_name'];
        $newCollegeCity = $cleanInput['new_college_city'];

        if (! $collegeId && $newCollegeName === '') {
            return redirect()->back()->withInput()->with('error', 'Please select your college or enter a new college name.');
        }

        $isDevMode = defined('ENVIRONMENT') && ENVIRONMENT === 'development';
        $otpSvc    = new GmailOtpService();
        $otp       = $otpSvc->generateOtp();
        $otpHash   = $isDevMode ? null : $otpSvc->hashOtp($otp, $email);
        $otpExpiry = $isDevMode ? null : date('Y-m-d H:i:s', strtotime('+10 minutes'));

        $this->db->transStart();

        if (! $collegeId && $newCollegeName !== '') {
            $existingCollege = $this->db->table('colleges')->where('name', $newCollegeName)->get()->getRowArray();
            if ($existingCollege) {
                $collegeId = (int) $existingCollege['id'];
            } else {
                $prefix = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $newCollegeName), 0, 5)) ?: 'COL';
                do {
                    $code = $prefix . '-' . random_int(10, 999);
                } while ($this->db->table('colleges')->where('code', $code)->countAllResults() > 0);

                $this->db->table('colleges')->insert([
                    'name'       => $newCollegeName,
                    'code'       => $code,
                    'city'       => $newCollegeCity !== '' ? $newCollegeCity : null,
                    'is_active'  => 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $collegeId = (int) $this->db->insertID();
            }
        }

        $userData = [
            'college_id'           => $collegeId,
            'role_id'              => (int) $studentRole['id'],
            'name'                 => $cleanInput['name'],
            'email'                => $email,
            'username'             => $username,
            'phone'                => $cleanInput['phone'],
            'password_hash'        => password_hash($cleanInput['password'], PASSWORD_BCRYPT),
            'department'           => $cleanInput['department'],
            'academic_year'        => $cleanInput['academic_year'],
            'is_active'            => $isDevMode ? 1 : 0,
            'email_verified_at'    => $isDevMode ? $now : null,
            'email_otp_hash'       => $otpHash,
            'email_otp_expires_at' => $otpExpiry,
            'email_otp_attempts'   => 0,
            'updated_at'           => $now,
        ];

        $profileData = [
            'college_id'    => $collegeId,
            'roll_number'   => $cleanInput['roll_number'],
            'department'    => $cleanInput['department'],
            'academic_year' => $cleanInput['academic_year'],
            'phone'         => $cleanInput['phone'],
            'github_url'    => $cleanInput['github_url'],
            'portfolio_url' => $cleanInput['portfolio_url'],
            'skills'        => $cleanInput['skills'],
            'bio'           => $cleanInput['bio'],
            'updated_at'    => $now,
        ];

        if ($isPendingRetry) {
            $userId = (int) $existingPending['id'];
            $this->db->table('users')->where('id', $userId)->update($userData);
            $hasProfile = $this->db->table('participant_profiles')->where('user_id', $userId)->countAllResults() > 0;
            if ($hasProfile) {
                $this->db->table('participant_profiles')->where('user_id', $userId)->update($profileData);
            } else {
                $this->db->table('participant_profiles')->insert($profileData + ['user_id' => $userId, 'created_at' => $now]);
            }
        } else {
            // Create participant account pending Gmail OTP verification
            $this->db->table('users')->insert($userData + ['created_at' => $now]);
            $userId = (int) $this->db->insertID();

            $this->db->table('user_roles')->insert([
                'user_id'    => $userId,
                'role_id'    => (int) $studentRole['id'],
                'created_at' => $now,
            ]);

            // Store full entered participant profile fields
            $this->db->table('participant_profiles')->insert($profileData + [
                'user_id'    => $userId,
                'created_at' => $now,
            ]);
        }

        $this->db->transComplete();

        if (! $this->db->transStatus()) {
            return redirect()->back()->withInput()->with('error', 'Registration could not be saved.');
        }

        if ($isDevMode) {
            $user = $this->db->table('users u')
                ->select('u.*, r.name AS role_name, r.display_name AS role_display_name, c.name AS college_name')
                ->join('roles r', 'r.id = u.role_id')
                ->join('colleges c', 'c.id = u.college_id', 'left')
                ->where('u.id', $userId)
                ->get()
                ->getRowArray();

            $auth = new AuthService($this->db);
            if ($user) {
                $auth->establishSession($user);
            }
            $this->audit->log('participant.register_dev', 'auth', 'Participant registered & auto-activated in development mode: ' . $email, 'users', $userId, null, null, $userId, 'student');

            return redirect()->to(base_url('student/dashboard'))
                ->with('success', "Developer Mode active: Account created, activated, and signed in without Gmail OTP! (Username: {$username})");
        }

        $mailRes = $otpSvc->sendOtp($email, $cleanInput['name'], $otp, 'Participant Gmail Verification');
        $this->audit->log('participant.register_pending', 'auth', 'Participant registered awaiting Gmail OTP: ' . $email, 'users', $userId, null, null, $userId, 'student');

        $this->session->set('pending_verify_email', $email);
        if (! empty($mailRes['dev_otp'])) {
            $this->session->setFlashdata('dev_otp_notice', 'Gmail SMTP is not configured yet. Local Development OTP: ' . $mailRes['dev_otp']);
        }

        return redirect()->to(base_url('verify-email'))->with('success', $mailRes['sent']
            ? $mailRes['message']
            : 'Registration saved! Enter the 6-digit OTP to verify your Gmail and activate your participant account.');
    }

    // =========================================================================
    // SECTION 3: PARTICIPANT GMAIL OTP VERIFICATION
    // =========================================================================
    public function verifyEmailForm(): string
    {
        $email = (string) ($this->request->getGet('email') ?: $this->session->get('pending_verify_email') ?: '');

        return view('layouts/public', [
            'pageTitle'   => 'Verify Participant Gmail OTP',
            'pageContent' => view('auth/verify_email', [
                'email'          => $email,
                'googleClientId' => trim((string) env('app.googleClientId', '')),
            ]),
        ]);
    }

    public function verifyEmailOtp()
    {
        $email = strtolower(trim((string) $this->request->getPost('email')));
        $otp   = trim((string) $this->request->getPost('otp'));

        if ($email === '' || $otp === '') {
            return redirect()->back()->with('error', 'Email and 6-digit OTP are required.');
        }

        $user = $this->db->table('users u')
            ->select('u.*, r.name AS role_name, r.display_name AS role_display_name, c.name AS college_name')
            ->join('roles r', 'r.id = u.role_id')
            ->join('colleges c', 'c.id = u.college_id', 'left')
            ->where('u.email', $email)
            ->where('r.name', 'student')
            ->where('u.deleted_at IS NULL', null, false)
            ->get()
            ->getRowArray();

        if (! $user) {
            return redirect()->back()->with('error', 'No participant registration found for that email.');
        }

        if ((int) $user['email_otp_attempts'] >= 5) {
            return redirect()->back()->with('error', 'Too many wrong OTP attempts. Click Resend OTP below.');
        }

        $otpSvc = new GmailOtpService();
        $valid  = ! empty($user['email_otp_hash'])
            && ! empty($user['email_otp_expires_at'])
            && strtotime($user['email_otp_expires_at']) >= time()
            && hash_equals($user['email_otp_hash'], $otpSvc->hashOtp($otp, $email));

        if (! $valid) {
            $this->db->table('users')->where('id', $user['id'])->update([
                'email_otp_attempts' => (int) $user['email_otp_attempts'] + 1,
            ]);
            return redirect()->back()->with('error', 'Invalid or expired 6-digit OTP.');
        }

        $now = date('Y-m-d H:i:s');
        $this->db->table('users')->where('id', $user['id'])->update([
            'is_active'            => 1,
            'email_verified_at'    => $now,
            'email_otp_hash'       => null,
            'email_otp_expires_at' => null,
            'email_otp_attempts'   => 0,
            'updated_at'           => $now,
        ]);

        $this->session->remove('pending_verify_email');
        $user['is_active'] = 1;
        $auth = new AuthService($this->db);
        $auth->establishSession($user);

        $this->audit->log('participant.email_verified', 'auth', 'Verified Gmail OTP: ' . $email, 'users', (int) $user['id']);
        $this->notifier->send((int) $user['id'], 'Gmail Verified — Welcome!', 'Your participant account is active. Browse open events to register!', 'success', null, '/student/events');

        return redirect()->to($auth->roleHomeUrl('student'))->with('success', 'Gmail verified! Welcome to your Participant Portal.');
    }

    public function resendEmailOtp()
    {
        $email = strtolower(trim((string) ($this->request->getPost('email') ?: $this->session->get('pending_verify_email'))));
        $user  = $this->db->table('users u')
            ->select('u.*')
            ->join('roles r', 'r.id = u.role_id')
            ->where('u.email', $email)
            ->where('r.name', 'student')
            ->where('u.deleted_at IS NULL', null, false)
            ->get()
            ->getRowArray();

        if (! $user) {
            return redirect()->back()->with('error', 'Participant account not found for that email.');
        }

        $otpSvc  = new GmailOtpService();
        $otp     = $otpSvc->generateOtp();
        $otpHash = $otpSvc->hashOtp($otp, $email);

        $this->db->table('users')->where('id', $user['id'])->update([
            'email_otp_hash'       => $otpHash,
            'email_otp_expires_at' => date('Y-m-d H:i:s', strtotime('+10 minutes')),
            'email_otp_attempts'   => 0,
            'updated_at'           => date('Y-m-d H:i:s'),
        ]);

        $mailRes = $otpSvc->sendOtp($email, $user['name'], $otp, 'Participant Gmail Verification');
        $this->session->set('pending_verify_email', $email);
        if (! empty($mailRes['dev_otp'])) {
            $this->session->setFlashdata('dev_otp_notice', 'Gmail SMTP is not configured yet. Local Development OTP: ' . $mailRes['dev_otp']);
        }

        return redirect()->to(base_url('verify-email'))->with('success', $mailRes['sent']
            ? 'A new 6-digit OTP was sent to ' . $email
            : 'New OTP generated.');
    }

    // =========================================================================
    // SECTION 4: GOOGLE IDENTITY OAUTH FOR PARTICIPANTS ONLY
    // =========================================================================
    public function googleVerify()
    {
        $credential = (string) $this->request->getPost('credential');
        if ($credential === '') {
            return redirect()->to(base_url('login'))->with('error', 'Missing Google credential token.');
        }

        $gRes = (new GmailOtpService())->verifyGoogleIdToken($credential);
        if (! $gRes['ok']) {
            return redirect()->to(base_url('login'))->with('error', $gRes['error']);
        }

        $user = $this->db->table('users u')
            ->select('u.*, r.name AS role_name, r.display_name AS role_display_name, c.name AS college_name')
            ->join('roles r', 'r.id = u.role_id')
            ->join('colleges c', 'c.id = u.college_id', 'left')
            ->where('u.email', $gRes['email'])
            ->where('r.name', 'student')
            ->where('u.deleted_at IS NULL', null, false)
            ->get()
            ->getRowArray();

        if (! $user) {
            return redirect()->to(base_url('register'))->with('warning', 'Google verified (' . $gRes['email'] . '). Complete participant registration below.');
        }

        $now = date('Y-m-d H:i:s');
        $this->db->table('users')->where('id', $user['id'])->update([
            'google_id'         => $gRes['google_id'],
            'is_active'         => 1,
            'email_verified_at' => $user['email_verified_at'] ?: $now,
            'updated_at'        => $now,
        ]);

        $auth = new AuthService($this->db);
        $auth->establishSession($user);
        return redirect()->to($auth->roleHomeUrl('student'))->with('success', 'Signed in with Google (' . $gRes['email'] . ').');
    }
}

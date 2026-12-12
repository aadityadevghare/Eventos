<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */

// Public Routes
$routes->get('/', 'Home::index');
$routes->get('setup', 'SetupController::index');
$routes->post('setup/run', 'SetupController::run');
$routes->get('verify-certificate', 'VerificationController::index');
$routes->get('verify-certificate/(:segment)', 'VerificationController::index/$1');
$routes->post('validate-email', 'Home::validateEmail');
$routes->get('validate-email', 'Home::validateEmail');
$routes->post('chatbot/ask', 'ChatbotController::ask');
$routes->get('chatbot/history', 'ChatbotController::history');
$routes->get('chatbot/thread/(:segment)', 'ChatbotController::loadThread/$1');
$routes->post('chatbot/new', 'ChatbotController::newThread');
$routes->get('chatbot/report/pdf/(:num)', 'ChatbotController::exportReportPdf/$1');

// Guest Auth Routes (3 Separate Portals)
$routes->group('', ['filter' => 'guest'], static function ($routes) {
    // Page 1: Participant Portal
    $routes->get('login', 'Auth\LoginController::index');
    $routes->post('login', 'Auth\LoginController::authenticate');
    $routes->get('register', 'Auth\RegisterController::index');
    $routes->post('register', 'Auth\RegisterController::store');
    $routes->get('verify-email', 'Auth\RegisterController::verifyEmailForm');
    $routes->post('verify-email', 'Auth\RegisterController::verifyEmailOtp');
    $routes->post('verify-email/resend', 'Auth\RegisterController::resendEmailOtp');
    $routes->post('auth/google-verify', 'Auth\RegisterController::googleVerify');
    $routes->get('forgot-password', 'Auth\PasswordController::forgot');
    $routes->post('forgot-password', 'Auth\PasswordController::sendReset');
    $routes->get('reset-password', 'Auth\PasswordController::resetForm');
    $routes->get('reset-password/(:segment)', 'Auth\PasswordController::resetForm/$1');
    $routes->post('reset-password', 'Auth\PasswordController::updatePassword');

    // Page 2: Core Members & Organizing Team Portal (Hidden Entry)
    $routes->get('staff-portal-login', 'Auth\LoginController::staffPortal');
    $routes->post('staff-portal-login', 'Auth\LoginController::authenticateStaff');

    // Page 3: Super Admin Vault Portal (Hidden Entry)
    $routes->get('super-vault-login', 'Auth\LoginController::superAdminPortal');
    $routes->post('super-vault-login', 'Auth\LoginController::authenticateSuperAdmin');
    $routes->post('super-vault-login/setup', 'Auth\LoginController::bootstrapSuperAdmin');
});

// Common Authenticated Routes
$routes->group('', ['filter' => 'auth'], static function ($routes) {
    $routes->get('logout', 'Auth\LoginController::logout');
    $routes->get('dashboard', 'Home::dashboardRedirect');
    $routes->get('profile', 'Auth\LoginController::profile');
    $routes->post('profile', 'Auth\LoginController::updateProfile');
    $routes->post('profile/password', 'Auth\LoginController::changePassword');

    $routes->get('notifications', 'NotificationController::index');
    $routes->get('notifications/live', 'NotificationController::live');
    $routes->post('notifications/broadcast', 'NotificationController::broadcast');
    $routes->post('notifications/read/(:num)', 'NotificationController::markRead/$1');
    $routes->post('notifications/mark-all-read', 'NotificationController::markAllRead');
});

// Super Admin Routes
$routes->group('admin', ['filter' => ['auth', 'role:super_admin']], static function ($routes) {
    $routes->get('dashboard', 'Admin\DashboardController::index');
    $routes->get('users', 'Admin\UserController::index');
    $routes->post('users/store', 'Admin\UserController::store');
    $routes->post('users/update/(:num)', 'Admin\UserController::update/$1');
    $routes->post('users/toggle/(:num)', 'Admin\UserController::toggleStatus/$1');

    $routes->get('colleges', 'Admin\SettingsController::colleges');
    $routes->post('colleges/store', 'Admin\SettingsController::storeCollege');
    $routes->post('colleges/update/(:num)', 'Admin\SettingsController::updateCollege/$1');
    $routes->post('colleges/toggle/(:num)', 'Admin\SettingsController::toggleCollege/$1');
    $routes->post('colleges/delete/(:num)', 'Admin\SettingsController::deleteCollege/$1');
    $routes->post('colleges/restore/(:num)', 'Admin\SettingsController::restoreCollege/$1');

    $routes->get('expense-categories', 'Admin\SettingsController::expenseCategories');
    $routes->post('expense-categories/store', 'Admin\SettingsController::storeExpenseCategory');
    $routes->post('expense-categories/update/(:num)', 'Admin\SettingsController::updateExpenseCategory/$1');

    $routes->get('settings', 'Admin\SettingsController::settings');
    $routes->post('settings/save', 'Admin\SettingsController::saveSettings');
    $routes->post('settings/permissions', 'Admin\SettingsController::saveRolePermissions');
    $routes->post('settings/permissions-matrix', 'Admin\SettingsController::saveMatrixPermissions');
    $routes->post('settings/permissions-reset/(:num)', 'Admin\SettingsController::resetRoleDefaults/$1');
    $routes->get('audit-logs', 'Admin\SettingsController::auditLogs');
});

// College President Routes
$routes->group('president', ['filter' => ['auth', 'role:college_president,super_admin']], static function ($routes) {
    $routes->get('dashboard', 'President\DashboardController::index');
});

// Teacher / Coordinator Routes (also accessible by College President & Super Admin where permitted)
$routes->group('teacher', ['filter' => ['auth', 'role:teacher,college_president,super_admin']], static function ($routes) {
    $routes->get('dashboard', 'Teacher\DashboardController::index');
    $routes->get('events', 'Teacher\EventController::index');
    $routes->get('events/create', 'Teacher\EventController::create');
    $routes->post('events/store', 'Teacher\EventController::store');
    $routes->get('events/edit/(:num)', 'Teacher\EventController::edit/$1');
    $routes->post('events/update/(:num)', 'Teacher\EventController::update/$1');
    $routes->get('events/manage/(:num)', 'Teacher\EventController::manage/$1');
    $routes->post('events/status/(:num)', 'Teacher\EventController::updateStatus/$1');
    $routes->post('events/delete/(:num)', 'Teacher\EventController::delete/$1');
    $routes->post('events/(:num)/rules', 'Teacher\EventController::addRule/$1');
    $routes->post('events/rules/delete/(:num)', 'Teacher\EventController::deleteRule/$1');
    $routes->post('events/(:num)/topics', 'Teacher\EventController::addTopic/$1');
    $routes->post('events/(:num)/topics/generate', 'Teacher\EventController::generateTopics/$1');

    $routes->post('events/(:num)/rounds', 'Teacher\RoundController::store/$1');
    $routes->post('rounds/update/(:num)', 'Teacher\RoundController::update/$1');
    $routes->post('rounds/delete/(:num)', 'Teacher\RoundController::delete/$1');

    $routes->get('participants', 'Teacher\ParticipantController::index');
    $routes->post('participants/approve/(:num)', 'Teacher\ParticipantController::approve/$1');
    $routes->post('participants/reject/(:num)', 'Teacher\ParticipantController::reject/$1');
    $routes->get('kyc/file/(:num)', 'Teacher\ParticipantController::viewKycFile/$1');

    $routes->get('submissions', 'Teacher\SubmissionController::index');
    $routes->post('submissions/reopen/(:num)', 'Teacher\SubmissionController::reopen/$1');
    $routes->post('submissions/lock/(:num)', 'Teacher\SubmissionController::lock/$1');
    $routes->post('submissions/rescan/(:num)', 'Teacher\SubmissionController::rescanDuplicates/$1');
    $routes->post('submissions/check-repo/(:num)', 'Teacher\SubmissionController::checkRepo/$1');
    $routes->get('submissions/file/(:num)', 'Teacher\SubmissionController::downloadFile/$1');
    $routes->post('duplicates/review/(:num)', 'Teacher\SubmissionController::reviewDuplicate/$1');

    $routes->get('rubrics', 'Teacher\RubricController::index');
    $routes->post('rubrics/store', 'Teacher\RubricController::storeRubric');
    $routes->post('rubrics/(:num)/criteria', 'Teacher\RubricController::addCriterion/$1');
    $routes->post('rubrics/criterion/delete/(:num)', 'Teacher\RubricController::deleteCriterion/$1');

    $routes->post('judges/create', 'Teacher\JudgeController::createJudge');
    $routes->post('judges/assign', 'Teacher\JudgeController::assign');
    $routes->post('judges/auto-assign', 'Teacher\JudgeController::autoAssignRound');

    $routes->get('results', 'Teacher\ResultController::index');
    $routes->post('results/calculate/(:num)', 'Teacher\ResultController::calculate/$1');
    $routes->post('results/reopen-eval/(:num)', 'Teacher\ResultController::reopenEvaluation/$1');
    $routes->post('results/publish/(:num)', 'Teacher\ResultController::approveAndPublish/$1');
});

// Judge Routes (Strict Blind Evaluation Role)
$routes->group('judge', ['filter' => ['auth', 'role:judge']], static function ($routes) {
    $routes->get('dashboard', 'Judge\DashboardController::index');
    $routes->get('evaluations', 'Judge\EvaluationController::index');
    $routes->get('evaluate/(:num)', 'Judge\EvaluationController::evaluate/$1');
    $routes->post('evaluate/(:num)', 'Judge\EvaluationController::submit/$1');
    $routes->get('evaluate/(:num)/file/(:num)', 'Judge\EvaluationController::downloadAnonymousFile/$1/$2');
});

// Student / Participant Routes
$routes->group('student', ['filter' => ['auth', 'role:student']], static function ($routes) {
    $routes->get('dashboard', 'Student\DashboardController::index');
    $routes->get('events', 'Student\RegistrationController::index');
    $routes->post('events/register/(:num)', 'Student\RegistrationController::register/$1');
    $routes->get('teams', 'Student\TeamController::index');
    $routes->post('teams/(:num)/add-member', 'Student\TeamController::addMember/$1');
    $routes->post('teams/(:num)/remove/(:num)', 'Student\TeamController::removeMember/$1/$2');
    $routes->post('kyc/(:num)', 'Student\TeamController::submitKyc/$1');
    $routes->get('submissions', 'Student\SubmissionController::index');
    $routes->post('submissions/store', 'Student\SubmissionController::store');
    $routes->get('passes', 'EventPassController::studentPasses');
    $routes->get('results', 'Student\ResultController::index');
    $routes->get('certificates', 'CertificateController::studentList');
});

// Laboratories (Core Committee, Organizing Team & Student Read-Only Viewer)
$routes->group('laboratories', ['filter' => ['auth', 'role:super_admin,teacher,college_president,verifier']], static function ($routes) {
    $routes->get('/', 'LaboratoryController::index');
    $routes->post('store', 'LaboratoryController::storeLab');
    $routes->post('upload-image/(:num)', 'LaboratoryController::uploadLabImage/$1');
    $routes->post('apply-structure/(:num)', 'LaboratoryController::applyStructure/$1');
    $routes->post('seat/toggle/(:num)', 'LaboratoryController::toggleSeat/$1');
    $routes->post('seat/type/(:num)', 'LaboratoryController::setSeatType/$1');
    $routes->post('seat/rotate/(:num)', 'LaboratoryController::rotateSeat/$1');
    $routes->post('seat/unassign/(:num)', 'LaboratoryController::unassignSeat/$1');
    $routes->post('seat/move', 'LaboratoryController::moveOrSwapSeat');
    $routes->post('seat/add/(:num)', 'LaboratoryController::addStation/$1');
    $routes->post('auto-allocate', 'LaboratoryController::autoAllocate');
    $routes->post('multi-allocate', 'LaboratoryController::multiAllocate');
    $routes->post('manual-assign', 'LaboratoryController::manualAssign');
});
$routes->get('laboratories/viewer', 'LaboratoryController::viewer', ['filter' => 'auth']);

// Certificates Management & Downloads
$routes->group('certificates', ['filter' => ['auth', 'role:super_admin,teacher,college_president']], static function ($routes) {
    $routes->get('/', 'CertificateController::index');
    $routes->post('template/store', 'CertificateController::storeTemplate');
    $routes->get('template/preview/(:num)', 'CertificateController::previewTemplate/$1');
    $routes->post('generate/(:num)', 'CertificateController::generateForEvent/$1');
    $routes->post('revoke/(:num)', 'CertificateController::revoke/$1');
});
$routes->get('certificates/download/(:num)', 'CertificateController::downloadPdf/$1', ['filter' => 'auth']);

// Event Passes Scanner & PDF Download
$routes->get('passes/download/(:num)', 'EventPassController::downloadPdf/$1', ['filter' => 'auth']);
$routes->group('passes', ['filter' => ['auth', 'role:super_admin,college_president,teacher,verifier']], static function ($routes) {
    $routes->get('scanner', 'EventPassController::scanner');
    $routes->get('checkins', 'EventPassController::checkins');
    $routes->post('verify', 'EventPassController::verifyAjax');
});

// Expenses
$routes->group('expenses', ['filter' => ['auth', 'role:super_admin,college_president,teacher']], static function ($routes) {
    $routes->get('/', 'ExpenseController::index');
    $routes->post('store', 'ExpenseController::store');
    $routes->post('update/(:num)', 'ExpenseController::update/$1');
    $routes->post('delete/(:num)', 'ExpenseController::delete/$1');
    $routes->get('attachment/(:num)', 'ExpenseController::viewAttachment/$1');
    $routes->get('export-pdf/(:num)', 'ExpenseController::exportPdf/$1');
});

// Reports & Chatbot Management
$routes->group('reports', ['filter' => ['auth', 'role:super_admin,college_president,teacher']], static function ($routes) {
    $routes->get('/', 'Teacher\ReportController::index');
    $routes->get('export-csv/(:num)/(:segment)', 'Teacher\ReportController::exportCsv/$1/$2');
    $routes->get('export-pdf/(:num)/(:segment)', 'Teacher\ReportController::exportPdf/$1/$2');
});
$routes->group('chatbot', ['filter' => ['auth', 'role:super_admin,teacher']], static function ($routes) {
    $routes->get('manage', 'ChatbotController::manage');
});

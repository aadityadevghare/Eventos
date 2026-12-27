<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */

// Public Routes
$routes->match(['get', 'head'], '/', 'Home::index');
$routes->match(['get', 'head'], 'robots.txt', 'SeoController::robots');
$routes->match(['get', 'head'], 'sitemap.xml', 'SeoController::sitemap');
$routes->match(['get', 'head'], 'llms.txt', 'SeoController::llms');
$routes->get('setup', 'SetupController::index');
$routes->post('setup/run', 'SetupController::run');
$routes->get('verify-certificate', 'VerificationController::index');
$routes->get('verify-certificate/(:segment)', 'VerificationController::index/$1');
$routes->post('validate-email', 'Home::validateEmail', ['filter' => 'ratelimit:30,60']);
$routes->get('validate-email', 'Home::validateEmail');
$routes->post('chatbot/ask', 'ChatbotController::ask', ['filter' => 'ratelimit:30,60']);
$routes->get('chatbot/history', 'ChatbotController::history');
$routes->get('chatbot/thread/(:segment)', 'ChatbotController::loadThread/$1');
$routes->post('chatbot/thread/delete/(:segment)', 'ChatbotController::deleteThread/$1');
$routes->delete('chatbot/thread/(:segment)', 'ChatbotController::deleteThread/$1');
$routes->post('chatbot/new', 'ChatbotController::newThread');
$routes->post('chatbot/tts', 'ChatbotController::tts');
$routes->get('chatbot/report/pdf/(:num)', 'ChatbotController::exportReportPdf/$1');

// Guest Auth Routes (3 Separate Portals)
$routes->group('', ['filter' => 'guest'], static function ($routes) {
    // Page 1: Participant Portal
    $routes->get('login', 'Auth\LoginController::index');
    $routes->post('login', 'Auth\LoginController::authenticate', ['filter' => 'ratelimit:20,60']);
    $routes->get('register', 'Auth\RegisterController::index');
    $routes->post('register', 'Auth\RegisterController::store', ['filter' => 'ratelimit:15,60']);
    $routes->get('verify-email', 'Auth\RegisterController::verifyEmailForm');
    $routes->post('verify-email', 'Auth\RegisterController::verifyEmailOtp', ['filter' => 'ratelimit:20,60']);
    $routes->post('verify-email/resend', 'Auth\RegisterController::resendEmailOtp', ['filter' => 'ratelimit:10,60']);
    $routes->post('auth/google-verify', 'Auth\RegisterController::googleVerify', ['filter' => 'ratelimit:20,60']);
    $routes->get('forgot-password', 'Auth\PasswordController::forgot');
    $routes->post('forgot-password', 'Auth\PasswordController::sendReset', ['filter' => 'ratelimit:10,60']);
    $routes->get('reset-password', 'Auth\PasswordController::resetForm');
    $routes->get('reset-password/(:segment)', 'Auth\PasswordController::resetForm/$1');
    $routes->post('reset-password', 'Auth\PasswordController::updatePassword', ['filter' => 'ratelimit:15,60']);

    // Page 2: Core Members & Organizing Team Portal (Hidden Entry)
    $routes->get('staff-portal-login', 'Auth\LoginController::staffPortal');
    $routes->post('staff-portal-login', 'Auth\LoginController::authenticateStaff', ['filter' => 'ratelimit:15,60']);

    // Page 3: Super Admin Vault Portal (Hidden Entry)
    $routes->get('super-vault-login', 'Auth\LoginController::superAdminPortal');
    $routes->post('super-vault-login', 'Auth\LoginController::authenticateSuperAdmin', ['filter' => 'ratelimit:10,60']);
    $routes->post('super-vault-login/setup', 'Auth\LoginController::bootstrapSuperAdmin', ['filter' => 'ratelimit:5,60']);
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
    $routes->post('notifications/broadcast', 'NotificationController::broadcast', ['filter' => 'perm:notifications.broadcast']);
    $routes->post('notifications/read/(:num)', 'NotificationController::markRead/$1');
    $routes->post('notifications/mark-all-read', 'NotificationController::markAllRead');
});

// Super Admin Locked Governance Routes (Strictly Super Admin Only)
$routes->group('admin', ['filter' => ['auth', 'role:super_admin']], static function ($routes) {
    $routes->get('dashboard', 'Admin\DashboardController::index');
    $routes->post('events/approve/(:num)', 'Admin\DashboardController::approveEvent/$1');
    $routes->post('events/reject/(:num)', 'Admin\DashboardController::rejectEvent/$1');

    $routes->get('settings', 'Admin\SettingsController::settings');
    $routes->post('settings/save', 'Admin\SettingsController::saveSettings');
    $routes->post('settings/permissions', 'Admin\SettingsController::saveRolePermissions');
    $routes->post('settings/permissions-matrix', 'Admin\SettingsController::saveMatrixPermissions');
    $routes->post('settings/permissions-reset/(:num)', 'Admin\SettingsController::resetRoleDefaults/$1');
    $routes->post('settings/user-permissions', 'Admin\SettingsController::saveUserPermissions');
    $routes->post('settings/user-permissions/reset/(:num)', 'Admin\SettingsController::resetUserPermissions/$1');
});

// Granular Administration Modules (Role Matrix OR Individual User Override)
$routes->group('admin', ['filter' => 'auth'], static function ($routes) {
    $routes->get('users', 'Admin\UserController::index', ['filter' => 'perm:users.view,users.create,users.edit,users.toggle']);
    $routes->post('users/store', 'Admin\UserController::store', ['filter' => 'perm:users.create']);
    $routes->post('users/update/(:num)', 'Admin\UserController::update/$1', ['filter' => 'perm:users.edit']);
    $routes->post('users/toggle/(:num)', 'Admin\UserController::toggleStatus/$1', ['filter' => 'perm:users.toggle']);

    $routes->get('colleges', 'Admin\SettingsController::colleges', ['filter' => 'perm:colleges.view,colleges.create,colleges.edit,colleges.toggle,colleges.delete,colleges.restore']);
    $routes->post('colleges/store', 'Admin\SettingsController::storeCollege', ['filter' => 'perm:colleges.create']);
    $routes->post('colleges/update/(:num)', 'Admin\SettingsController::updateCollege/$1', ['filter' => 'perm:colleges.edit']);
    $routes->post('colleges/toggle/(:num)', 'Admin\SettingsController::toggleCollege/$1', ['filter' => 'perm:colleges.toggle']);
    $routes->post('colleges/delete/(:num)', 'Admin\SettingsController::deleteCollege/$1', ['filter' => 'perm:colleges.delete']);
    $routes->post('colleges/restore/(:num)', 'Admin\SettingsController::restoreCollege/$1', ['filter' => 'perm:colleges.restore']);

    $routes->get('expense-categories', 'Admin\SettingsController::expenseCategories', ['filter' => 'perm:expense_types.view,expense_types.create,expense_types.edit']);
    $routes->post('expense-categories/store', 'Admin\SettingsController::storeExpenseCategory', ['filter' => 'perm:expense_types.create']);
    $routes->post('expense-categories/update/(:num)', 'Admin\SettingsController::updateExpenseCategory/$1', ['filter' => 'perm:expense_types.edit']);

    $routes->get('audit-logs', 'Admin\SettingsController::auditLogs', ['filter' => 'perm:audit.logs_view,audit.login_view']);
});

// College President Dashboard
$routes->group('president', ['filter' => ['auth', 'role:college_president,super_admin']], static function ($routes) {
    $routes->get('dashboard', 'President\DashboardController::index');
});

// Coordinator Workspace & Atomic Operational Endpoints
$routes->group('teacher', ['filter' => 'auth'], static function ($routes) {
    $routes->get('dashboard', 'Teacher\DashboardController::index', ['filter' => 'role:teacher,college_president,super_admin']);
    $routes->get('workflow', 'Teacher\WorkflowController::index', ['filter' => 'perm:events.view,events.manage_view,participants.view,submissions.view,rubrics.view,judges.assign,results.view,certificates.view']);

    // Events, Rounds, Topics & Rules
    $routes->get('events', 'Teacher\EventController::index', ['filter' => 'perm:events.view,events.create,events.edit,events.delete']);
    $routes->get('events/manage/(:num)', 'Teacher\EventController::manage/$1', ['filter' => 'perm:events.manage_view,events.view,events.edit,events.status,events.rounds_add,events.rounds_edit,events.rules_add,events.topics_add']);
    $routes->get('events/create', 'Teacher\EventController::create', ['filter' => 'perm:events.create']);
    $routes->post('events/store', 'Teacher\EventController::store', ['filter' => 'perm:events.create']);
    $routes->get('events/edit/(:num)', 'Teacher\EventController::edit/$1', ['filter' => 'perm:events.edit']);
    $routes->post('events/update/(:num)', 'Teacher\EventController::update/$1', ['filter' => 'perm:events.edit']);
    $routes->post('events/status/(:num)', 'Teacher\EventController::updateStatus/$1', ['filter' => 'perm:events.status']);
    $routes->post('events/delete/(:num)', 'Teacher\EventController::delete/$1', ['filter' => 'perm:events.delete']);
    $routes->post('events/(:num)/rules', 'Teacher\EventController::addRule/$1', ['filter' => 'perm:events.rules_add']);
    $routes->post('events/rules/delete/(:num)', 'Teacher\EventController::deleteRule/$1', ['filter' => 'perm:events.rules_delete']);
    $routes->post('events/(:num)/topics', 'Teacher\EventController::addTopic/$1', ['filter' => 'perm:events.topics_add']);
    $routes->post('events/(:num)/topics/generate', 'Teacher\EventController::generateTopics/$1', ['filter' => 'perm:events.topics_generate']);
    $routes->post('events/(:num)/rounds', 'Teacher\RoundController::store/$1', ['filter' => 'perm:events.rounds_add']);
    $routes->post('rounds/update/(:num)', 'Teacher\RoundController::update/$1', ['filter' => 'perm:events.rounds_edit']);
    $routes->post('rounds/delete/(:num)', 'Teacher\RoundController::delete/$1', ['filter' => 'perm:events.rounds_delete']);

    // Participants & KYC
    $routes->get('participants', 'Teacher\ParticipantController::index', ['filter' => 'perm:participants.view,participants.approve,participants.reject']);
    $routes->get('kyc/file/(:num)', 'Teacher\ParticipantController::viewKycFile/$1', ['filter' => 'perm:participants.kyc_view,participants.view']);
    $routes->post('participants/approve/(:num)', 'Teacher\ParticipantController::approve/$1', ['filter' => 'perm:participants.approve']);
    $routes->post('participants/reject/(:num)', 'Teacher\ParticipantController::reject/$1', ['filter' => 'perm:participants.reject']);

    // Submissions & Integrity
    $routes->get('submissions', 'Teacher\SubmissionController::index', ['filter' => 'perm:submissions.view,submissions.lock,submissions.reopen,submissions.duplicate_scan,submissions.duplicate_resolve,submissions.repo_verify,submissions.verify_forward']);
    $routes->get('submissions/file/(:num)', 'Teacher\SubmissionController::downloadFile/$1', ['filter' => 'perm:submissions.download,submissions.view']);
    $routes->get('submissions/video/(:num)', 'Teacher\SubmissionController::streamVideo/$1', ['filter' => 'perm:submissions.download,submissions.view']);
    $routes->post('submissions/verify/(:num)', 'Teacher\SubmissionController::verifyByPresident/$1', ['filter' => 'perm:submissions.verify_forward']);
    $routes->post('submissions/forward-judge/(:num)', 'Teacher\SubmissionController::forwardToJudge/$1', ['filter' => 'perm:submissions.verify_forward']);
    $routes->post('submissions/reject-verification/(:num)', 'Teacher\SubmissionController::rejectByPresident/$1', ['filter' => 'perm:submissions.verify_forward']);
    $routes->post('submissions/reopen/(:num)', 'Teacher\SubmissionController::reopen/$1', ['filter' => 'perm:submissions.reopen']);
    $routes->post('submissions/lock/(:num)', 'Teacher\SubmissionController::lock/$1', ['filter' => 'perm:submissions.lock']);
    $routes->post('submissions/rescan/(:num)', 'Teacher\SubmissionController::rescanDuplicates/$1', ['filter' => 'perm:submissions.duplicate_scan']);
    $routes->post('submissions/check-repo/(:num)', 'Teacher\SubmissionController::checkRepo/$1', ['filter' => 'perm:submissions.repo_verify']);
    $routes->post('duplicates/review/(:num)', 'Teacher\SubmissionController::reviewDuplicate/$1', ['filter' => 'perm:submissions.duplicate_resolve']);

    // Rubrics & Judges
    $routes->get('rubrics', 'Teacher\RubricController::index', ['filter' => 'perm:rubrics.view,rubrics.create,rubrics.criteria_add,rubrics.criteria_delete,judges.create,judges.assign,judges.auto_assign']);
    $routes->post('rubrics/store', 'Teacher\RubricController::storeRubric', ['filter' => 'perm:rubrics.create']);
    $routes->post('rubrics/(:num)/criteria', 'Teacher\RubricController::addCriterion/$1', ['filter' => 'perm:rubrics.criteria_add']);
    $routes->post('rubrics/criterion/delete/(:num)', 'Teacher\RubricController::deleteCriterion/$1', ['filter' => 'perm:rubrics.criteria_delete']);
    $routes->post('judges/create', 'Teacher\JudgeController::createJudge', ['filter' => 'perm:judges.create']);
    $routes->post('judges/assign', 'Teacher\JudgeController::assign', ['filter' => 'perm:judges.assign']);
    $routes->post('judges/unassign/(:num)', 'Teacher\JudgeController::unassign/$1', ['filter' => 'perm:judges.assign']);
    $routes->post('judges/auto-assign', 'Teacher\JudgeController::autoAssignRound', ['filter' => 'perm:judges.auto_assign']);

    // Results & Audit
    $routes->get('results', 'Teacher\ResultController::index', ['filter' => 'perm:results.view,results.calculate,results.reopen_eval,results.publish']);
    $routes->post('results/calculate/(:num)', 'Teacher\ResultController::calculate/$1', ['filter' => 'perm:results.calculate']);
    $routes->post('results/reopen-eval/(:num)', 'Teacher\ResultController::reopenEvaluation/$1', ['filter' => 'perm:results.reopen_eval']);
    $routes->post('results/publish/(:num)', 'Teacher\ResultController::approveAndPublish/$1', ['filter' => 'perm:results.publish']);
});

// Judge Routes (Strict Blind Evaluation Role)
$routes->group('judge', ['filter' => ['auth', 'role:judge', 'perm:evaluations.score']], static function ($routes) {
    $routes->get('dashboard', 'Judge\DashboardController::index');
    $routes->get('evaluations', 'Judge\EvaluationController::index');
    $routes->get('evaluate/(:num)', 'Judge\EvaluationController::evaluate/$1');
    $routes->post('evaluate/(:num)', 'Judge\EvaluationController::submit/$1');
    $routes->post('evaluate/(:num)/copilot', 'Judge\EvaluationController::aiCopilot/$1');
    $routes->post('evaluate/(:num)/bookmark', 'Judge\EvaluationController::toggleBookmark/$1');
    $routes->post('evaluate/(:num)/recuse', 'Judge\EvaluationController::recuse/$1');
    $routes->get('evaluate/(:num)/file/(:num)', 'Judge\EvaluationController::downloadAnonymousFile/$1/$2');
    $routes->get('evaluate/(:num)/video/(:num)', 'Judge\EvaluationController::streamAnonymousVideo/$1/$2');
});

// Student / Participant Routes
$routes->group('student', ['filter' => ['auth', 'role:student']], static function ($routes) {
    $routes->get('dashboard', 'Student\DashboardController::index');
    $routes->get('events', 'Student\RegistrationController::index', ['filter' => 'perm:student.events_browse']);
    $routes->post('events/register/(:num)', 'Student\RegistrationController::register/$1', ['filter' => 'perm:student.event_register']);
    $routes->get('teams', 'Student\TeamController::index', ['filter' => 'perm:student.teams_view']);
    $routes->post('teams/(:num)/add-member', 'Student\TeamController::addMember/$1', ['filter' => 'perm:student.teams_add_member']);
    $routes->post('teams/(:num)/remove/(:num)', 'Student\TeamController::removeMember/$1/$2', ['filter' => 'perm:student.teams_remove_member']);
    $routes->post('kyc/(:num)', 'Student\TeamController::submitKyc/$1', ['filter' => 'perm:student.kyc_submit']);
    $routes->get('submissions', 'Student\SubmissionController::index', ['filter' => 'perm:student.submission_view']);
    $routes->post('submissions/store', 'Student\SubmissionController::store', ['filter' => 'perm:student.submission_submit']);
    $routes->get('submissions/video/(:num)', 'Student\SubmissionController::streamVideo/$1', ['filter' => 'perm:student.submission_view']);
    $routes->get('passes', 'EventPassController::studentPasses', ['filter' => 'perm:student.passes_view']);
    $routes->get('results', 'Student\ResultController::index', ['filter' => 'perm:student.results_view']);
    $routes->get('certificates', 'CertificateController::studentList', ['filter' => 'perm:student.certificates_view']);
});

// Laboratories (Atomic Permissions)
$routes->group('laboratories', ['filter' => 'auth'], static function ($routes) {
    $routes->get('/', 'LaboratoryController::index', ['filter' => 'perm:labs.view,labs.create,labs.image_analyze,labs.structure_edit,labs.auto_allocate,labs.multi_allocate,labs.manual_assign']);
    $routes->post('store', 'LaboratoryController::storeLab', ['filter' => 'perm:labs.create']);
    $routes->post('upload-image/(:num)', 'LaboratoryController::uploadLabImage/$1', ['filter' => 'perm:labs.image_analyze']);
    $routes->post('apply-structure/(:num)', 'LaboratoryController::applyStructure/$1', ['filter' => 'perm:labs.structure_edit']);
    $routes->post('seat/toggle/(:num)', 'LaboratoryController::toggleSeat/$1', ['filter' => 'perm:labs.seat_toggle']);
    $routes->post('seat/type/(:num)', 'LaboratoryController::setSeatType/$1', ['filter' => 'perm:labs.seat_type']);
    $routes->post('seat/rotate/(:num)', 'LaboratoryController::rotateSeat/$1', ['filter' => 'perm:labs.seat_rotate']);
    $routes->post('seat/move', 'LaboratoryController::moveOrSwapSeat', ['filter' => 'perm:labs.seat_move']);
    $routes->post('seat/add/(:num)', 'LaboratoryController::addStation/$1', ['filter' => 'perm:labs.seat_add']);
    $routes->post('seat/unassign/(:num)', 'LaboratoryController::unassignSeat/$1', ['filter' => 'perm:labs.unassign']);
    $routes->post('auto-allocate', 'LaboratoryController::autoAllocate', ['filter' => 'perm:labs.auto_allocate']);
    $routes->post('multi-allocate', 'LaboratoryController::multiAllocate', ['filter' => 'perm:labs.multi_allocate']);
    $routes->post('manual-assign', 'LaboratoryController::manualAssign', ['filter' => 'perm:labs.manual_assign']);
});
$routes->get('laboratories/viewer', 'LaboratoryController::viewer', ['filter' => ['auth', 'perm:student.passes_view,student.results_view,labs.view']]);

// Certificates Management & Downloads (Every Action Separate)
$routes->group('certificates', ['filter' => 'auth'], static function ($routes) {
    $routes->get('/', 'CertificateController::index', ['filter' => 'perm:certificates.view,certificates.template_view,certificates.design,certificates.issue,certificates.revoke']);
    $routes->get('roster/sample-csv', 'CertificateController::downloadSampleCsv', ['filter' => 'perm:certificates.issue,certificates.view']);
    $routes->post('roster/headings/(:num)', 'CertificateController::saveRosterHeadings/$1', ['filter' => 'perm:certificates.issue,certificates.design']);
    $routes->post('roster/sync/(:num)', 'CertificateController::syncRoster/$1', ['filter' => 'perm:certificates.issue']);
    $routes->post('roster/import/(:num)', 'CertificateController::importRoster/$1', ['filter' => 'perm:certificates.issue']);
    $routes->post('roster/add/(:num)', 'CertificateController::addRosterParticipant/$1', ['filter' => 'perm:certificates.issue']);
    $routes->post('roster/update/(:num)/(:num)', 'CertificateController::updateRosterParticipant/$1/$2', ['filter' => 'perm:certificates.issue']);
    $routes->post('roster/delete/(:num)/(:num)', 'CertificateController::deleteRosterParticipant/$1/$2', ['filter' => 'perm:certificates.issue']);
    $routes->post('template/store', 'CertificateController::storeTemplate', ['filter' => 'perm:certificates.design']);
    $routes->post('template/update/(:num)', 'CertificateController::updateTemplate/$1', ['filter' => 'perm:certificates.design']);
    $routes->post('template/default/(:num)', 'CertificateController::setDefaultTemplate/$1', ['filter' => 'perm:certificates.design']);
    $routes->get('template/preview/(:num)', 'CertificateController::previewTemplate/$1', ['filter' => 'perm:certificates.preview']);
    $routes->post('mail-draft/save/(:num)', 'CertificateController::saveMailDraft/$1', ['filter' => 'perm:certificates.issue,certificates.design']);
    $routes->get('mail-draft/export/(:num)', 'CertificateController::exportMailDraftTxt/$1', ['filter' => 'perm:certificates.issue,certificates.view']);
    $routes->post('generate/(:num)', 'CertificateController::generateForEvent/$1', ['filter' => 'perm:certificates.issue']);
    $routes->post('regenerate/(:num)', 'CertificateController::regenerateDraftPdfs/$1', ['filter' => 'perm:certificates.issue']);
    $routes->post('approve-send/(:num)', 'CertificateController::approveAndSend/$1', ['filter' => 'perm:certificates.issue']);
    $routes->post('approve-one/(:num)', 'CertificateController::approveAndSendOne/$1', ['filter' => 'perm:certificates.issue']);
    $routes->post('revoke/(:num)', 'CertificateController::revoke/$1', ['filter' => 'perm:certificates.revoke']);
});
$routes->get('certificates/download/(:num)', 'CertificateController::downloadPdf/$1', ['filter' => 'auth']);

// Event Passes Scanner & Check-Ins
$routes->get('passes/download/(:num)', 'EventPassController::downloadPdf/$1', ['filter' => 'auth']);
$routes->group('passes', ['filter' => 'auth'], static function ($routes) {
    $routes->get('scanner', 'EventPassController::scanner', ['filter' => 'perm:passes.scanner_view']);
    $routes->post('verify', 'EventPassController::verifyAjax', ['filter' => 'perm:passes.scan_checkin']);
    $routes->get('checkins', 'EventPassController::checkins', ['filter' => 'perm:passes.checkins_view']);
});

// Expenses (Individual Permissions)
$routes->group('expenses', ['filter' => 'auth'], static function ($routes) {
    $routes->get('/', 'ExpenseController::index', ['filter' => 'perm:expenses.view,expenses.create,expenses.edit,expenses.delete']);
    $routes->get('attachment/(:num)', 'ExpenseController::viewAttachment/$1', ['filter' => 'perm:expenses.attachment_view']);
    $routes->get('export-pdf/(:num)', 'ExpenseController::exportPdf/$1', ['filter' => 'perm:expenses.export_pdf']);
    $routes->post('store', 'ExpenseController::store', ['filter' => 'perm:expenses.create']);
    $routes->post('update/(:num)', 'ExpenseController::update/$1', ['filter' => 'perm:expenses.edit']);
    $routes->post('delete/(:num)', 'ExpenseController::delete/$1', ['filter' => 'perm:expenses.delete']);
});

// Core Committee Hub, Offline Roster Imports & Timeline SLA
$routes->group('core', ['filter' => 'auth'], static function ($routes) {
    $routes->get('/', 'CoreCommitteeController::index', ['filter' => 'perm:core.view,core.members_manage,core.tasks_create,core.tasks_update,offline.import']);
    $routes->post('members/sync/(:num)', 'CoreCommitteeController::syncMembers/$1', ['filter' => 'perm:core.members_manage']);
    $routes->post('members/add/(:num)', 'CoreCommitteeController::addMember/$1', ['filter' => 'perm:core.members_manage']);
    $routes->post('members/create-login/(:num)', 'CoreCommitteeController::createMemberLogin/$1', ['filter' => 'perm:core.members_manage']);
    $routes->post('members/delete/(:num)', 'CoreCommitteeController::deleteMember/$1', ['filter' => 'perm:core.members_manage']);
    $routes->post('tasks/create/(:num)', 'CoreCommitteeController::createTask/$1', ['filter' => 'perm:core.tasks_create']);
    $routes->post('tasks/load-common/(:num)', 'CoreCommitteeController::loadStandardChecklist/$1', ['filter' => 'perm:core.tasks_create']);
    $routes->post('tasks/status/(:num)', 'CoreCommitteeController::updateTaskStatus/$1', ['filter' => 'perm:core.tasks_update,core.tasks_create']);
    $routes->post('tasks/delete/(:num)', 'CoreCommitteeController::deleteTask/$1', ['filter' => 'perm:core.tasks_create']);
    $routes->post('templates/add', 'CoreCommitteeController::addTemplate', ['filter' => 'perm:core.tasks_templates']);
    $routes->post('templates/delete/(:num)', 'CoreCommitteeController::deleteTemplate/$1', ['filter' => 'perm:core.tasks_templates']);
    $routes->post('offline-import/(:num)', 'CoreCommitteeController::importOfflineData/$1', ['filter' => 'perm:offline.import']);
    $routes->get('offline-sample/(:segment)', 'CoreCommitteeController::downloadOfflineSample/$1', ['filter' => 'perm:offline.import,core.view']);
});

// Built-in Online Meet Studio (Core Meetings & All-Participant Event Sessions)
$routes->group('meetings', ['filter' => 'auth'], static function ($routes) {
    $routes->get('/', 'MeetingController::index', ['filter' => 'perm:meetings.view,meetings.create,meetings.join']);
    $routes->post('store', 'MeetingController::store', ['filter' => 'perm:meetings.create']);
    $routes->get('room/(:segment)', 'MeetingController::room/$1', ['filter' => 'perm:meetings.join,meetings.view']);
    $routes->get('room/(:segment)/sync', 'MeetingController::sync/$1', ['filter' => 'perm:meetings.join,meetings.view']);
    $routes->post('room/(:segment)/message', 'MeetingController::sendMessage/$1', ['filter' => 'perm:meetings.join']);
    $routes->post('room/(:segment)/signal', 'MeetingController::sendSignal/$1', ['filter' => 'perm:meetings.join']);
    $routes->post('room/(:segment)/minutes', 'MeetingController::saveMinutes/$1', ['filter' => 'perm:meetings.moderate,meetings.create']);
    $routes->post('room/(:segment)/end', 'MeetingController::endMeeting/$1', ['filter' => 'perm:meetings.moderate,meetings.create']);
    $routes->get('room/(:segment)/leave', 'MeetingController::leave/$1');
});

// Reports & AI Insights Studio
$routes->group('reports', ['filter' => 'auth'], static function ($routes) {
    $routes->get('/', 'Teacher\ReportController::index', ['filter' => 'perm:reports.view,reports.export_csv,reports.export_pdf,reports.formats_manage']);
    $routes->post('format/upload', 'Teacher\ReportController::uploadFormat', ['filter' => 'perm:reports.formats_manage']);
    $routes->post('format/update/(:num)', 'Teacher\ReportController::updateFormat/$1', ['filter' => 'perm:reports.formats_manage']);
    $routes->post('format/delete/(:num)', 'Teacher\ReportController::deleteFormat/$1', ['filter' => 'perm:reports.formats_manage']);
    $routes->post('media/upload-photos/(:num)', 'Teacher\ReportController::uploadPhotos/$1', ['filter' => 'perm:reports.formats_manage,reports.view']);
    $routes->post('media/upload-docs/(:num)', 'Teacher\ReportController::uploadDocuments/$1', ['filter' => 'perm:reports.formats_manage,reports.view']);
    $routes->post('media/delete/(:num)', 'Teacher\ReportController::deleteMedia/$1', ['filter' => 'perm:reports.formats_manage,reports.view']);
    $routes->get('media/download/(:num)', 'Teacher\ReportController::downloadMedia/$1', ['filter' => 'perm:reports.view,reports.export_pdf']);
    $routes->get('export-custom-pdf/(:num)', 'Teacher\ReportController::exportCustomPdf/$1', ['filter' => 'perm:reports.export_pdf']);
    $routes->get('export-custom-doc/(:num)', 'Teacher\ReportController::exportCustomDoc/$1', ['filter' => 'perm:reports.export_pdf,reports.view']);
    $routes->get('export-csv/(:num)/(:segment)', 'Teacher\ReportController::exportCsv/$1/$2', ['filter' => 'perm:reports.export_csv']);
    $routes->get('export-pdf/(:num)/(:segment)', 'Teacher\ReportController::exportPdf/$1/$2', ['filter' => 'perm:reports.export_pdf']);
});
$routes->group('chatbot', ['filter' => 'auth'], static function ($routes) {
    $routes->get('manage', 'ChatbotController::manage', ['filter' => 'perm:chatbot.studio']);
});

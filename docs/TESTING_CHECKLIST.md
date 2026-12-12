# Security & Functional Verification Checklist

## Automated PHPUnit Test Execution
Once XAMPP MySQL is started, migrated, and seeded:
```bash
/Applications/XAMPP/xamppfiles/bin/php vendor/bin/phpunit
```

## Section 18 Mandatory Verification Scenarios

| # | Scenario | Enforced Implementation |
|---|---|---|
| 1 | Unauthorized users cannot access protected pages | `AuthFilter` on all non-public route groups redirects to `/login` (or returns HTTP `401` JSON for AJAX). |
| 2 | Teachers cannot access Super Admin functions | `RoleFilter` (`role:super_admin` on `/admin/*`) returns HTTP `403` and logs `security.unauthorized_access` in `audit_logs`. |
| 3 | Judges cannot view participant identities during anonymous evaluation | `Judge\DashboardController` and `Judge\EvaluationController` select only `anonymous_eval_code` and project fields; downloads strip original filenames. |
| 4 | Judges cannot modify evaluations after locking | `EvaluationController::submit` checks `evaluation_locks.is_locked` & `assignment_status === 'submitted'`, rejects modification, and logs tamper attempts. |
| 5 | Duplicate submissions are flagged | `SubmissionIntegrityService::runDuplicateChecks` checks normalized repo URLs, title similarity, description similarity, and file SHA-256 hashes. |
| 6 | Submission changes after deadlines are restricted | `Student\SubmissionController::store` verifies `event_rounds.submission_deadline`, locks the submission, logs `late_attempt` flag, and requires teacher reopen with reason. |
| 7 | Marks are calculated correctly | `ResultCalculationService::calculateForEvent` computes judge averages, round weights (`weighted_average`, `average`, `sum`), percentages, and tie-breakers on PHP backend. |
| 8 | Unauthorized result changes are rejected | Only `teacher`, `college_president`, `super_admin` can calculate/reopen/publish; reopening requires mandatory `reason`. |
| 9 | Every result modification is audited | `AuditService::logResultChange` writes immutable rows to `result_change_logs` with `previous_marks`, `updated_marks`, actor, timestamp, IP, and reason. |
| 10 | Laboratory capacity is never exceeded | `LaboratoryController::autoAllocate` iterates only available seats (`is_available = 1`) and stops when seats run out. |
| 11 | A participant cannot receive duplicate seats | `autoAllocate` skips already-allocated users, and `manualAssign` deletes any prior seat for that user in the event + DB `UNIQUE (event_id, seat_id)`. |
| 12 | Certificates have unique verification IDs | `certificates.certificate_uid` & `verification_token` have DB `UNIQUE` constraints and QR codes embed the verification URL. |
| 13 | Revoked certificates display correct status | `VerificationController::index` queries `certificates` + `certificate_revocations` and displays **REVOKED CERTIFICATE** with reason. |
| 14 | Invalid QR passes are rejected | `EventPassController::verifyAjax` validates pass existence, event match, and registration status, returning `Invalid Pass` / `Wrong Event` / `Cancelled Registration`. |
| 15 | Duplicate check-ins are prevented | `event_checkins` has `UNIQUE (pass_id)` and `verifyAjax` checks prior check-ins inside a transaction, returning `Already Checked In`. |
| 16 | Event reports match database records | `ReportController` queries live MySQL tables (`result_calculations`, `evaluation_feedback`, `registrations`, `event_checkins`, `event_expenses`, `certificates`). |
| 17 | Expense totals are accurate | `ExpenseController` sums `event_expenses` where `deleted_at IS NULL` grouped by category and exports matching PDFs/CSVs. |
| 18 | Mobile layouts work properly | Responsive Bootstrap 5 grid, collapsible off-canvas sidebar (`< 992px`), and responsive tables (`table-responsive`). |

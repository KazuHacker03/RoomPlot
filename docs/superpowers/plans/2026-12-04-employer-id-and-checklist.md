# Employer ID Login + Fix Checklist Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Replace email login with an admin-issued Employer ID, force temporary-password changes, and close the 21-item Class Scheduler fix checklist without changing page URLs.

**Architecture:** Keep the existing PHP pages and session shape. Add `users.employer_id` as the login key, but continue storing the user's email in `$_SESSION['user']` so the existing email-based lookups and role scoping keep working. Add shared helpers in `includes/auth.php` for Employer ID generation, status labels, password policy, and forced password changes. Fix the dashboard/room pages against the same database rows, then apply the small UI/copy fixes in place.

**Tech Stack:** PHP 8 + PDO, MySQL/MariaDB (`roomplot`), vanilla JS/CSS, PowerShell smoke tests.

**Spec:** `C:\Users\Joshua Joel B. Mateo\Downloads\Class_Scheduler_Fix_Checklist.docx` plus the conversation requirements: Employer ID login, registration first, admin-issued credentials, no email sending, role scoping preserved, six demo professors kept.

## Global Constraints

- Do not send email; credentials are issued manually by the administrator.
- Keep stable page URLs and the existing folder structure.
- Keep the six demo professors and all existing role-scoped views working.
- Dean scoped by school, Program Chair by `programs.chair`, Professor by `professors.name`/email.
- Student role stays removed.
- All visible copy stays English.
- Do not rebuild the live database. Apply additive migrations only.

## Review Focus

- A user who has never signed in must see a non-"Welcome back" heading; a returning session must see "Welcome back!".
- A temporary-password account must be unable to reach any page except Set Password and Logout.
- A Viewer who types an admin URL must receive a 403, not the page.
- A request with a non-`@ccsjdm.edu.ph` email must be rejected before insert.
- A class with the same professor in two rooms at the same time must be blocked.

---

### Task 1: Add Employer IDs to the schema and live database

**Files:**
- Modify: `database/roomplot.sql`
- Modify: `database/setup.php`
- Create: `database/migrate-employer-id.php` (one-time additive migration)
- Test: `tests/employer-id-smoke.ps1`

**Interfaces:**
- Produces: `users.employer_id VARCHAR(20) NOT NULL UNIQUE`
- Produces: `generate_employer_id(PDO $pdo): string` in `includes/auth.php`

- [ ] Add `employer_id` after `email` in `CREATE TABLE users`, with `UNIQUE KEY employer_id`.
- [ ] Seed demo IDs: `EMP-0001` through `EMP-0012` in the same order as the existing seed rows.
- [ ] Remove the `Test Applicant` access-request seed row.
- [ ] Write `database/migrate-employer-id.php` to `ALTER TABLE users ADD COLUMN employer_id ...`, backfill existing rows by id, then add the unique index. It must be safe to run twice.
- [ ] Add `generate_employer_id()` in `includes/auth.php`: reads the highest numeric suffix, returns `EMP-` + zero-padded next number.
- [ ] Run the migration against the live `roomplot` DB and verify every user has a unique Employer ID.
- [ ] Test: `tests/employer-id-smoke.ps1` asserts the column exists, every user has an ID, and `generate_employer_id()` returns a new unused ID.
- [ ] Run: `php -l includes/auth.php`, then the smoke test. Expected: PASS.

### Task 2: Change login to Employer ID and force password changes

**Files:**
- Modify: `index.php`
- Modify: `includes/auth.php`
- Modify: `includes/sidebar.php`
- Modify: `set-password.php`
- Test: `tests/login-smoke.ps1`

**Interfaces:**
- Consumes: `users.employer_id`
- Produces: `password_policy_error(string $password): ?string`
- Produces: `force_password_change(PDO $pdo): void` called from `includes/sidebar.php`

- [ ] In `index.php`, replace the email field with `Employer ID` (`name="employer_id"`, `autocomplete="username"`), and look up `WHERE employer_id = ?`.
- [ ] Keep `$_SESSION['user'] = $user['email']` so existing lookups keep working.
- [ ] After a successful login, redirect to `set-password.php` when `must_change_password` is set; otherwise `dashboard.php`.
- [ ] Add `password_policy_error()`: at least 8 characters, one uppercase, one lowercase, one number, one symbol. Use it in `set-password.php` instead of the current two checks.
- [ ] Add `force_password_change()` to `includes/sidebar.php`: when the signed-in user has `must_change_password` and the current page is not `set-password.php`, redirect to `set-password.php`.
- [ ] Show the signed-in Employer ID in the sidebar account block.
- [ ] Set `must_change_password = 1` for the two seeded Administrator accounts in `roomplot.sql`; keep existing passwords valid for first sign-in.
- [ ] Add login heading behavior: first page load in a session shows `Sign up now`; later loads show `Welcome back!`.
- [ ] Test: `tests/login-smoke.ps1` signs in with `admin@ccsjdm.edu.ph` / `Admin@123` using the seeded Employer ID, asserts the redirect to `set-password.php`, changes the password with a strong value, then reaches `dashboard.php`. It restores the original password at the end.
- [ ] Run: `php -l index.php; php -l includes/auth.php; php -l includes/sidebar.php; php -l set-password.php`, then the smoke test. Expected: PASS.

### Task 3: Issue Employer ID + temporary password on approval

**Files:**
- Modify: `approval.php`
- Modify: `requestaccess.php`
- Modify: `passwordresets.php`
- Modify: `forgetpassword.php`
- Modify: `database/setup.php`
- Test: `tests/request-access-smoke.ps1`

**Interfaces:**
- Consumes: `generate_employer_id(PDO $pdo): string`
- Produces: approval flash includes both `Employer ID` and `Temporary password`

- [ ] In `approval.php`, generate an Employer ID inside the approval transaction and insert it with the new user.
- [ ] Flash both credentials: `Employer ID: ...` and `Temporary password: ...`, plus a line that the user must change it at first sign-in.
- [ ] In `requestaccess.php`, reject emails that do not end with `@ccsjdm.edu.ph` (case-insensitive), with a clear error.
- [ ] Update the request success copy: the administrator will issue an Employer ID and temporary password after approval.
- [ ] In `passwordresets.php`, show the Employer ID alongside the reset temporary password.
- [ ] In `forgetpassword.php`, keep the existing email-reset flow but say the administrator will issue a temporary password.
- [ ] In `database/setup.php`, stop printing plaintext demo passwords. Show Employer IDs and a note to use the administrator-issued passwords.
- [ ] Update `tests/request-access-smoke.ps1` to use `@ccsjdm.edu.ph` test emails, assert approval creates an Employer ID, and clean up the created users/requests.
- [ ] Run: `php -l` on all changed PHP files, then the smoke test. Expected: PASS.

### Task 4: Make dashboard, room management, and availability agree

**Files:**
- Modify: `dashboard.php`
- Modify: `room-availability.php`
- Modify: `room-management.php`
- Modify: `includes/auth.php`
- Modify: `style/dashboard.css`
- Modify: `style/room-availability.css`
- Test: `tests/dashboard-consistency.ps1`

**Interfaces:**
- Produces: `schedule_status_label(string $status): string`
- Produces: `pending_section_count(PDO $pdo): int`

- [ ] Add `schedule_status_label()` mapping `pending => Pending`, `submitted => Pending Approval`, `approved => Approved`, `rejected => Rejected`.
- [ ] Add `pending_section_count()` counting distinct `program|year|section` rows with `status = 'submitted'`.
- [ ] In `dashboard.php`, replace all sample stats, room grid, and utilization with database queries.
- [ ] Dashboard cards become links: Total Rooms -> `room-management.php` (admin) or `room-availability.php`; Occupied/Available -> `room-availability.php`; Classes Today -> `schedule-calendar.php`; Pending Approval -> `schedule-approvals.php` (admin) or `schedule-reports.php?status=submitted`.
- [ ] Remove the unexplained `Review Alerts` card.
- [ ] Compute floor utilization from rooms and today's schedules, floors 2-5 only.
- [ ] In `room-availability.php`, fix next/current logic: current class -> `Until <end>`; next class -> `Free until <start>`; no remaining class today -> `No more classes today`; future date -> `No classes scheduled`.
- [ ] In `room-management.php`, make the available/maintenance counts use the same `rooms` rows and exclude currently occupied rooms from "Available" if the dashboard does.
- [ ] Use `schedule_status_label()` in all status displays touched by this task.
- [ ] Test: `tests/dashboard-consistency.ps1` compares the dashboard's total/occupied/available/pending numbers with the same SQL used by the pages.
- [ ] Run: `php -l` on changed PHP files, then the smoke test. Expected: PASS.

### Task 5: Fix conflict checking and duplicate Program field

**Files:**
- Modify: `room-plotting.php`
- Test: `tests/schedule-conflicts.ps1`

**Interfaces:**
- Consumes: existing `room_schedules` rows
- Produces: server-side conflict errors for room, professor, and section

- [ ] Add the missing professor conflict query: same `professor`, same `day_num`, overlapping `start_time`/`end_time`.
- [ ] Keep the existing room and section conflict queries.
- [ ] Keep the end-before-start and 7:00 AM-8:00 PM checks.
- [ ] Remove the duplicate Program select from the add-class form and submit the current `$sp` as a hidden `program` value.
- [ ] Test: `tests/schedule-conflicts.ps1` inserts a temporary room/class, then posts overlapping room, professor, and section entries and asserts each is rejected; it also posts end-before-start and asserts rejection. Clean up temporary rows.
- [ ] Run: `php -l room-plotting.php`, then the smoke test. Expected: PASS.

### Task 6: Finish the checklist copy and layout fixes

**Files:**
- Modify: `index.php`
- Modify: `style/login.css`
- Modify: `approval.php`
- Modify: `passwordresets.php`
- Modify: `includes/sidebar.php`
- Modify: `style/sidebar.css`
- Modify: `schedule-reports.php`
- Modify: `schedule-approvals.php`
- Modify: `schedule-calendar.php`
- Modify: `database/roomplot.sql`
- Test: `tests/checklist-smoke.ps1`

- [ ] Login footer: replace `All Reserve From BSEMC 3-A` with `All Rights Reserved`.
- [ ] Move `Forgot password?` into the password field header so it uses the maroon link style.
- [ ] Access Requests: remove the `Schedules` tab and the `+ Create schedule` button; use a page-specific subtitle.
- [ ] Rename the Password Resets page title/heading to `Password Resets` everywhere.
- [ ] Move the sidebar Account section below the help block so Set Password and Logout sit at the bottom.
- [ ] Use `schedule_status_label()` in Schedule Reports, Schedule Calendar, Room Plotting, and Schedule Approvals.
- [ ] Change the inconsistent program name `Bachelor of Secondary Education` to `BS in Secondary Education` in the SQL seed and live DB.
- [ ] Add status text/tooltips to calendar blocks and week items so status is not color-only.
- [ ] Increase the smallest light-gray text in the shared sidebars/cards to a readable contrast/size.
- [ ] Remove remaining test records from the live DB (`test@school.edu.ph`, `Test Applicant`).
- [ ] Test: `tests/checklist-smoke.ps1` asserts the footer text, no Schedules tab on `approval.php`, no Create schedule button there, Password Resets title, Account section order, consistent status labels, and no test applicant row.
- [ ] Run: `php -l` on changed PHP files, then the smoke test. Expected: PASS.

### Task 7: Full verification

**Files:**
- Test: `tests/request-access-smoke.ps1`
- Test: `tests/login-smoke.ps1`
- Test: `tests/dashboard-consistency.ps1`
- Test: `tests/schedule-conflicts.ps1`
- Test: `tests/checklist-smoke.ps1`

- [ ] Run `php -l` on every PHP file in the project.
- [ ] Run all five smoke tests.
- [ ] Sign in as Administrator, Dean, Program Chair, and Professor; confirm role scoping and stable URLs.
- [ ] Sign in as a Viewer/Professor and request an admin URL directly; confirm 403.
- [ ] Check the login, dashboard, access request, and sidebar at desktop and mobile widths.
- [ ] Confirm the six demo professor logins still work.
- [ ] Report any skipped item and any residual risk.

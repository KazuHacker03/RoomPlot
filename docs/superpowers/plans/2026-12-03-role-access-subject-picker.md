# Role Access and Subject Picker Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Remove student access, make Request Access role-specific, and improve professor subject assignment UI.

**Architecture:** Keep the existing PHP forms and `access_requests.department`; Dean submissions store school code while other roles store program code. Approval derives an account's school from its request. Keep subject links in `professor_subjects`, changing only presentation.

**Tech Stack:** PHP, MySQL, HTML/CSS/JavaScript, PowerShell smoke checks.

**Spec:** `docs/superpowers/specs/2026-12-03-role-access-subject-picker-design.md`

## Global Constraints

- Keep the current project structure and stable page URLs.
- Do not add email sending or dependencies.
- Do not rebuild `roomplot`; remove only the Student demo account from the live DB.
- Preserve multiple subject assignment per professor.

## Review Focus

- Dean request must reject a program code and accept a valid school code.
- Program Chair/Professor request must reject a school code and accept a valid program code.
- Approval of a program request must store that program's school on the created account.
- Switching roles in the browser must enable only the matching School or Program selector.
- Student login, request role, auth scope, and seeded/live demo account must all be removed.

---

### Task 1: Role-specific access requests

**Files:**
- Modify: `requestaccess.php`
- Modify: `approval.php`
- Modify: `script/app.js`
- Test: `tests/request-access-smoke.ps1`

**Interfaces:** Existing `access_requests.department` stores the selected school code for Dean, otherwise the selected program code. Approval maps Dean directly to a school and other roles through `programs.school_code`.

- [ ] Write smoke checks asserting role list excludes Student, Dean renders School only, Program Chair/Professor render Program only, Dean account approval maps the chosen school, and program account approval derives its school.
- [ ] Run checks against current app; confirm expected failures.
- [ ] Implement role-aware validation, conditional fields, client-side role switching, and correct approval mapping.
- [ ] Run the smoke checks; remove isolated test requests/accounts in cleanup.

### Task 2: Remove student sign-in and seeded account

**Files:**
- Modify: `index.php`, `includes/auth.php`, `database/roomplot.sql`
- Delete: `student-login.php`
- Test: `tests/request-access-smoke.ps1`

- [ ] Add assertions that the staff sign-in has no student link, student page is absent, role mapping/scope has no Student case, and seed has no Student account.
- [ ] Run checks to confirm the Student references fail them.
- [ ] Remove Student-specific paths and SQL seed; delete only `student@ccsjdm.edu.ph` from live `roomplot.users`.
- [ ] Run checks and verify no Student-specific access remains.

### Task 3: Subject handled card layout

**Files:**
- Modify: `professors-subjects.php`, `style/admin.css`
- Test: `tests/request-access-smoke.ps1`

- [ ] Add assertions that subject assignments remain checkboxes with code/title labels and a responsive card-grid class.
- [ ] Run checks to confirm the old layout fails the new class assertion.
- [ ] Render each subject as an accessible checkbox card; add compact responsive grid/selected-state styling.
- [ ] Run checks and verify professor edit still preselects all linked subjects and allows multiple selections.

### Final verification

- [ ] PHP-lint changed PHP files.
- [ ] Run PowerShell smoke checks.
- [ ] Verify common pages respond without PHP warnings and existing non-student demo logins remain intact.

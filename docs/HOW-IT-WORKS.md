# RoomPlot / Class Scheduler — How It Works

This is the practical guide to accounts, logins, Employee IDs, passwords, roles, audit, and backup.
Code lives in `RoomPlot/`; the database is MySQL `roomplot`.

---

## 1. Entry points

| Page | Who uses it |
|------|-------------|
| `index.php` | Sign in (Employee ID + password) |
| `requestaccess.php` | New user requests an account |
| `forgetpassword.php` | User requests a password reset |
| `dashboard.php` | Home after sign-in |
| `approval.php` | Admin approves/rejects access requests and issues credentials |
| `passwordresets.php` | Admin approves/rejects reset requests |
| `set-password.php` | Signed-in user changes password (forced on first sign-in) |

---

## 2. Roles and access levels

`users.role` is the job title; `users.access_level` decides what the person can do.

| Role | Access level | What they can see | Can edit? |
|------|--------------|-------------------|-----------|
| Administrator | `admin` | Everything | Yes |
| Dean | `editor` | Schedules for programs in their `school_code` | Yes |
| Program Chair | `editor` | Schedules for the program where `programs.chair = users.full_name` | Yes |
| Professor | `viewer` | Schedules where `room_schedules.professor` matches their name/email | No |
| Staff | `viewer` | Own scope | No |

Guards:

- `require_admin($pdo)` — admin-only pages (approvals, audit, backup, programs, professors, rooms, schedule approvals). Direct URL gives **403**.
- `require_editor($pdo)` — Room Plotting. Viewers get **403**.
- `schedule_scope($pdo)` — adds a SQL `WHERE` so each role only sees its own schedule rows.
- `visible_programs($pdo)` — limits the **Program dropdown** to programs the role may use:
  - Admin: all programs
  - Dean: programs in their school
  - Program Chair: their program (fallback: their school)
  - Professor/other: all (rows are still filtered by `schedule_scope`)

---

## 3. Account lifecycle

```
User fills requestaccess.php
        |
        v
access_requests row (status = pending)
        |
        v
Admin opens approval.php and clicks Approve
        |
        +--> generate_employee_id()      -> EMP-00NN
        +--> bin2hex(random_bytes(4))    -> temporary password
        +--> password_hash(temp, PASSWORD_DEFAULT)
        +--> users row inserted, must_change_password = 1
        +--> access_requests.status = approved
        |
        v
Admin gives the Employee ID + temporary password to the user
(no email/SMTP is sent)
        |
        v
User signs in at index.php with Employee ID + temp password
        |
        v
auth.php sees must_change_password = 1
and redirects every page to set-password.php
        |
        v
User sets a strong password -> must_change_password = 0
        |
        v
Normal use
```

---

## 4. Employee ID generation

Source: `includes/auth.php` → `generate_employee_id($pdo)`.

```php
$last = (int)$pdo->query(
    "SELECT COALESCE(MAX(CAST(SUBSTRING(employee_id, 5) AS UNSIGNED)), 0)
     FROM users WHERE employee_id LIKE 'EMP-%'"
)->fetchColumn();

return 'EMP-' . str_pad((string)($last + 1), 4, '0', STR_PAD_LEFT);
```

What it does:

1. Reads every `EMP-xxxx` ID.
2. Takes characters from position 5 onward (`EMP-0007` → `0007`) and casts to a number.
3. Finds the highest number.
4. Adds 1 and zero-pads to 4 digits.

Examples:

| Existing highest | Next issued |
|------------------|-------------|
| `EMP-0004` | `EMP-0005` |
| `EMP-0012` | `EMP-0013` |
| none | `EMP-0001` |

The column is `users.employee_id VARCHAR(20) NOT NULL UNIQUE`. IDs are issued only on approval, never reused unless the user row is deleted.

> Note: two approvals at the exact same moment could compute the same next ID; the UNIQUE index rejects the second insert. In practice approvals are one-at-a-time from the admin UI.

---

## 5. Passwords

### 5.1 Temporary password

Created in `approval.php` and `passwordresets.php`:

```php
$tempPassword = bin2hex(random_bytes(4));   // 8 lowercase hex characters
```

Example: `9f3a1c7e`. It is shown **once** to the admin in a flash message, and the admin gives it to the user. It is stored only as a hash.

### 5.2 Hashing

```php
password_hash($password, PASSWORD_DEFAULT);   // bcrypt
password_verify($password, $hash);            // login check
```

The database never stores plain passwords. The backup SQL does contain the hashes, so keep backups private.

### 5.3 Password policy

Source: `includes/auth.php` → `password_policy_error($password)`.
A new password must have:

- at least 8 characters
- at least one uppercase letter
- at least one lowercase letter
- at least one number
- at least one symbol

Temporary passwords do not need to satisfy this — the user is forced to replace them at first sign-in.

### 5.4 Forced password change

`users.must_change_password = 1` means "still on a temporary password".

The guard at the bottom of `includes/auth.php` runs on every signed-in page and redirects to `set-password.php` until the flag is cleared. `set-password.php` and `logout.php` are exempt.

On `set-password.php`:

- If `must_change_password = 1`, the current password is **not** asked for.
- The new password must pass the policy and differ from the old one.
- On success: hash saved, flag set to `0`, session ID regenerated, audit entry written.

---

## 6. Sign-in

Source: `index.php`.

1. User enters **Employee ID** + password.
2. `SELECT * FROM users WHERE employee_id = ?`.
3. `password_verify()` checks the hash.
4. On success:
   - `session_regenerate_id(true)`
   - `$_SESSION['user'] = email`
   - `$_SESSION['role'] = role`
   - `$_SESSION['employee_id'] = employee_id`
   - audit entry `login`
   - redirect to `set-password.php` if `must_change_password = 1`, otherwise `dashboard.php`
5. On failure: audit entry `login_failed`; generic message "Invalid Employee ID or password."

The login page shows "Sign up now" on a first visit and "Welcome back!" after the browser has seen the page once (`$_SESSION['login_seen']`).

> The "Remember me for 30 days" checkbox is currently display-only; it is not wired to session lifetime.

---

## 7. Forgot password / reset

Source: `forgetpassword.php`, `passwordresets.php`.

1. User enters their registered email.
2. If the account exists, a `password_reset_requests` row is created (`status = pending`). The page shows the same message whether or not the email exists, so accounts cannot be enumerated.
3. Admin opens **Password Resets** and clicks Approve.
4. System generates a new temporary password, hashes it, sets `must_change_password = 1`, marks the request approved, and shows the temp password once.
5. User signs in and is forced to set a new password.

Rejecting a request only marks it `rejected`.

---

## 8. Role scoping details

`schedule_scope($pdo)` (used by dashboard, calendar, reports, availability):

| Role | Filter |
|------|--------|
| Dean | `s.program IN (SELECT code FROM programs WHERE school_code = ?)` |
| Program Chair | `s.program = <program where programs.chair = full_name>` (fallback: school programs) |
| Professor | `s.professor = <matching professors.name or email>` |
| Administrator | no filter |

`visible_programs($pdo)` keeps the program **dropdowns** consistent with that scope (schedule calendar, schedule reports, room plotting).

### Dean school pages

Deans also get a **School** section in the sidebar with view-only, school-scoped pages:

- `programs-sections.php` — programs and sections in the dean's school, plus each program's chair name.
- `professors-subjects.php` — professors, their subject list, and a **Chair** badge next to anyone leading a program; the Subjects tab is limited to that school.

`require_admin_or_dean($pdo)` lets them in, and the pages reject every POST from a dean, so the data stays read-only. Admins still see and edit everything.

Program Chair mapping is by name: `programs.chair` must exactly equal `users.full_name`. If the name changes in either table, update both.

---

## 9. Audit log

Source: `includes/audit.php` → `audit_log($pdo, $action, $details, $target)`.
Admin page: `audit-log.php`. Failures to write the log never block the action.

Recorded: login success/failure, logout, password change, access approve/reject, password reset approve/reject, schedule approve/reject/reopen, section submit, room/program/section/professor/subject/class create-update-delete, and backup downloads.

Table `audit_logs`:

| Column | Meaning |
|--------|---------|
| `user_email`, `employee_id` | Who did it |
| `action` | e.g. `login`, `room_updated` |
| `target` | What was affected |
| `details` | Free-text context |
| `ip_address` | Request IP |
| `created_at` | Timestamp |

Filters on the page: search text, action, from/to date. Shows the latest 300 matching rows.

---

## 10. Backup and export

Admin page: `backup.php`.

- **Download SQL** — full restorable dump: `DROP TABLE` + `CREATE TABLE` + `INSERT`s, wrapped in `SET FOREIGN_KEY_CHECKS=0/1`.
- **Download Excel** — one SpreadsheetML workbook with one sheet per table (ZipArchive is not enabled in this PHP build).
- **Per-table CSV** — one CSV per table.

Every export writes an audit entry. The SQL file includes password hashes; store it privately.

There is no restore button — restore the SQL through phpMyAdmin or the MySQL CLI.

**Bulk class import** — Room Plotting has *Import schedules* (`.xlsx` or `.csv`) and a *Download template* link. Columns: Professor, Course, Room, Day, Start, End, Program, Year, Section. Rows are validated like the manual form (room/professor/section conflicts, 30-minute slots, 7:00 AM–8:00 PM) and imported as **pending**. The `.xlsx` reader uses `PharData`, so no ZipArchive is needed.

---

## 11. Database and migrations

- Canonical schema + seed: `database/roomplot.sql`.
- Connection: `database/db.php` (`localhost`, database `roomplot`, user `root`, empty password).
- `database/setup.php` rebuilds and **wipes** the database. Only use it for a fresh install.
- Additive migrations are safe to rerun:
  - `database/migrate-employee-id.php`
  - `database/migrate-audit-log.php`

Main tables: `users`, `schools`, `programs`, `sections`, `subjects`, `professors`, `professor_subjects`, `rooms`, `room_schedules`, `access_requests`, `password_reset_requests`, `audit_logs`.

---

## 12. Local demo logins

Local/demo data only. Change these before any real deployment.

| Employee ID | Email | Role | Demo password |
|-------------|-------|------|---------------|
| EMP-0001 | haroldcacho16@gmail.com | Administrator | `Harold013` |
| EMP-0002 | admin@ccsjdm.edu.ph | Administrator | `Admin@123` |
| EMP-0003 | dean@ccsjdm.edu.ph | Dean (SAS) | `Dean@1234` |
| EMP-0004 | chair@ccsjdm.edu.ph | Program Chair (BSIT) | `Chair@1234` |
| EMP-0005–0012 | professor accounts | Professor | `Prof@1234` |

---

## 13. Known gaps

- No email/SMTP. IDs and temporary passwords are handed over manually by the admin.
- "Remember me for 30 days" is not implemented.
- Temporary passwords are 8 hex characters (32 bits) — fine for a one-time password that must be changed, but not a long-term secret.
- No automatic/scheduled backups and no one-click restore.
- Audit rows can be deleted by anyone with direct database access; the log is not tamper-proof.

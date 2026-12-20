# Desktop Deployment — Installation Error Register & Resolution Procedures

Scope: the `desktop-app` (school install) and `superadmin-app` (owner control
centre) Electron packages, plus the bundled PHP 8 + PostgreSQL runtime they
ship with.

Each entry gives the **symptom a school sees**, the **root cause**, and the
**resolution** — both the *operator fix* (what to do on a machine that has
already failed) and the *product fix* (the change that stops it recurring).

> Status legend: ✅ fixed in code · 🛠 operator procedure · ⚠ needs signing/CI

---

## 1. App starts but every page says "Database connection failed"

**Symptom**
The window opens and loads the login page, but any DB-backed page errors with a
connection failure; `logs/php.log` shows `could not connect to server:
Connection refused` on `127.0.0.1:5432`.

**Root cause**
The bundled PostgreSQL cluster was not started, **or** it was started on a
different port than the `.env` records. The most common trigger on a *new
school machine* is that the machine already runs its own PostgreSQL on `5432`,
so the app's private cluster could not bind to that port.

**Resolution — operator (🛠)**
1. Open the school data folder:
   `%APPDATA%\School Management System\school\logs\`.
2. Read `postgres.log`. If it contains `could not bind` / `Address already in
   use`, delete `%APPDATA%\School Management System\school\.pg-port` and relaunch.
3. The app now re-selects a free port and rewrites `DB_PORT` in the school's
   `.env`. Relaunch and confirm `postgres.log` shows a successful start.

**Resolution — product (✅)**
- [main.js](../../desktop-app/main.js) now **never hard-codes 5432**:
  `resolvePgPort()` prefers a saved port, then the port recorded in an existing
  `.env`, then `5432` **only if it is confirmed free**, otherwise an ephemeral
  free port. The chosen port is persisted to `.pg-port` and mirrored into
  `.env`.
- If a foreign server already owns the port, the app **moves to a free port**
  (`startBundledPostgres`) instead of talking to a stranger's database with
  credentials it does not know.

---

## 2. "The bundled database did not start" (especially after "Run as administrator")

**Symptom**
`Startup failed — The bundled database did not start (no server on
127.0.0.1:<port>).`

**Root cause**
`postgres.exe` **refuses to run with administrator privileges**. If a technician
"Runs as administrator", the cluster silently exits.

**Resolution — operator (🛠)**
Close the app and reopen it **normally** (double-click the shortcut — do *not*
right-click → Run as administrator).

**Resolution — product (✅)**
`startBundledPostgres()` waits on the port after `pg_ctl start`; on timeout it
throws an explicit message naming the elevated-run cause and pointing at
`logs/postgres.log`, instead of leaving the user with an opaque DB error later.

---

## 3. "The bundled PHP engine is missing"

**Symptom**
`Startup failed — The bundled PHP engine is missing. Expected it at:
…\runtime\php\php.exe`.

**Root cause**
The installer was built **without** running `npm run fetch-runtime`, so
`desktop-app/runtime/php/` was empty and `extraResources` shipped nothing.

**Resolution — operator (🛠)**
Re-run the installer from a build that shipped the runtime. (An operator cannot
retro-fit the runtime onto an existing install.)

**Resolution — product (✅ + ⚠)**
- The app **only** uses its bundled PHP (no PATH/HKLM discovery), so behaviour is
  identical on every machine; when it is absent the error above is shown
  verbatim with the exact expected path.
- ⚠ **CI requirement:** the release pipeline must run `npm run fetch-runtime`
  before `npm run dist`, and the build must fail if `runtime/php/php.exe` is
  absent. (See roadmap, item R-1.)

---

## 4. Windows SmartScreen: "Windows protected your PC"

**Symptom**
On first launch Windows shows *Unknown publisher* / SmartScreen blocks the
installer.

**Root cause**
The installer and `School Management System.exe` are **unsigned**
(`signAndEditExecutable: false` in `package.json`).

**Resolution — operator (🛠)**
Click **More info → Run anyway**. Verify the download against the published
SHA-256 of the release asset.

**Resolution — product (⚠)**
Code-sign the executable and installer with an EV/OV Authenticode certificate
and timestamp it. This removes the warning entirely and is a prerequisite for
smooth school roll-outs. (See roadmap, item R-2.)

---

## 5. Fresh school launches into "setup" repeatedly / data does not persist

**Symptom**
The setup wizard runs, but after finishing, the app re-runs setup, or uploaded
files vanish.

**Root cause**
The school's writable copy and its "set-up complete" marker live under
`userData`. If the code-refresh step overwrote the school's own files
(including `config/install.lock`), the app would re-run the wizard.

**Resolution — product (✅)**
`syncSchoolCode()` copies the web app into the per-school folder **once per app
version** and **never overwrites** the school's data:
`node_modules, .git, .env, install.lock, backups, uploads, cache`. The app
version is recorded in `.app-version`, so a desktop update refreshes *code*
only and preserves the database and uploads.

---

## 6. Activation key rejected on a brand-new install

**Symptom**
The key generated in the SuperAdmin dashboard is rejected with *"This key is
not valid for this school"*.

**Root cause**
The key is cryptographically **bound to the school name** (Ed25519). If the
name typed into the setup wizard differs from the name used when the key was
generated, verification correctly fails.

**Resolution — operator (🛠)**
1. In SuperAdmin → **Schools**, confirm the exact `school_name`.
2. Either type the name character-for-character in the wizard, or regenerate the
   key from the same row (**License Keys** / Schools → *Regenerate key*).

**Resolution — product (✅)**
Offline Ed25519 validation (`sms/config/license.php`) reports *why* it failed
(name mismatch vs. expired vs. malformed) rather than a generic error.

---

## 7. SuperAdmin portal renders with no styling / no sidebar

**Symptom**
Every SuperAdmin page renders as unstyled HTML with no navigation.

**Root cause (found during this review)**
Two files were **corrupted to all-null bytes** — on disk *and* in git HEAD:
`superadmin/includes/header.php` (12,395 bytes, 0 non-zero) and
`superadmin/index.php` (28,141 bytes, 0 non-zero). Because the entire `<head>`,
CSS links, sidebar and topbar lived only in `header.php`, every page lost its
shell.

**Resolution — product (✅)**
Both files were **reconstructed** from intact references (`mainschool`/
`sms` layout, the `mono-theme.css` SuperAdmin override section, `icons.css`,
`theme.js`, and `config/session.php`). The closing markup in
`superadmin/includes/footer.php` was corrected to balance the three wrappers
opened by the new header. Verified with `php -l` and a runtime render probe.

**Prevention (⚠)**
Add a CI guard that fails the build when any tracked `*.php|*.js|*.css|*.json`
contains NUL bytes (see roadmap, item R-3).

---

## 8. SuperAdmin dashboard shows "Database connection failed" on a non-default port

**Root cause**
The SuperAdmin DB connection previously assumed `5432`.

**Resolution — product (✅)**
`superadmin/config/database.php` reads `SA_DB_PORT` (`getenv('SA_DB_PORT') ?:
'5432'`), so the control centre can point at a bundled cluster on any port.

---

## 9. Heartbeat / check-in fails on older SuperAdmin databases

**Root cause**
The `schools` table predated the `last_seen` / `app_version` columns, so the
heartbeat `UPDATE` failed.

**Resolution — product (✅)**
`superadmin/api/heartbeat.php` reacts to the failure by issuing idempotent
`ALTER TABLE schools ADD COLUMN IF NOT EXISTS last_seen / app_version`, and
`superadmin/setup_superadmin_database.php` creates them for new installs.

---

## 10. "Update feed configured but the school never updates"

**Root cause**
A school with **no internet** cannot reach GitHub Releases, and an install that
was never pointed at a feed keeps checking the default GitHub source.

**Resolution — product (✅)**
- The owner publishes an **update feed URL** in
  [remote_control.php](../../superadmin/remote_control.php); it is embedded in
  the **signed control manifest** and cached school-side.
- `main.js` (`applyFeedOverride`) points `electron-updater` at that feed when a
  control-plane `update-config.json` is present.
- Offline schools keep running the last installed version; the manifest is
  honoured the next time connectivity exists.

---

## Quick reference — log locations

| Log | Path |
| --- | --- |
| PHP server | `%APPDATA%\School Management System\school\logs\php.log` |
| PostgreSQL | `%APPDATA%\School Management System\school\logs\postgres.log` |
| Auto-update | `%APPDATA%\School Management System\school\logs\updates.log` |
| School `.env` | `%APPDATA%\School Management System\school\app\.env` |
| Chosen DB port | `%APPDATA%\School Management System\school\.pg-port` |

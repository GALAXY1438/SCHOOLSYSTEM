# Implementation Roadmap — Deployment Reliability, Control Plane, Licensing & Offline

This roadmap turns the review's findings into an ordered, verifiable plan. It
covers every administrative and offline feature the engagement asked for, and
its item IDs match the cross-references used in
[INSTALLATION_ERRORS_AND_FIXES.md](./INSTALLATION_ERRORS_AND_FIXES.md) and
[PWA_VS_DESKTOP_ANALYSIS.md](./PWA_VS_DESKTOP_ANALYSIS.md).

> Status legend: ✅ done in this review · 🔜 planned · ⚠ requires signing/CI/ops

Guiding decision (from the comparative analysis): the **Electron desktop
application is the primary deployment**; the PWA is an optional LAN client.
Effort is prioritised accordingly.

---

## Phase 0 — Stop the bleeding (already delivered)

| ID | Item | Status | Evidence |
| --- | --- | --- | --- |
| P0-1 | Reconstruct the two files corrupted to all-NUL bytes (`superadmin/includes/header.php`, `superadmin/index.php`) and rebalance the footer wrappers | ✅ | Install register §7; `php -l` + render probe passed |
| P0-2 | Dynamic, free-port PostgreSQL selection persisted to `.pg-port` and mirrored to `.env` | ✅ | `desktop-app/main.js` — `resolvePgPort` / `startBundledPostgres` |
| P0-3 | Bundled-only PHP discovery with an explicit, actionable error when absent | ✅ | `desktop-app/main.js` — `findPhp` |
| P0-4 | Preserve school data across code refreshes (`SCHOOL_DATA_SKIP`, `.app-version`) | ✅ | `desktop-app/main.js` — `syncSchoolCode` |
| P0-5 | Offline Ed25519 licence validation (public key ships; private key stays owner-side) | ✅ | `sms/config/license.php`, `sms/config/license_public_key.php` |
| P0-6 | Signed control manifest: publisher (`superadmin/api/control_manifest.php`) + school-side verifier/cache (`sms/config/control_manifest.php`) | ✅ | Offline revocation honoured via cached manifest |
| P0-7 | SuperAdmin remote-control plane (update feed, min version, revoke/restore) | ✅ | `superadmin/remote_control.php` |
| P0-8 | Heartbeat + `last_seen`/`app_version` with idempotent `ALTER TABLE ... IF NOT EXISTS` | ✅ | `superadmin/api/heartbeat.php`, `setup_superadmin_database.php` |

---

## Phase 1 — Make every new-school install succeed (release-blocking)

| ID | Item | Status | Detail / acceptance criteria |
| --- | --- | --- | --- |
| R-1 | **Runtime is fetched and verified in CI** | 🔜 ⚠ | `npm run fetch-runtime` runs in the release pipeline before `npm run dist`; the build **fails** if `desktop-app/runtime/php/php.exe` (and `pgsql/bin/pg_ctl.exe`) are absent. Prevents Install register §3. |
| R-2 | **Authenticode code-signing** of exe + installer | 🔜 ⚠ | EV/OV certificate, timestamped. Removes SmartScreen (§4). Blocks public rollout until done. |
| R-3 | **NUL-byte / corruption CI guard** | 🔜 | Build fails if any tracked `*.php|*.js|*.css|*.json` contains NUL bytes. Prevents §7 recurrence. |
| R-4 | **Installer smoke test on a clean VM** | 🔜 | Automated: install → first-run wizard → login → create a student → restart. Student persists. Run per release. |
| R-5 | **Elevated-run guidance surfaced in-app** | ✅/🔜 | `main.js` already throws the "did not start / don't run as administrator" message (§2); add the same caveat to the installer UI. |
| R-6 | **Licence error clarity** | ✅ | `sms/config/license.php` returns name-mismatch / expired / malformed reasons (§6). |
| R-7 | **SuperAdmin DB port configurable** | ✅ | `SA_DB_PORT` (§8). |

**Exit criteria for Phase 1:** a fresh Windows VM installs from the released
`.exe`, completes setup with an issued key, survives a reboot, and reports its
version via heartbeat — with no SmartScreen warning.

---

## Phase 2 — Centralised SuperAdmin control (owner operations)

| ID | Item | Status | Detail / acceptance criteria |
| --- | --- | --- | --- |
| C-1 | **User / school deactivation** | ✅ | `remote_control.php` toggles `schools.is_active`; honoured offline because it is embedded in the signed manifest. |
| C-2 | **Licence management** | ✅/🔜 | Issue/regenerate keys bound to `school_name` with expiry + module list (existing). Add: bulk re-issue for legacy v1 keys. |
| C-3 | **Push-based update distribution** | ✅ | Owner publishes `update_feed_url` + `min_app_version`; embedded in manifest; `main.js` `applyFeedOverride` points `electron-updater` at it. |
| C-4 | **Fleet status view** | ✅/🔜 | Shows each school's reported version + `last_seen`. Add: "outdated" badge when `app_version < min_app_version`. |
| C-5 | **Remote actions over the control API** | 🔜 | Optional authenticated endpoints for enqueue-update / force-revoke with an audit trail in `activity_logs`. |
| C-6 | **Audit trail completeness** | ✅ | `logSuperAdminActivity()` on remote-control changes and toggles. |

---

## Phase 3 — Offline operation (the core requirement)

Two tracks, per the agreeed approach: **Track A** hardens the desktop's
already-offline bundled stack; **Track B** adds offline resilience to the PWA as
a LAN client (not as the primary offline solution).

### Track A — Desktop bundled-server offline hardening

| ID | Item | Status | Detail / acceptance criteria |
| --- | --- | --- | --- |
| O-1 | **Fully local stack** | ✅ | PHP + PostgreSQL + app all run on `127.0.0.1`; no internet required for daily use. |
| O-2 | **Offline revocation / licence** | ✅ | Signature-verified manifest cache; app works with stale-but-valid cache and with no cache at all. |
| O-3 | **Graceful reconnection** | ✅/🔜 | Control channel + heartbeat are best-effort and never block startup (`setTimeout` background calls). Add: retry-with-backoff and a visible "last synced" indicator. |
| O-4 | **Local data persistence guarantees** | ✅/🔜 | PostgreSQL cluster under `userData`; data preserved across updates. Add: automatic pre-update DB backup. |
| O-5 | **Offline diagnostics page** | 🔜 | In-app page showing DB port, PHP port, log paths, last heartbeat, manifest age (surfaces the install register's log table). |

### Track B — PWA offline-first foundation (LAN client, optional)

| ID | Item | Status | Detail / acceptance criteria |
| --- | --- | --- | --- |
| O-6 | **Honest offline UX** | ✅ | `offline.html` + SW fallback already prevent blank screens. |
| O-7 | **Client-side read cache (IndexedDB)** | 🔜 | Cache last-viewed non-sensitive views (e.g. timetable, announcements) for read-only offline display. No auth/session data cached. |
| O-8 | **Queued writes + background sync** | 🔜 | Queue safe, idempotent actions when the LAN server is unreachable; flush on reconnect. Explicitly **out of scope**: fees/payments/attendance writes (conflict risk). |
| O-9 | **Reconnection handling** | 🔜 | `online`/`offline` events surface a non-blocking banner and retry the queue. |
| O-10 | **SW/manifest drift protection** | 🔜 | CI check that the 4 service workers and 4 manifests stay in sync with shipped `CACHE_VERSION`. |

---

## Phase 4 — Licensing & activation hardening

| ID | Item | Status | Detail / acceptance criteria |
| --- | --- | --- | --- |
| L-1 | **Ed25519 migration (done)** | ✅ | Asymmetric keys replace the shared HMAC secret; `SMS_LICENSE_ALLOW_LEGACY_HMAC` defaults to `false`. |
| L-2 | **Legacy v1 key re-issue path** | 🔜 | One-time tooling in SuperAdmin to re-issue outstanding v1 keys as Ed25519, then retire the legacy branch. |
| L-3 | **Public-key rotation procedure** | 🔜 | Documented, versioned key rotation (ship old+new public keys during a transition window). |
| L-4 | **Licence verification matrix** | 🔜 | Tests covering: valid, name-mismatch, expired, malformed, wrong-key, sodium-extension-absent — across offline and networked installs. |
| L-5 | **Activation across environments** | ✅ | Offline Ed25519 first, SuperAdmin API only as a fallback (`validateActivationKey`). |

---

## Phase 5 — Maintainability & long-term

| ID | Item | Status | Detail |
| --- | --- | --- | --- |
| M-1 | **Single build pipeline** | 🔜 | One script builds both `desktop-app` and `superadmin-app`, running R-1/R-3 first. |
| M-2 | **Runtime upgrade runbook** | 🔜 | Steps to bump Electron / PHP / PostgreSQL with a coordinated rebuild + smoke test (R-4). |
| M-3 | **Docs kept in-tree** | ✅ | This roadmap + install register + PWA/desktop analysis live under `docs/`. |
| M-4 | **Backup/restore documentation** | 🔜 | Operator guide for the bundled PostgreSQL cluster (pg_dump/restore) and upload folders. |

---

## Sequencing & dependencies

```
Phase 0 (done)
   │
   ├─▶ Phase 1 (R-1 → R-2 → R-4)      ← release-blocking for public rollout
   │        │
   │        └─▶ Phase 2 (C-4, C-5)    ← fleet visibility & remote actions
   │
   ├─▶ Phase 3 Track A (O-3, O-4, O-5)← offline reliability, no hard deps
   │
   └─▶ Phase 4 (L-2, L-3, L-4)        ← can proceed in parallel
              │
              └─▶ Phase 5 (M-1, M-2, M-4)
   Phase 3 Track B (O-7…O-10)         ← optional; after Track A and Phase 1
```

- **R-1 and R-2 gate public rollout.** Without them, §3 (missing runtime) and §4
  (SmartScreen) remain live failure modes for every new school.
- **R-3 protects the tree** and should land with R-1 in the same pipeline change.
- **O-5 depends on O-1/O-2** (it reports their state) and is cheap — good
  early win for support.
- **Track B (PWA) is intentionally last** and optional; the desktop app already
  satisfies the offline requirement, so Track B is enhancement, not a dependency.

---

## Definition of done (engagement)

1. Every entry in `INSTALLATION_ERRORS_AND_FIXES.md` is either ✅ closed or
   ⚠ tracked here with an owning item.
2. A signed installer builds reproducibly in CI with the runtime verified present
   (R-1, R-2, R-3, R-4).
3. The SuperAdmin control centre can deactivate a school and publish an update
   feed, both honoured by an offline school via the signed manifest
   (C-1, C-3, O-2).
4. A school with **no internet** installs, activates (offline key), and runs the
   full system locally (O-1, L-1, L-5).
5. The PWA remains a clearly-bounded LAN client with honest offline messaging
   (O-6), with IndexedDB/sync as an optional follow-on (O-7…O-9).

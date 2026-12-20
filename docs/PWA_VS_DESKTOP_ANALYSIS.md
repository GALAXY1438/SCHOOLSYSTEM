# PWA vs. Desktop Application — Comparative Analysis & Deployment Recommendation

Scope: comparing the two candidate ways to deliver the School Management System to
a **new school** — (A) the existing **Electron desktop application**
(`desktop-app/` + `superadmin-app/`) and (B) the existing **PWA** shipped inside
the PHP web app (`sms/service-worker*.js`, `sms/manifest*.json`, `sms/offline.html`).

Both are assessed against the criteria the review was asked to cover: security
architecture, feature parity, update deployment, offline functionality,
installation complexity, and long-term maintainability. The recommendation and
its technical justification follow the matrix.

> Grounding note: this analysis reflects the **actual state of the code** at the
> time of writing, not an aspirational one. Where a capability does not yet
> exist, it is marked as such and carried into the roadmap.

---

## 1. What each option actually is

### Option A — Desktop (Electron)

The installer (`School Management System Setup <ver>.exe`, NSIS, `perMachine`)
ships:

- an **Electron 32.2.0** shell (`desktop-app/main.js`);
- a **bundled PHP 8** engine under `resources/runtime/php/`;
- a **bundled PostgreSQL** engine under `resources/runtime/pgsql/`;
- a copy of the PHP web app (`../sms`) under `resources/app/`.

On first run `main.js` copies the app into a **per-school, per-machine writable
folder** (`%APPDATA%\School Management System\school\app`), initialises a private
PostgreSQL cluster, starts PHP on a **dynamically chosen local port**, and opens
the window against `http://127.0.0.1:<port>`. Each school is fully self-contained
and binds only to `127.0.0.1`.

### Option B — PWA

Service workers + web app manifest make the PHP app installable to a device's
home screen and add offline *shell* caching. The manifest set is
`sms/manifest.json` (admin), `manifest-teacher.json`, `manifest-parent.json`,
each backed by a matching `service-worker*.js`.

**Critical distinction:** the PWA is a *client* of a PHP+PostgreSQL backend. Its
service worker caches HTML/CSS/JS/images and falls back to `offline.html` for
navigations, but **all business data lives in PostgreSQL behind PHP**. The
current worker explicitly refuses to cache PHP responses
(`service-worker.js` — PHP/POST requests always hit the network). Therefore the
PWA cannot display or mutate real data unless a reachable PHP server exists.

---

## 2. Criteria matrix

| Criterion | A — Desktop (Electron) | B — PWA |
| --- | --- | --- |
| **Security architecture** | Bundled PHP/PostgreSQL isolated to `127.0.0.1`; `contextIsolation:true`, `nodeIntegration:false`; Ed25519 **asymmetric** licence (public key ships, private key stays owner-side); signed control manifest verified offline. Weakness: installer unsigned → SmartScreen. | Server-side auth identical to web app; browser sandbox. Weakness: requires the school to expose a PHP+PostgreSQL host to client devices (LAN/HTTP); no per-install isolation; TLS/session hardening is the school's responsibility. |
| **Feature parity** | 100% — runs the exact PHP app unmodified, with local DB, file uploads, printing, SMS/email helpers. | 100% *functionality* but only while a backend is reachable; client-only device has no DB, no file store, no background jobs. |
| **Update deployment** | `electron-updater` 6.3.9 against GitHub Releases, **overridable** by a control-plane feed (`applyFeedOverride`); background check on every launch; code refreshed per-version while school data is preserved by `syncSchoolCode()`/`SCHOOL_DATA_SKIP`. | Standard SW cache invalidation (`CACHE_VERSION`) on next online visit; **server code** is still updated by whatever mechanism the school uses to deploy PHP — the PWA does not solve backend updates or DB migrations. |
| **Offline functionality** | **Genuine full offline**: PHP + PostgreSQL + app all run locally; zero internet needed for day-to-day use. Revocation/licence honoured offline via the cached, signature-verified control manifest. | **Shell-only offline**: cached UI + `offline.html`. No IndexedDB, no background sync → no data reads/writes, no queued actions. Not usable for real work offline. |
| **Installation complexity** | One unsigned NSIS installer per machine; needs **no** PHP/PostgreSQL pre-installed; needs no admin rights for the DB (and must *not* run elevated). Risk: installer must ship the runtime (see INSTALLATION_ERRORS §3). | Needs a school-hosted PHP+PostgreSQL server; each client "installs" via browser Add-to-Home-Screen (near-zero). Does not reduce the *backend* deployment burden. |
| **Long-term maintainability** | Single codebase (the PHP app) reused verbatim; one build pipeline; updater handles device rollout. Cost: Electron + bundled runtimes must be rebuilt when PHP/PostgreSQL are bumped. | Same PHP backend reused; front-end stays pure web. Cost: **4 service workers + 4 manifests** to keep in sync; offline story would require an IndexedDB/sync layer that duplicates server logic. |

---

## 3. The decisive constraint: "no internet" means no *server*, not just no *assets*

The requirement is that "the entire system operates fully and reliably for
schools with no internet connectivity." Interpreting that correctly is what
settles the choice:

- If the school still has a **local server on its LAN**, a PWA client can reach
  it — but then the school is really running the backend anyway, and the PWA adds
  nothing over a plain browser.
- If the school has **no server at all** — which is the realistic "no internet,
  no IT department" case — a PWA has *nothing to talk to*. Only Option A supplies
  the database and PHP runtime on the same machine, which is exactly why the
  desktop app bundles them.

Only the desktop build makes each machine self-sufficient. The PWA's offline
support, as implemented, is a degraded-mode banner, not an operating mode.

---

## 4. Recommendation

**Adopt the Desktop (Electron) application as the primary, supported deployment
for school installs, and repurpose the PWA as an optional on-campus *client* for
staff/parent devices that connect to the school's own local server over the LAN.**

This is a *hybrid*, not a rejection of the PWA:

1. **Desktop = the school's server + daily-use app.** It is the only option that
   satisfies "fully offline." All effort on reliability (installation fixes,
   licensing, revocation, updates) targets it.
2. **PWA = a convenience client.** On a school that runs the desktop app, its PHP
   server can be reached from phones/tablets on the same network for parent and
   teacher portals — the PWA manifests already exist for exactly these two roles
   plus admin. Here the PWA's shell caching genuinely helps (spotty Wi-Fi), and
   no data-sync layer is needed because the server is local.
3. **Do not** position the PWA as the offline solution or as the primary
   deployment. Doing so would require re-implementing the entire data layer
   (IndexedDB + background sync + conflict resolution) on the client and still
   would not give parents/teachers a working app on a device that has never been
   online.

### Technical justification

- **Offline data is the hard requirement, and only A meets it.** The PHP app's
  logic, sessions, uploads, printing and SMS/email helpers all assume a
  server-side PostgreSQL. A bundles that server; B does not.
- **The security model is stronger in A.** Ed25519 keys are already asymmetric —
  schools hold only the public key and cannot mint licences — and per-install
  `127.0.0.1` isolation means one school's compromise does not reach another. B
  would require every school to run and secure a network-exposed backend.
- **Update distribution is already solved in A** via `electron-updater` with a
  control-plane feed override and per-version code refresh that preserves data.
  B offers no backend-update story at all.
- **Maintenance cost is lower for A.** One codebase, one pipeline. B multiplies
  the front-end surface (4 SWs / 4 manifests) for a capability (offline) it still
  cannot deliver without a backend.
- **Installation is simpler for A on the target machines.** A single installer
  needs nothing pre-installed; B pushes the PHP+PostgreSQL deployment burden onto
  a school that has explicitly told us it has no connectivity or IT staff.

### Costs of the recommendation (stated honestly)

- The desktop installer must be **code-signed** and must **always ship the
  runtime** (roadmap R-1, R-2) — otherwise SmartScreen and the missing-PHP error
  (§3 of the install register) recur.
- Electron/PHP/PostgreSQL version bumps require a coordinated rebuild (roadmap
  R-1).
- The PWA, as a secondary client, must be kept honest about its limits: clearly
  present `offline.html` messaging and never imply full offline capability.
  Optional client-side caching (roadmap O-4) is a *nice-to-have* here, not a
  substitute for A.

### Decision summary

| Question | Answer |
| --- | --- |
| Primary deployment for new schools | **Desktop (Electron), signed installer, runtime bundled** |
| Role of the PWA | **Optional LAN client** for parent/teacher/admin portals on a school that runs the desktop app |
| Is the PWA a viable offline solution today? | **No** — shell caching only; no data persistence or sync |
| Where to invest engineering effort | Desktop reliability + control plane + offline hardening (roadmap) |

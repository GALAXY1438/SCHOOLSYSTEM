'use strict';

/**
 * School Suite — All-in-one desktop launcher.
 *
 * A single window that offers both halves of the system from one install:
 *
 *   • School Management System  — the day-to-day school application.
 *   • SuperAdmin Control Center — the owner's licensing / control portal.
 *
 * The launcher is fully self-contained: it bundles PHP and PostgreSQL, creates
 * one private local database cluster, and serves both web applications from it.
 * Everything binds to 127.0.0.1, so it works with no internet connection.
 */

const { app, BrowserWindow, dialog, shell, Menu } = require('electron');
const { autoUpdater } = require('electron-updater');
const { spawn } = require('child_process');
const path = require('path');
const fs = require('fs');
const http = require('http');
const net = require('net');

const PACKAGED = app.isPackaged;

const WINDOW_ICON = path.join(__dirname, 'build', 'Dsms.ico');

// ── Source of the two web applications --------------------------------------
// Packaged install: copied into the user's writable suite folder at first run.
// Development:     served straight from the repo's `sms/` and `superadmin/`.
const BUNDLED_SMS = PACKAGED
    ? path.join(process.resourcesPath, 'app', 'sms')
    : path.resolve(__dirname, '..', 'sms');
const BUNDLED_SA = PACKAGED
    ? path.join(process.resourcesPath, 'app', 'superadmin')
    : path.resolve(__dirname, '..', 'superadmin');

// ── Bundled runtimes (php/, pgsql/) -----------------------------------------
// Prefer the suite's own runtime; in development fall back to the desktop app's
// runtime folder, which is populated by its fetch-runtime script.
const BUNDLED_RUNTIME = PACKAGED
    ? path.join(process.resourcesPath, 'runtime')
    : (fs.existsSync(path.join(__dirname, 'runtime', 'php', 'php.exe'))
        ? path.join(__dirname, 'runtime')
        : path.resolve(__dirname, '..', 'desktop-app', 'runtime'));

// ── Writable area -----------------------------------------------------------
const SUITE_ROOT = path.join(app.getPath('userData'), 'suite');
const LOG_DIR = path.join(SUITE_ROOT, 'logs');
const SCHOOL_WEB = PACKAGED ? path.join(SUITE_ROOT, 'apps', 'sms') : BUNDLED_SMS;
const SA_WEB = PACKAGED ? path.join(SUITE_ROOT, 'apps', 'superadmin') : BUNDLED_SA;

// One private PostgreSQL cluster shared by both applications.
const PG_DATA = path.join(SUITE_ROOT, 'pgdata');
const PG_PORT_FILE = path.join(SUITE_ROOT, '.pg-port');
let PG_PORT = 5432;

const SA_DB_MARKER = path.join(SUITE_ROOT, '.sa-db-ready');

let schoolProc = null;
let saProc = null;
let pgStarted = false;
let mainWindow = null;
let childWindows = [];

// ── Small helpers ------------------------------------------------------------

function copyDir(src, dest, skip = []) {
    fs.mkdirSync(dest, { recursive: true });
    for (const entry of fs.readdirSync(src, { withFileTypes: true })) {
        if (skip.includes(entry.name)) continue;
        const s = path.join(src, entry.name);
        const d = path.join(dest, entry.name);
        if (entry.isDirectory()) copyDir(s, d, skip);
        else fs.copyFileSync(s, d);
    }
}

// Never overwrite a school's live data when refreshing its local copy.
const SCHOOL_DATA_SKIP = ['node_modules', '.git', '.env', 'install.lock', 'backups', 'uploads', 'cache'];

function ensureRootFolders() {
    fs.mkdirSync(SUITE_ROOT, { recursive: true });
    fs.mkdirSync(LOG_DIR, { recursive: true });
    if (!PACKAGED) return;
    if (!fs.existsSync(SCHOOL_WEB)) {
        copyDir(BUNDLED_SMS, SCHOOL_WEB, SCHOOL_DATA_SKIP);
    }
    if (!fs.existsSync(SA_WEB)) {
        copyDir(BUNDLED_SA, SA_WEB, ['node_modules', '.git']);
    }
}

function findPhp() {
    const candidates = [
        path.join(BUNDLED_RUNTIME, 'php', 'php.exe'),
        path.join(BUNDLED_RUNTIME, 'php', 'php')
    ];
    for (const c of candidates) {
        if (fs.existsSync(c)) return c;
    }
    return null;
}

function findPgBin(name) {
    const candidates = [
        path.join(BUNDLED_RUNTIME, 'pgsql', 'bin', `${name}.exe`),
        path.join(BUNDLED_RUNTIME, 'pgsql', 'bin', name)
    ];
    for (const c of candidates) {
        if (fs.existsSync(c)) return c;
    }
    return null;
}

function getFreePort() {
    return new Promise((resolve, reject) => {
        const srv = net.createServer();
        srv.unref();
        srv.on('error', reject);
        srv.listen(0, '127.0.0.1', () => {
            const port = srv.address().port;
            srv.close(() => resolve(port));
        });
    });
}

function isPortOpen(port) {
    return new Promise((resolve) => {
        const sock = net.connect({ host: '127.0.0.1', port });
        const done = (open) => { sock.destroy(); resolve(open); };
        sock.on('connect', () => done(true));
        sock.on('error', () => done(false));
        sock.setTimeout(1500, () => done(false));
    });
}

function waitForPort(port, timeoutMs = 20000) {
    const deadline = Date.now() + timeoutMs;
    return new Promise((resolve, reject) => {
        const tick = async () => {
            if (await isPortOpen(port)) return resolve(true);
            if (Date.now() > deadline) return reject(new Error(`no server on 127.0.0.1:${port}`));
            setTimeout(tick, 500);
        };
        tick();
    });
}

function runTool(exe, args, quiet = false) {
    return new Promise((resolve, reject) => {
        const proc = spawn(exe, args, {
            windowsHide: true,
            stdio: quiet ? 'ignore' : ['ignore', 'pipe', 'pipe']
        });
        let err = '';
        if (!quiet && proc.stderr) {
            proc.stderr.on('data', (d) => { err += d.toString(); });
        }
        proc.on('error', reject);
        proc.on('close', (code) => {
            if (code === 0) resolve();
            else reject(new Error(`${path.basename(exe)} failed (${code}): ${err.trim()}`));
        });
    });
}

function runPhp(php, cwd, args) {
    return new Promise((resolve, reject) => {
        const proc = spawn(php, args, {
            cwd,
            windowsHide: true,
            env: { ...process.env, SA_DB_PORT: String(PG_PORT), DB_PORT: String(PG_PORT) },
            stdio: ['ignore', 'pipe', 'pipe']
        });
        let out = '';
        proc.stdout.on('data', (d) => { out += d.toString(); });
        proc.stderr.on('data', (d) => { out += d.toString(); });
        proc.on('error', reject);
        proc.on('close', () => resolve(out));
    });
}

// ── PostgreSQL lifecycle -----------------------------------------------------

async function resolvePgPort() {
    try {
        const saved = parseInt(fs.readFileSync(PG_PORT_FILE, 'utf8').trim(), 10);
        if (Number.isInteger(saved) && saved > 0 && saved < 65536) return saved;
    } catch (_) { /* not chosen yet */ }
    if (!(await isPortOpen(5432))) return 5432;
    return getFreePort();
}

async function ensureEnvFile() {
    if (!PACKAGED) return;
    const envPath = path.join(SCHOOL_WEB, '.env');
    if (fs.existsSync(envPath)) return;
    const lines = [
        '# School Suite - local desktop configuration',
        'APP_NAME="School Management System"',
        'APP_ENV=production',
        'APP_DEBUG=false',
        'SCHOOL_NAME="Your School Name"',
        '',
        '# Database (shared private PostgreSQL for this machine)',
        'DB_DRIVER=pgsql',
        'DB_HOST=127.0.0.1',
        'DB_PORT=' + PG_PORT,
        'DB_USER=admin',
        'DB_PASS=admin',
        'DB_NAME=sms1',
        '',
        'ACADEMIC_YEAR=' + new Date().getFullYear(),
        'CURRENT_TERM=1',
        ''
    ];
    fs.writeFileSync(envPath, lines.join('\r\n'), 'utf8');
}

async function startBundledPostgres() {
    const initdb = findPgBin('initdb');
    const pgCtl = findPgBin('pg_ctl');
    if (!initdb || !pgCtl) return;              // no bundled engine — use whatever is installed

    PG_PORT = await resolvePgPort();
    try { fs.writeFileSync(PG_PORT_FILE, String(PG_PORT), 'utf8'); } catch (_) { /* ignore */ }

    const initialized = fs.existsSync(path.join(PG_DATA, 'PG_VERSION'));
    if (await isPortOpen(PG_PORT)) {
        if (initialized) { pgStarted = true; return; }
        PG_PORT = await getFreePort();
        try { fs.writeFileSync(PG_PORT_FILE, String(PG_PORT), 'utf8'); } catch (_) { /* ignore */ }
    }

    fs.mkdirSync(SUITE_ROOT, { recursive: true });
    const logFile = path.join(LOG_DIR, 'postgres.log');

    if (!initialized) {
        fs.mkdirSync(PG_DATA, { recursive: true });
        await runTool(initdb, ['-D', PG_DATA, '-U', 'admin', '-A', 'trust', '-E', 'UTF8', '--no-locale']);
    }

    await runTool(pgCtl, [
        '-D', PG_DATA,
        '-l', logFile,
        '-o', `-p ${PG_PORT} -h 127.0.0.1`,
        '-w', 'start'
    ], true);

    try {
        await waitForPort(PG_PORT);
    } catch (e) {
        throw new Error(
            `The bundled database did not start (${e.message}).\n\n` +
            'If you opened the app with "Run as administrator", close it and open it ' +
            'normally — the local database will not run elevated.\n\n' +
            `Logs: ${logFile}`
        );
    }
    pgStarted = true;
}

function stopBundledPostgres() {
    if (!pgStarted) return;
    pgStarted = false;
    const pgCtl = findPgBin('pg_ctl');
    if (!pgCtl) return;
    try {
        spawn(pgCtl, ['-D', PG_DATA, '-m', 'fast', 'stop'], { windowsHide: true, stdio: 'ignore' });
    } catch (_) { /* ignore */ }
}

// Create the control-plane database (superadminapi) once, so both halves work.
async function ensureControlDatabase(php) {
    if (fs.existsSync(SA_DB_MARKER)) return;
    const script = path.join(SA_WEB, 'setup_superadmin_database.php');
    if (!fs.existsSync(script)) return;
    const out = await runPhp(php, SA_WEB, [script]);
    if (!/setup complete/i.test(out)) {
        const detail = out.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 500);
        throw new Error('The control-plane database could not be created.\n\n' + detail);
    }
    try { fs.writeFileSync(SA_DB_MARKER, new Date().toISOString()); } catch (_) { /* ignore */ }
}

// ── PHP server lifecycle -----------------------------------------------------

function waitForServer(port, timeoutMs = 30000) {
    const deadline = Date.now() + timeoutMs;
    return new Promise((resolve, reject) => {
        const tryOnce = () => {
            const req = http.get(
                { host: '127.0.0.1', port, path: '/', timeout: 1500 },
                (res) => { res.resume(); resolve(true); }
            );
            req.on('error', () => {
                if (Date.now() > deadline) return reject(new Error('PHP server did not start in time'));
                setTimeout(tryOnce, 300);
            });
            req.on('timeout', () => { req.destroy(); });
        };
        tryOnce();
    });
}

function spawnPhpServer(php, webRoot, logName, useRouter) {
    return new Promise(async (resolve, reject) => {
        try {
            const port = await getFreePort();
            const logFile = path.join(LOG_DIR, logName);
            const out = fs.openSync(logFile, 'a');
            const args = ['-d', 'variables_order=EGPCS', '-S', `127.0.0.1:${port}`, '-t', webRoot];
            if (useRouter) {
                const router = path.join(webRoot, 'router.php');
                if (fs.existsSync(router)) args.push(router);
            }
            const proc = spawn(php, args, {
                cwd: webRoot,
                stdio: ['ignore', out, out],
                windowsHide: true,
                env: { ...process.env, SA_DB_PORT: String(PG_PORT), DB_PORT: String(PG_PORT) }
            });
            proc.on('error', reject);
            await waitForServer(port);
            resolve({ proc, port });
        } catch (e) {
            reject(e);
        }
    });
}

function stopPhpServers() {
    for (const p of [schoolProc, saProc]) {
        if (p && !p.killed) {
            try { p.kill(); } catch (_) { /* ignore */ }
        }
    }
    schoolProc = null;
    saProc = null;
}

// ── Launcher window ----------------------------------------------------------

function buildLauncherHtml(schoolUrl, saUrl) {
    return `<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta http-equiv="Content-Security-Policy" content="default-src 'none'; style-src 'unsafe-inline'; img-src data:;">
<title>School Suite</title>
<style>
  :root { color-scheme: light; }
  * { box-sizing: border-box; }
  body {
    margin: 0; min-height: 100vh;
    font-family: "Segoe UI", Roboto, Arial, sans-serif;
    background: linear-gradient(135deg, #1e3a8a 0%, #2563eb 55%, #38bdf8 100%);
    display: flex; align-items: center; justify-content: center; padding: 40px;
  }
  .wrap { width: 100%; max-width: 960px; color: #fff; text-align: center; }
  h1 { font-size: 40px; margin: 0 0 6px; letter-spacing: .5px; }
  p.sub { margin: 0 0 36px; opacity: .9; font-size: 16px; }
  .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 26px; }
  a.tile {
    display: block; text-decoration: none; color: #0f172a;
    background: #fff; border-radius: 16px; padding: 34px 26px;
    box-shadow: 0 18px 40px rgba(0,0,0,.28);
    transition: transform .15s ease, box-shadow .15s ease;
  }
  a.tile:hover { transform: translateY(-4px); box-shadow: 0 24px 50px rgba(0,0,0,.34); }
  .ico { font-size: 46px; line-height: 1; margin-bottom: 14px; }
  .tile h2 { margin: 0 0 8px; font-size: 22px; }
  .tile span { display: block; font-size: 14px; color: #475569; line-height: 1.5; }
  .foot { margin-top: 34px; font-size: 13px; opacity: .85; word-break: break-all; }
  @media (max-width: 720px) { .grid { grid-template-columns: 1fr; } }
</style>
</head>
<body>
  <div class="wrap">
    <h1>School Suite</h1>
    <p class="sub">Choose the application you want to open. Both run locally on this computer.</p>
    <div class="grid">
      <a class="tile" href="${schoolUrl}" target="_blank" rel="noopener">
        <div class="ico">🏫</div>
        <h2>School Management System</h2>
        <span>Students, staff, fees, exams, attendance and reporting for a school.</span>
      </a>
      <a class="tile" href="${saUrl}" target="_blank" rel="noopener">
        <div class="ico">🛡️</div>
        <h2>SuperAdmin Control Center</h2>
        <span>Owner portal: issue licence keys and manage school subscriptions.</span>
      </a>
    </div>
    <div class="foot">Local database port ${PG_PORT} &nbsp;•&nbsp; v${app.getVersion()}</div>
  </div>
</body>
</html>`;
}

// Opens one of the local applications in its own window inside the suite.
function openAppWindow(url) {
    const win = new BrowserWindow({
        width: 1360,
        height: 880,
        minWidth: 1024,
        minHeight: 700,
        backgroundColor: '#f5f5f5',
        show: false,
        autoHideMenuBar: true,
        icon: fs.existsSync(WINDOW_ICON) ? WINDOW_ICON : undefined,
        webPreferences: {
            preload: path.join(__dirname, 'preload.js'),
            contextIsolation: true,
            nodeIntegration: false
        }
    });
    childWindows.push(win);
    win.on('closed', () => { childWindows = childWindows.filter((w) => w !== win); });

    // Links inside an application that point away from the local server open in
    // the system browser; anything on 127.0.0.1 opens in a further suite window.
    win.webContents.setWindowOpenHandler(({ url }) => {
        if (/^https?:\/\/127\.0\.0\.1:/i.test(url)) {
            openAppWindow(url);
        } else {
            shell.openExternal(url);
        }
        return { action: 'deny' };
    });

    win.loadURL(url);
    win.once('ready-to-show', () => win.show());
    return win;
}

function createLauncherWindow(schoolUrl, saUrl) {
    mainWindow = new BrowserWindow({
        width: 1040,
        height: 720,
        minWidth: 720,
        minHeight: 560,
        backgroundColor: '#1e3a8a',
        show: false,
        autoHideMenuBar: true,
        icon: fs.existsSync(WINDOW_ICON) ? WINDOW_ICON : undefined,
        webPreferences: {
            preload: path.join(__dirname, 'preload.js'),
            contextIsolation: true,
            nodeIntegration: false
        }
    });

    mainWindow.webContents.setWindowOpenHandler(({ url }) => {
        if (/^https?:\/\/127\.0\.0\.1:/i.test(url)) {
            openAppWindow(url);
        } else {
            shell.openExternal(url);
        }
        return { action: 'deny' };
    });

    const file = path.join(SUITE_ROOT, 'launcher.html');
    fs.mkdirSync(SUITE_ROOT, { recursive: true });
    fs.writeFileSync(file, buildLauncherHtml(schoolUrl, saUrl), 'utf8');
    mainWindow.loadFile(file);
    mainWindow.once('ready-to-show', () => mainWindow.show());
    mainWindow.on('closed', () => { mainWindow = null; });
}

// ── Startup ------------------------------------------------------------------

async function startSuite() {
    ensureRootFolders();
    await startBundledPostgres();
    await ensureEnvFile();

    const php = findPhp();
    if (!php) {
        throw new Error(
            'The bundled PHP engine is missing.\n\n' +
            `Expected it at: ${path.join(BUNDLED_RUNTIME, 'php')}\n\n` +
            'Re-run the installer, or rebuild it with "npm run fetch-runtime" first.'
        );
    }

    await ensureControlDatabase(php);

    const school = await spawnPhpServer(php, SCHOOL_WEB, 'php-school.log', true);
    schoolProc = school.proc;
    const sa = await spawnPhpServer(php, SA_WEB, 'php-superadmin.log', false);
    saProc = sa.proc;

    const isSetUp = fs.existsSync(path.join(SCHOOL_WEB, 'config', 'install.lock'));
    const schoolEntry = isSetUp ? 'index.php' : 'setup.php';

    return {
        schoolUrl: `http://127.0.0.1:${school.port}/${schoolEntry}`,
        saUrl: `http://127.0.0.1:${sa.port}/login.php`
    };
}

// ── Application updates (GitHub Releases) ------------------------------------

function logUpdate(line) {
    try {
        fs.mkdirSync(LOG_DIR, { recursive: true });
        fs.appendFileSync(
            path.join(LOG_DIR, 'updates.log'),
            `[${new Date().toISOString()}] ${line}\r\n`
        );
    } catch (_) { /* ignore */ }
}

function setupAutoUpdate() {
    if (!PACKAGED) {
        logUpdate('Skipped update check: running from source, not an installed build.');
        return;
    }
    autoUpdater.autoDownload = false;
    autoUpdater.autoInstallOnAppQuit = true;
    autoUpdater.on('error', (err) => logUpdate('Update error: ' + (err && err.message ? err.message : String(err))));
    autoUpdater.on('update-available', (info) => logUpdate(`Update available: v${info.version}`));
    autoUpdater.on('update-not-available', (info) => logUpdate(`Up to date (latest v${info.version}).`));
    autoUpdater.checkForUpdates()
        .catch((e) => logUpdate('Update check failed: ' + (e && e.message ? e.message : String(e))));
}

// ── App lifecycle ------------------------------------------------------------

const gotLock = app.requestSingleInstanceLock();
if (!gotLock) {
    app.quit();
} else {
    app.on('second-instance', () => {
        if (mainWindow) {
            if (mainWindow.isMinimized()) mainWindow.restore();
            mainWindow.focus();
        }
    });

    app.whenReady().then(async () => {
        Menu.setApplicationMenu(null);
        try {
            const { schoolUrl, saUrl } = await startSuite();
            createLauncherWindow(schoolUrl, saUrl);
        } catch (err) {
            dialog.showErrorBox(
                'Startup failed',
                `School Suite could not be started.\n\n${err.message}\n\n` +
                `Logs: ${LOG_DIR}`
            );
            app.quit();
        }

        setTimeout(setupAutoUpdate, 2500);

        app.on('activate', () => {
            if (BrowserWindow.getAllWindows().length === 0 && mainWindow === null) {
                startSuite().then(({ schoolUrl, saUrl }) => createLauncherWindow(schoolUrl, saUrl)).catch(() => {});
            }
        });
    });

    app.on('window-all-closed', () => {
        stopPhpServers();
        stopBundledPostgres();
        if (process.platform !== 'darwin') app.quit();
    });

    app.on('before-quit', () => {
        stopPhpServers();
        stopBundledPostgres();
    });
    process.on('exit', () => {
        stopPhpServers();
        stopBundledPostgres();
    });
}

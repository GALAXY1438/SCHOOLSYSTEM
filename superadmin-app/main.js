'use strict';

/**
 * SuperAdmin Control Center — Desktop (Electron) main process.
 *
 * This is the OWNER's control plane and is never shipped to schools. It is
 * where licence keys are issued and where each school's subscription and
 * activation is managed.
 *
 * Responsibilities:
 *   1. On first launch, give this machine its own writable copy of the
 *      SuperAdmin web application.
 *   2. Start a bundled/local PHP server that serves that copy on a free port.
 *   3. On first run, create the control-plane database (superadminapi) and seed
 *      the default owner account, then open the login page.
 *
 * Everything binds to 127.0.0.1 and runs fully offline.
 */

const { app, BrowserWindow, dialog, shell, Menu } = require('electron');
const { autoUpdater } = require('electron-updater');
const { spawn } = require('child_process');
const path = require('path');
const fs = require('fs');
const http = require('http');
const net = require('net');

const PACKAGED = app.isPackaged;

// ── Location of the PHP web application -------------------------------------
// Packaged install: copied into the owner's writable folder at first run.
// Development:     served straight from the repo's `superadmin/` folder.
const BUNDLED_WEB = PACKAGED
    ? path.join(process.resourcesPath, 'app')
    : path.resolve(__dirname, '..', 'superadmin');

// ── Bundled runtimes (php/, pgsql/) shipped with the installer --------------
// In development these are reused from the school desktop app's runtime folder.
const BUNDLED_RUNTIME = PACKAGED
    ? path.join(process.resourcesPath, 'runtime')
    : path.resolve(__dirname, '..', 'desktop-app', 'runtime');

// ── Writable area for this owner machine -------------------------------------
const SA_ROOT = path.join(app.getPath('userData'), 'superadmin');
const LOG_DIR = path.join(SA_ROOT, 'logs');
const WEB_ROOT = PACKAGED ? path.join(SA_ROOT, 'app') : BUNDLED_WEB;

// Private PostgreSQL cluster for the control plane, created on first run when
// the installer ships a bundled database engine.
const PG_DATA = path.join(SA_ROOT, 'pgdata');
const PG_PORT = 5432;

// Marker written once the control-plane database has been created and seeded.
const DB_MARKER = path.join(SA_ROOT, '.db-ready');

let phpProc = null;
let pgStarted = false;
let mainWindow = null;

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

function ensureRootFolders() {
    fs.mkdirSync(SA_ROOT, { recursive: true });
    fs.mkdirSync(LOG_DIR, { recursive: true });
    if (PACKAGED && !fs.existsSync(WEB_ROOT)) {
        copyDir(BUNDLED_WEB, WEB_ROOT, ['node_modules', '.git']);
    }
}

function findPhp() {
    const candidates = [
        path.join(BUNDLED_RUNTIME, 'php', 'php.exe'),
        path.join(BUNDLED_RUNTIME, 'php', 'php'),
        'C:\\php\\php.exe'
    ];
    for (const c of candidates) {
        if (fs.existsSync(c)) return c;
    }
    return 'php'; // fall back to PATH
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

// ── Bundled PostgreSQL lifecycle ---------------------------------------------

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

// Runs a helper to completion. `quiet` is required for commands that launch a
// long-lived daemon (e.g. `pg_ctl start`): the daemon inherits the parent's
// pipes, so a piped stdio keeps this promise from ever resolving.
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

// Runs the PHP CLI and resolves with its combined output.
function runPhp(php, args) {
    return new Promise((resolve, reject) => {
        const proc = spawn(php, args, {
            cwd: WEB_ROOT,
            windowsHide: true,
            stdio: ['ignore', 'pipe', 'pipe']
        });
        let out = '';
        proc.stdout.on('data', (d) => { out += d.toString(); });
        proc.stderr.on('data', (d) => { out += d.toString(); });
        proc.on('error', reject);
        proc.on('close', () => resolve(out));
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

async function startBundledPostgres() {
    const initdb = findPgBin('initdb');
    const pgCtl = findPgBin('pg_ctl');
    if (!initdb || !pgCtl) return;              // no bundled engine — use whatever is installed
    if (await isPortOpen(PG_PORT)) return;      // a database server is already running

    fs.mkdirSync(SA_ROOT, { recursive: true });
    const logFile = path.join(LOG_DIR, 'postgres.log');

    if (!fs.existsSync(path.join(PG_DATA, 'PG_VERSION'))) {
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
            'normally — the local database will not run elevated.'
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

// ── First-run control-plane database bootstrap -------------------------------

// Creates the `superadminapi` database, its tables and the default owner
// account. Runs once; afterwards the app talks to the database directly.
async function ensureControlDatabase() {
    if (fs.existsSync(DB_MARKER)) return;
    const script = path.join(WEB_ROOT, 'setup_superadmin_database.php');
    if (!fs.existsSync(script)) return;

    const php = findPhp();
    const out = await runPhp(php, [script]);
    // The script reports completion in its HTML output; anything else (a PHP
    // fatal, a connection error) means the control plane is not ready yet.
    if (!/setup complete/i.test(out)) {
        const detail = out.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 500);
        throw new Error('The control-plane database could not be created.\n\n' + detail);
    }
    fs.writeFileSync(DB_MARKER, new Date().toISOString());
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

async function startPhpServer() {
    ensureRootFolders();
    await startBundledPostgres();
    await ensureControlDatabase();

    const port = await getFreePort();
    const php = findPhp();
    const logFile = path.join(LOG_DIR, 'php.log');
    const out = fs.openSync(logFile, 'a');

    phpProc = spawn(
        php,
        ['-d', 'variables_order=EGPCS', '-S', `127.0.0.1:${port}`, '-t', WEB_ROOT],
        { cwd: WEB_ROOT, stdio: ['ignore', out, out], windowsHide: true }
    );

    phpProc.on('error', (err) => {
        dialog.showErrorBox(
            'Could not start the control centre engine',
            `PHP could not be started (${php}).\n\n${err.message}\n\n` +
            'Install PHP 8 or place it under superadmin-app/runtime/php/.'
        );
    });

    await waitForServer(port);
    return port;
}

function stopPhpServer() {
    if (phpProc && !phpProc.killed) {
        try { phpProc.kill(); } catch (_) { /* ignore */ }
        phpProc = null;
    }
}

// ── Window -------------------------------------------------------------------

function createWindow(port) {
    mainWindow = new BrowserWindow({
        width: 1360,
        height: 880,
        minWidth: 1024,
        minHeight: 700,
        backgroundColor: '#f5f5f5',
        show: false,
        autoHideMenuBar: true,
        webPreferences: {
            preload: path.join(__dirname, 'preload.js'),
            contextIsolation: true,
            nodeIntegration: false
        }
    });

    mainWindow.webContents.setWindowOpenHandler(({ url }) => {
        shell.openExternal(url);
        return { action: 'deny' };
    });

    mainWindow.loadURL(`http://127.0.0.1:${port}/login.php`);

    mainWindow.once('ready-to-show', () => mainWindow.show());
    mainWindow.on('closed', () => { mainWindow = null; });
}

// ── Application updates (GitHub Releases) ------------------------------------
// Every start of an installed build quietly asks GitHub whether a newer release
// of the control centre exists. The outcome is always written to
// logs/updates.log so it can be verified; the owner is only interrupted when
// there is something to install.

function logUpdate(line) {
    try {
        fs.mkdirSync(LOG_DIR, { recursive: true });
        fs.appendFileSync(
            path.join(LOG_DIR, 'updates.log'),
            `[${new Date().toISOString()}] ${line}\r\n`
        );
    } catch (_) { /* logging must never break startup */ }
}

function setupAutoUpdate() {
    if (!PACKAGED) {
        logUpdate('Skipped update check: running from source, not an installed build.');
        return;
    }

    autoUpdater.autoDownload = false;          // ask the owner before downloading
    autoUpdater.autoInstallOnAppQuit = true;

    autoUpdater.on('checking-for-update', () => logUpdate('Checking GitHub for updates...'));
    autoUpdater.on('update-not-available', (info) => logUpdate(`Up to date (installed v${app.getVersion()}, latest v${info.version}).`));
    autoUpdater.on('error', (err) => logUpdate('Update error: ' + (err && err.message ? err.message : String(err))));

    autoUpdater.on('update-available', (info) => {
        logUpdate(`Update available: v${info.version}`);
        const choice = dialog.showMessageBoxSync(mainWindow, {
            type: 'info',
            title: 'Update available',
            message: `A new version of the SuperAdmin Control Center is available (v${info.version}).`,
            detail: 'Download it now? It will be installed the next time the app restarts.',
            buttons: ['Download', 'Later'],
            defaultId: 0,
            cancelId: 1
        });
        if (choice === 0) {
            autoUpdater.downloadUpdate().catch((e) => logUpdate('Download failed: ' + e.message));
        }
    });

    autoUpdater.on('download-progress', (p) => logUpdate(`Downloading update: ${Math.round(p.percent)}%`));

    autoUpdater.on('update-downloaded', (info) => {
        logUpdate(`Update downloaded: v${info.version}`);
        const choice = dialog.showMessageBoxSync(mainWindow, {
            type: 'info',
            title: 'Update ready',
            message: `Version ${info.version} has been downloaded.`,
            detail: 'Restart now to finish installing it?',
            buttons: ['Restart now', 'Later'],
            defaultId: 0,
            cancelId: 1
        });
        if (choice === 0) autoUpdater.quitAndInstall();
    });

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
            const port = await startPhpServer();
            createWindow(port);
        } catch (err) {
            dialog.showErrorBox(
                'Startup failed',
                `The control centre could not be started.\n\n${err.message}\n\n` +
                `Logs: ${LOG_DIR}`
            );
            app.quit();
        }

        // Ask GitHub for a newer release in the background, once the window is up.
        setTimeout(setupAutoUpdate, 2500);

        app.on('activate', () => {
            if (BrowserWindow.getAllWindows().length === 0 && mainWindow === null) {
                startPhpServer().then(createWindow).catch(() => {});
            }
        });
    });

    app.on('window-all-closed', () => {
        stopPhpServer();
        stopBundledPostgres();
        if (process.platform !== 'darwin') app.quit();
    });

    app.on('before-quit', () => {
        stopPhpServer();
        stopBundledPostgres();
    });
    process.on('exit', () => {
        stopPhpServer();
        stopBundledPostgres();
    });
}

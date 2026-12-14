'use strict';

/**
 * School Management System — Desktop (Electron) main process.
 *
 * Responsibilities:
 *   1. On first launch, give this school its own private, writable copy of the
 *      web application (so schools never share files).
 *   2. Start a bundled/local PHP server that serves that copy on a free port.
 *   3. If the school is not yet set up, open the setup wizard. The wizard
 *      creates a brand-new EMPTY database and asks for the license key that
 *      was generated in the SuperAdmin dashboard.
 *   4. Otherwise open the app normally.
 *
 * Nothing here is a "server" in the internet sense: everything binds to
 * 127.0.0.1 and each install is fully offline and independent.
 */

const { app, BrowserWindow, dialog, shell, Menu } = require('electron');
const { spawn } = require('child_process');
const path = require('path');
const fs = require('fs');
const http = require('http');
const net = require('net');

const PACKAGED = app.isPackaged;

// ── Location of the PHP web application -------------------------------------
// Packaged install: copied into the user's writable school folder at first run.
// Development:     served straight from the repo's `mainschool/` folder.
const BUNDLED_WEB = PACKAGED
    ? path.join(process.resourcesPath, 'app')
    : path.resolve(__dirname, '..', 'mainschool');

// ── Optional bundled runtimes (php/, pgsql/) shipped with the installer ------
const BUNDLED_RUNTIME = PACKAGED
    ? path.join(process.resourcesPath, 'runtime')
    : path.join(__dirname, 'runtime');

// ── Per-school, per-machine writable area -----------------------------------
const SCHOOL_DIR = path.join(app.getPath('userData'), 'school');
const LOG_DIR = path.join(SCHOOL_DIR, 'logs');
const WEB_ROOT = PACKAGED ? path.join(SCHOOL_DIR, 'app') : BUNDLED_WEB;

let phpProc = null;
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

function ensureSchoolFolders() {
    fs.mkdirSync(SCHOOL_DIR, { recursive: true });
    fs.mkdirSync(LOG_DIR, { recursive: true });
    if (PACKAGED && !fs.existsSync(WEB_ROOT)) {
        // First launch for this school: clone the application locally so this
        // school owns its files and its own database from now on.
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

// ── PHP server lifecycle -----------------------------------------------------

async function startPhpServer() {
    ensureSchoolFolders();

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
            'Could not start the application engine',
            `PHP could not be started (${php}).\n\n${err.message}\n\n` +
            'Install PHP 8 or place it under desktop-app/runtime/php/.'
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

    // External links (e.g. docs, payment portals) open in the system browser.
    mainWindow.webContents.setWindowOpenHandler(({ url }) => {
        shell.openExternal(url);
        return { action: 'deny' };
    });

    const isSetUp = fs.existsSync(path.join(WEB_ROOT, 'config', 'install.lock'));
    const entry = isSetUp ? 'index.php' : 'setup.php';
    mainWindow.loadURL(`http://127.0.0.1:${port}/${entry}`);

    mainWindow.once('ready-to-show', () => mainWindow.show());
    mainWindow.on('closed', () => { mainWindow = null; });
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
                `The application could not be started.\n\n${err.message}\n\n` +
                `Logs: ${LOG_DIR}`
            );
            app.quit();
        }

        app.on('activate', () => {
            if (BrowserWindow.getAllWindows().length === 0 && mainWindow === null) {
                startPhpServer().then(createWindow).catch(() => {});
            }
        });
    });

    app.on('window-all-closed', () => {
        stopPhpServer();
        if (process.platform !== 'darwin') app.quit();
    });

    app.on('before-quit', stopPhpServer);
    process.on('exit', stopPhpServer);
}

'use strict';

const { contextBridge } = require('electron');

// Minimal, read-only surface exposed to the SuperAdmin web application.
// Licensing and control work happens locally inside the PHP app.
contextBridge.exposeInMainWorld('superadminDesktop', {
    isDesktop: true,
    platform: process.platform,
    versions: {
        electron: process.versions.electron,
        chrome: process.versions.chrome,
        node: process.versions.node
    }
});

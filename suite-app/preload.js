'use strict';

const { contextBridge } = require('electron');

// Minimal, read-only surface exposed to the launcher page and the two local
// applications. All real work happens locally inside the PHP apps.
contextBridge.exposeInMainWorld('suiteDesktop', {
    isDesktop: true,
    suite: true,
    platform: process.platform,
    versions: {
        electron: process.versions.electron,
        chrome: process.versions.chrome,
        node: process.versions.node
    }
});

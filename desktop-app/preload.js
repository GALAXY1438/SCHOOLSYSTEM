'use strict';

const { contextBridge } = require('electron');

// Minimal, read-only surface exposed to the web application.
// The PHP app itself does all real work locally.
contextBridge.exposeInMainWorld('smsDesktop', {
    isDesktop: true,
    platform: process.platform,
    versions: {
        electron: process.versions.electron,
        chrome: process.versions.chrome,
        node: process.versions.node
    }
});

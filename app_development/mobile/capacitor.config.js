// Example Logistics app: a Capacitor shell that loads the live CRM.
//
// Build-time settings (environment variables):
//   SIAM_SERVER_URL    the CRM to open. Default: production, https://operation.siamglobal.in
//                      Local dev on the Android emulator: http://10.0.2.2/operation_siam/crm/public
//   SIAM_STAGING_URL   the staging copy, so "Try the demo" can navigate to it inside the app
//
// The server recognises the app by the User-Agent suffix "SiamApp/<version> (android|ios)".
const fs = require('fs');
const path = require('path');
const { version } = require('./package.json');

const serverUrl = (process.env.SIAM_SERVER_URL || 'https://operation.siamglobal.in').replace(/\/+$/, '');
const stagingUrl = (process.env.SIAM_STAGING_URL || '').replace(/\/+$/, '');
const hostOf = (url) => (url ? new URL(url).host : null);

// The offline page cannot reach Capacitor plugins, so it learns the server address from this file.
fs.writeFileSync(
  path.join(__dirname, 'www', 'server-url.js'),
  `window.SIAM_SERVER_URL = ${JSON.stringify(serverUrl + '/app/start')};\n`,
);

/** @type {import('@capacitor/cli').CapacitorConfig} */
module.exports = {
  appId: 'in.siamglobal.operations',
  appName: 'Example Logistics',
  webDir: 'www',
  server: {
    url: `${serverUrl}/app/start`,
    errorPath: 'offline.html',
    cleartext: serverUrl.startsWith('http://'),
    allowNavigation: [...new Set([hostOf(serverUrl), 'operation.siamglobal.in', hostOf(stagingUrl)].filter(Boolean))],
  },
  android: {
    appendUserAgent: `SiamApp/${version} (android)`,
    allowMixedContent: false,
  },
  ios: {
    appendUserAgent: `SiamApp/${version} (ios)`,
  },
  plugins: {
    // The app keeps pages clear of the status bar and navigation buttons itself (MainActivity).
    // style LIGHT = dark icons, always: the bars are painted white by MainActivity, also when the phone is in dark mode.
    SystemBars: { insetsHandling: 'disable', style: 'LIGHT' },
    // Hidden by the page as soon as it has loaded (crm/resources/js/app-bridge.js); after 3 s it hides itself anyway,
    // so an offline start still reaches the offline page.
    SplashScreen: { launchAutoHide: true, launchShowDuration: 3000, backgroundColor: '#ffffff', showSpinner: false },
  },
};

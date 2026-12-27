import type { CapacitorConfig } from '@capacitor/cli'

// Written into the package by "cap sync" (scripts/build.sh); what must hold for a release is checked in the finished APK
// by scripts/check-manifest.sh. Only the code inside the package is ever loaded: no server.url, no allowNavigation.
const apiUrl = (process.env.VITE_API_URL ?? '').trim()

const config: CapacitorConfig = {
  appId: 'uz.rizqim.app',
  appName: 'Rizqim',
  webDir: 'web',
  loggingBehavior: 'none',
  server: {
    // The defaults, stated: the server's CORS list and the page's storage are tied to exactly this origin
    androidScheme: 'https',
    hostname: 'localhost',
    // Shown when the phone's WebView is older than minWebViewVersion, instead of a white screen
    errorPath: 'old-webview.html',
    cleartext: false,
  },
  android: {
    // Vite 8's default browser target
    minWebViewVersion: 111,
    allowMixedContent: false,
    webContentsDebuggingEnabled: false,
  },
  plugins: {
    SystemBars: {
      insetsHandling: 'css',
      initialViewportFitValueHint: 'cover',
    },
    PushNotifications: {
      presentationOptions: ['alert', 'sound'],
    },
    // The one address the native calls go to: the same one the page was built with. None: the plugin asks nobody
    RizqimSession: apiUrl ? { apiUrl } : {},
  },
}

export default config

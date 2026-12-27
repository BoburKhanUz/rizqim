import type { CapacitorConfig } from '@capacitor/cli'
import base from './capacitor.base.json' with { type: 'json' }

// The throwaway shell of the C1-E experiment (docs/CUSTOMER_APP_SPIKE.md). Not the release project.
//
// SPIKE_SERVER_URL   the fixture server; only read here to learn whether it is plain http
// A plain-http fixture server (a laptop on the same Wi-Fi) needs cleartext and mixed content. Both are development
// switches in the Capacitor configuration reference ("not intended for use in production"); an https server needs neither.
const serverUrl = (process.env.SPIKE_SERVER_URL || '').trim()
const plainHttp = serverUrl.startsWith('http://')

const config: CapacitorConfig = {
  appId: base.appId,
  appName: base.appName,
  webDir: 'web',
  loggingBehavior: 'debug',
  server: {
    // Stated although they are the defaults: the experiment is about exactly this origin (E1)
    androidScheme: 'https',
    hostname: 'localhost',
    // Shown instead of a white screen when the WebView is older than minWebViewVersion (E11). Plain HTML, no script:
    // Capacitor plugins are not available on that page
    errorPath: 'old-webview.html',
    cleartext: plainHttp,
    // Neither a remote URL nor extra navigation targets: only the code inside the APK is loaded
  },
  android: {
    // Vite 8's default browser target (the Mini App sets none)
    minWebViewVersion: 111,
    allowMixedContent: plainHttp,
    // Stays on in this spike's builds so that the developer can attach Chrome DevTools over USB for the measurements
    webContentsDebuggingEnabled: true,
  },
  plugins: {
    SystemBars: {
      // 'css' = 'native' plus --safe-area-inset-* variables; the insets probe (E7) reads both
      insetsHandling: 'css',
      initialViewportFitValueHint: 'cover',
    },
    App: {
      // The predictive-back probe turns the edge gesture handler on by itself (toggleEdgeGestureHandler)
      enableEdgeGestureHandler: false,
    },
    PushNotifications: {
      presentationOptions: ['alert', 'sound'],
    },
  },
}

export default config

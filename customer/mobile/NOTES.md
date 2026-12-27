# Customer app shell: what it rests on, and what only a phone can prove

The Android project of docs/PHASE9_PLAN.md 3.1–3.9 (row C1-N). The documentation below was read on 2026-12-27; Capacitor's
behaviour was read in the source of the pinned versions (`node_modules/@capacitor/*`, 9.2.1 and 9.0.3).

## What the documentation says

| Claim the code rests on | Source |
|---|---|
| Keystore: "Key material never enters the application process"; a compromised process can use the keys but not take them away. Hence AES-GCM values in a private file, the key in the Keystore. Its work "may be time-consuming" and does not belong on the main thread: the session plugin runs on its own threads. | https://developer.android.com/privacy-and-security/keystore |
| `allowBackup="false"` on Android 12+ "disables cloud-based backup and restore … but doesn't disable device-to-device transfers" on some makers' phones; a section missing from the extraction rules "is fully enabled". Hence `data_extraction_rules.xml` with both sections excluded, and `fullBackupContent` for Android 11 and lower. | https://developer.android.com/identity/data/autobackup |
| The transfer to an iPhone (`cross-platform-transfer`, Android 16 QPR2) needs `platform-specific-params` naming the iOS app. There is no iOS app: no section yet. **It has to be added, all excluded, together with an iOS app.** A value carried over would not open anyway: its key stays in the Keystore. | same page |
| Edge to edge is enforced on Android 15+ for apps targeting 35+; before that the app asks for it (`EdgeToEdge.enable`). | https://developer.android.com/develop/ui/views/layout/edge-to-edge |
| SystemBars, `insetsHandling: 'css'`: before WebView 140 `env(safe-area-inset-*)` is unreliable, so the plugin pads the page itself; from 140 on, with `viewport-fit=cover`, the page is edge to edge and `env()` is right. In the source: the keyboard's height is padded in both cases, so the page gets smaller and nothing lies under the keyboard. | https://capacitorjs.com/docs/apis/system-bars |
| Notifications are off by default on Android 13+ until the person allows them; swiping the question away changes nothing. Below 13 the plugin always answers "granted". | https://developer.android.com/develop/ui/views/notifications/notification-permission , https://capacitorjs.com/docs/apis/push-notifications |
| A notification with data, tapped while the app is in the background: "the data payload is delivered in the extras of the intent of your launcher Activity". The plugin turns it into `pushNotificationActionPerformed`. | https://firebase.google.com/docs/cloud-messaging/android/receive |
| `default_notification_channel_id` is used when a message names no channel; the app has to create that channel itself (`MainActivity`, at every start: name and description follow the language). | https://capacitorjs.com/docs/apis/push-notifications |
| `autoVerify` asks `https://<host>/.well-known/assetlinks.json` at installation; up to Android 14 a changed file is picked up only when the app is installed or updated. So the file has to be on `links.rizqim.uz` **before** the first installation. Until it is, `https://links.rizqim.uz/p/…` opens in the browser and that page's button (`rizqim://pay/…`) brings the person back. | https://developer.android.com/training/app-links/verify-applinks |
| The start screen: `installSplashScreen()` before `super.onCreate()`; `setKeepOnScreenCondition` holds it. Held until the page has drawn, 2 s at most. | https://developer.android.com/develop/ui/views/launch/splash-screen |
| A WebView whose process the system took: without `true` from `onRenderProcessGone` "application will crash … or be killed". The activity starts again instead. | https://developer.android.com/reference/android/webkit/WebViewClient#onRenderProcessGone(android.webkit.WebView,%20android.webkit.RenderProcessGoneDetail) |
| Google Play, since 2026-08-31: new apps and updates target API 36. | https://developer.android.com/google/play/requirements/target-sdk |
| `server.errorPath`: "a local html page to display in case of errors". In the source it is also the page of a WebView older than `minWebViewVersion`. | https://capacitorjs.com/docs/config |

Not stated anywhere: whether a WebView runs without the INTERNET permission when everything it shows is in the package
(https://developer.android.com/develop/ui/views/layout/webapps/load-local-content only says local content needs no internet
access). The sample build therefore keeps the permission; that it sends nothing is guaranteed by its page policy
(`connect-src 'none'`) and by the session plugin having no address, and `scripts/check-manifest.sh` checks both.

## Decisions that follow

* **The refresh token never reaches JavaScript.** `SessionCore` takes it out of every answer before the page sees it, at any
  depth; the page gets the access token and its end. `SessionPluginTest` calls every method of the plugin the way Capacitor
  does, with every frozen answer of the server, and searches all that goes back to the page. One refresh at a time: callers that come meanwhile get the same answer.
  A new pair is written before the old one is forgotten, with `commit()`.
* **A sign-out the server did not hear is sent again** at the next start, with the refresh token it belongs to.
* **Push is off unless the package has Firebase's four values and the phone has Google's services.** `register()` crashes
  without them (`FirebaseMessaging.getInstance()`), so the page never calls it then.
* **A link carries nothing.** The return from the payment page only makes the app ask the server; anything else opens home.
* **The payment tab** is a Custom Tab in the app's own task; `MainActivity` is `singleTask`, so the return link closes it.
* **The code from the SMS is not read by the app.** The SMS User Consent API needs one more Google library; the keyboard's own
  suggestion (`autocomplete="one-time-code"`) fills the field in version 1. `SessionBridge.listenForCode` stays absent.
* **No plugin for** sharing (Telegram's share page), vibration, keyboard, preferences: fewer permissions and less code.

## What only a phone can show

1. Sign in, close the app from the recents, open it: still signed in. The same after a restart of the phone.
2. The payment tab: paid, cancelled, closed by hand. Each ends in the app, with the order's true state.
3. The keyboard on Android 8–10 and on 15+: the field and the button above it stay visible.
4. The back gesture and button: closes a sheet, then a page, then sends the app to the background.
5. System bars in light and dark: icons readable, no strip in another colour, three-button and gesture navigation.
6. A notification with the app open, in the background and closed; tapped, it opens the orders. Needs Firebase.
7. A phone without Google's services: the app starts, nothing is asked about notifications.
8. An old WebView (Android 8 image without updates): the page that asks to update it, not a white screen.
9. The start: no white flash between the start screen and the page; cold start time on a cheap phone.
10. "Near me": the location question comes from the button only, a refusal leaves the address field usable.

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
| A WebView whose process the system took: without `true` from `onRenderProcessGone` "application will crash … or be killed". The activity starts again instead; after the third time in two minutes the app closes (`PageDeaths`): a loop could not be left. | https://developer.android.com/reference/android/webkit/WebViewClient#onRenderProcessGone(android.webkit.WebView,%20android.webkit.RenderProcessGoneDetail) |
| Google Play, since 2026-08-31: new apps and updates target API 36. | https://developer.android.com/google/play/requirements/target-sdk |
| `server.errorPath`: "a local html page to display in case of errors". In the source it is also the page of a WebView older than `minWebViewVersion`. | https://capacitorjs.com/docs/config |

Not stated anywhere: whether a WebView runs without the INTERNET permission when everything it shows is in the package
(https://developer.android.com/develop/ui/views/layout/webapps/load-local-content only says local content needs no internet
access). The sample build therefore keeps the permission; that it sends nothing is guaranteed by its page policy
(`connect-src 'none'`) and by the session plugin having no address, and `scripts/check-manifest.sh` checks both.

## Decisions that follow

* **The refresh token never reaches JavaScript.** `SessionCore` takes it out of every answer before the page sees it, at any
  depth; the page gets the access token and its end. `SessionPluginTest` calls every method of the plugin the way Capacitor
  does, with every frozen answer of the server, and searches the very text that goes back to the page. One refresh at a time: callers that come meanwhile get the same answer.
  A new pair is written before the old one is forgotten, with `commit()`.
* **Two ids of one phone.** The install id is made here and sent with `verify` only; the page never gets it. The device's own
  id comes from the server with every pair, and `/auth/refresh` takes that one only: for any other the server revokes the
  whole session. `scripts/check-server.sh` proves it against the real backend.
* **A refresh whose answer got lost** is repeated at once, twice at most, begun within 15 s; how often and how long the server
  takes a spent token again: docs/AUTH.md. After that the session stays and the outcome is "unavailable".
* **One session core and vault per process,** whatever happens to the activity or the page.
* **A session the server ended keeps the cart** and the open checkout attempt for the same person; another person's sign-in
  removes them, a sign-out removes everything.
* **Whoever signed out stays signed out, whenever the process dies.** `signOut` first writes `signing_out` to the disk (unsealed: it is
  no secret and must not need the key) and only then waits for a request that may hang. While the name is there `current()`
  is null, a refresh sends nothing, and the pair a running one brings is written down only to be revoked. The next start,
  resume or sign-in step finishes the rest. `SignOutTest` starts a new process after every single write.
* **Who leaves is whoever is signed in when the page asks** (decided on the thread that brings the page's calls in their order).
  With nobody signed in nothing is marked. A sign-in step that was waiting for the server meanwhile keeps its session: one
  write puts the leaving token among the unheard sign-outs, removes the mark and stores the new pair. When that token can be put
  nowhere, the new session is given back to the server and the page hears 503.
* **A disk that takes nothing:** when the mark cannot be stored the whole file is deleted, which needs no space, and the process
  tells the server from its memory. If the process dies before there is room again, the install id and unheard sign-outs are gone
  with the file. When not even that works, `signOut` answers `held: false` and the sign-in screen says it.
* **A sign-out the server did not hear is sent again** whenever the app comes to the front and before every step of a sign-in,
  with the refresh token it belongs to. Heard is 200 or the server's own 401 (its `reason`, or "Unauthenticated."); a captive
  portal's answer is not. If the phone cannot read or seal at that moment, the sealed token stays where it lies behind
  `signing_out`, without anything of the person, and nobody can sign in (503) until it can. Only when the key is
  gone for good is there nothing left to send: the token then ends by its age at the server, or from another phone.
* **A refresh ends the session only with the server's `reason`.** A bare 401 or 403 is "unavailable". So the body of a 401 has to
  arrive: `HttpWire` does not stream its requests (Java's own client drops that body then) and uses each connection once (one
  used before is retried by the system itself). Android can still send such a request twice: when the connection breaks after it
  went out and the host has another address. The server bears that for a refresh and a sign-out; a code already spent comes back
  as wrong. Its time-outs are per address (8 s) and per read (12 s) without the name lookup: no request has a limit as a whole.
* **A key that does not work now is not a lost key.** `SealedVault` tries three times, then says "unreadable": the page offers to
  try again, nobody is signed out and the install id stays. A key the phone calls gone, or one that failed at five starts in
  a row, is deleted and made anew; what only it could open is dropped. A value that could not be sealed, or that the disk did
  not take (`commit()` false), lives in the process and is tried again by the next read, write and resume.
* **Nothing opens an address outside the list** (`OutsideAddress`): not `openExternal`, not the page leaving by itself
  (`ShellPlugin.shouldOverrideLoad`; Capacitor alone would hand over any address), not the payment tab (`PaymentTabPlugin`, https only).
* **Push is off unless the package has Firebase's four values and the phone has Google's services.** `register()` crashes
  without them (`FirebaseMessaging.getInstance()`), so the page never calls it then.
* **A link carries nothing.** The return from the payment page only makes the app ask the server; anything else is ignored.
* **A tapped notification proves nothing:** any app can start the launcher activity with the extras of one. It opens one of two
  fixed pages or nothing, and nothing at all while an order is being sent.
* **The payment tab** is a Custom Tab in the app's own task; `MainActivity` is `singleTask`, so the return link closes it.
* **The clipboard is looked at only on the screen that waits for the bot's code** (`ShellPlugin.copiedText`), when the app comes to
  the front: first the clip's description (Android tells nobody), and the text only when it was copied after the code was asked
  for (Android 12+ then says so to the person). The page keeps the time of the clip, never its text, so each is read once.
* **The code from the SMS is not read by the app.** The SMS User Consent API needs one more Google library; the keyboard's own
  suggestion (`autocomplete="one-time-code"`) fills the field in version 1. `SessionBridge.listenForCode` stays absent.
* **No plugin for** sharing (Telegram's share page), vibration, keyboard, preferences: fewer permissions and less code.

## What only a phone can show

As steps for a person with a phone, in Uzbek: docs/CUSTOMER_DEVICE_TEST.md.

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
11. The Keystore itself: which errors a phone gives for a broken key (the rules are tested on the JVM with a made-up key).
12. The page's process taken while the app is open (`adb shell am crash` on the WebView's renderer): once it starts again, still
    signed in; three times in two minutes the app closes.
13. The push token: after a sign-in one device with a token at the server, after a sign-out none.
14. A link `intent:` or `market:` in a store's text: nothing opens.
15. Signing out without a connection: the phone is signed out at once and the cart is gone; with the connection back and the app in
    front again, the server hears of it (`devices`: no push token, the session revoked), and no push comes in between
    longer than that. Then another person signs in on the same phone: nothing of the first one is there.
16. After a voluntary sign-out the sign-in screen says goodbye ("Hisobdan chiqdingiz"), not that the sign-in ran out.
17. The version in the profile is the installed package's (`versionName`).
18. The bot's code: copy it in Telegram and come back. It is in the boxes and signs in; also when Android closed the app meanwhile.

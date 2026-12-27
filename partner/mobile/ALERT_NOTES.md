# Order alarm: what it rests on, and what only a phone can prove

The alarm of docs/PHASE8_PLAN.md 4.2 (`android/app/src/main/kotlin/uz/rizqim/partner/alert/`). Every claim about
Android, FCM or Google Play below was read in the official documentation on 2026-12-27; the address is next to it.
Where the documentation is silent it says so, and the point is in the phone list at the end.

## What the documentation says

| Claim the code rests on | Source |
|---|---|
| A high-priority FCM message is delivered at once and may wake a dozing phone; a normal one may wait for a maintenance window. | https://firebase.google.com/docs/cloud-messaging/android/message-priority ("FCM attempts to deliver high priority messages immediately, allowing FCM to wake a sleeping device when necessary") |
| High-priority messages that show the user nothing get the app deprioritised; FCM looks at 7 days. So **every** `ring`, `stop` and `test` ends in a visible notification, also a duplicate's `stop` and a `ring` shown silently. | same page ("If FCM detects a pattern in which messages don't result in user-facing notifications, your messages may be deprioritized to normal priority"; "FCM uses 7 days of message behavior") |
| The delivered priority can differ from the sent one: `getPriority()` against `getOriginalPriority()`. Both go into the receipt journal. | same page |
| Android 13+: the standby bucket no longer limits high-priority FCM; the system still downgrades apps whose high-priority messages show no notification. Android 12 and older: the bucket does limit them (the `standby_rare` row of the field test). | https://developer.android.com/topic/performance/power/power-details |
| Since Android 12 an app in the background cannot start a foreground service (`ForegroundServiceStartNotAllowedException`), except, among others, when it "receives a high priority message using Firebase Cloud Messaging"; a downgraded message does not count, and the page recommends checking `RemoteMessage.getPriority()` first. V2 starts only on `PRIORITY_HIGH`, and a refusal falls back to V1. | https://developer.android.com/develop/background-work/services/fgs/restrictions-bg-start |
| `shortService` (Android 14+): no type permission, "still requires the FOREGROUND_SERVICE permission"; about 3 minutes; cannot be sticky; `Service.onTimeout()` is called, then an ANR if the service does not stop. `RingService` stops itself after 40 s, is `START_NOT_STICKY`, and handles both `onTimeout` forms. | https://developer.android.com/develop/background-work/services/fgs/service-types#short-service |
| Google Play: an app targeting Android 14+ declares its foreground service types in the Play Console, with a description and a video for each; the page lists no exemption for `shortService`. **Before the first Play upload with V2 in it, the declaration form has to be filled in** (or V2 removed if the field test shows no model needs it). | https://support.google.com/googleplay/android-developer/answer/13392821 |
| Full-screen intent is granted by default only to calling and alarm-clock apps (Android 14+). The app does not declare `USE_FULL_SCREEN_INTENT`. | same page |
| A channel's sound, importance and vibration cannot be changed by the app after the channel is created ("Only modifiable before the channel is submitted"); creating an existing id again updates name and description only. Hence versioned ids (`partner_order_alert_v1`): a new sound is a new channel. | https://developer.android.com/reference/android/app/NotificationChannel , https://developer.android.com/reference/android/app/NotificationManager#createNotificationChannel(android.app.NotificationChannel) |
| A channel sound should not be an `android.resource` Uri with a numeric id ("resource ids can change on app upgrade"). The Uri names the resource: `android.resource://uz.rizqim.partner/raw/order_alert`; `res/raw/keep.xml` keeps the file through resource shrinking. | https://developer.android.com/reference/android/app/NotificationChannel#setSound(android.net.Uri,%20android.media.AudioAttributes) |
| `USAGE_ALARM` is the usage "when the usage is an alarm"; the usage decides volume and routing. This is why the alarm channel plays on the alarm volume, which silent and vibrate mode do not mute. | https://developer.android.com/reference/android/media/AudioAttributes#USAGE_ALARM |
| `FLAG_INSISTENT`: "the audio will be repeated until the notification is cancelled or the notification window is opened". | https://developer.android.com/reference/android/app/Notification#FLAG_INSISTENT |
| `setTimeoutAfter(ms)`: the system cancels the notification after that duration. 45 s for a ring, 2 min for the notice after a stop (`AlertLimits`). A duration the system counts: the code compares no clock. | https://developer.android.com/reference/android/app/Notification.Builder#setTimeoutAfter(long) |
| `VISIBILITY_PUBLIC` shows the notification whole on the lock screen; the channel's lock-screen visibility is "only modifiable by the system and notification ranker", so the user's and the vendor's settings decide in the end. | https://developer.android.com/reference/android/app/Notification#VISIBILITY_PUBLIC , https://developer.android.com/reference/android/app/NotificationChannel#setLockscreenVisibility(int) |
| `getCurrentInterruptionFilter()` needs no permission; `ALL` = nothing suppressed, `PRIORITY`, `NONE`, `ALARMS` ("all notifications except those of category CATEGORY_ALARM are suppressed"), `UNKNOWN` = "the value is unavailable". Bypassing Do Not Disturb needs policy access, which the app never asks for. | https://developer.android.com/reference/android/app/NotificationManager#getCurrentInterruptionFilter() |
| Notification cooldown lowers the volume of notifications that come in quick succession; "calls, alarms, priority conversations, and emergency alerts" are exceptions. Whether a `CATEGORY_ALARM` notification on a `USAGE_ALARM` channel counts as an alarm there is not stated. | https://support.google.com/android/answer/9079661 |
| Audio during a phone call. The audio mode says whether a call is on: `MODE_RINGTONE` ("An incoming is being signaled"), `MODE_IN_CALL` ("A telephony call is established"), `MODE_IN_COMMUNICATION` ("An audio/video chat or VoIP call is established"); reading it needs no permission. Audio focus is the documented way to stay out of a call: during one "`requestAudioFocus()` returns `AUDIOFOCUS_REQUEST_FAILED`" and "your app should not proceed with audio playback". The system mutes players by itself only on Android 12+ and only for `USAGE_MEDIA` and `USAGE_GAME` ("If an app starts playing during the call, that player is not muted"), so nothing mutes a `USAGE_ALARM` player for us. What the system does with a *notification* sound on an alarm channel during a call is not stated anywhere. | https://developer.android.com/reference/android/media/AudioManager , https://developer.android.com/media/optimize/audio-focus |
| A data message reaches `onMessageReceived` with the app in the foreground and in the background. The page says nothing about a force-stopped app. | https://firebase.google.com/docs/cloud-messaging/android/receive |

## Decisions that follow

* **Do Not Disturb is the app's own check.** A `CATEGORY_ALARM` notification is exactly what the `ALARMS` filter
  lets through, and what the default "Alarms" exception of Do Not Disturb may let through; the owner's answer is
  "does not ring in Do Not Disturb". So with any filter other than `ALL` the alert is posted on the silent channel
  and `dnd` is journalled. `UNKNOWN` (0) rings: the plan says "not ALL is silent", but an unreadable state must
  not turn an order into silence.
* **Silence is a channel, not a flag.** A quiet alert and the notice after a `stop` go to `partner_order_info_v1`
  (low importance, no sound). The `stop` reuses the alert's notification tag, so it replaces the ringing one.
* **"In front" needs the Dart side's word.** A notification stays quiet only while the activity is visible *and*
  Dart has declared that it rings by itself (`setInAppRinger`). Wave H0 has no in-app ring, so it never declares
  it: with the app open the notification rings.
* **No clock decides anything.** Kotlin reads the time only to write it into the journal (`AlertRuntime.stamp`:
  wall clock, `elapsedRealtime`, `Settings.Global.BOOT_COUNT`). `sent_at` is copied and never parsed in Kotlin.
  Dedupe is `alert_id` + `seq`; a stopped alert stays stopped.
* **The phone's wall clock is never trusted** (section "Times" below).
* **`rang` means it could be heard.** At post time the code reads whether notifications are on, the channel's
  importance and sound, and the volume of the stream the path uses; the journal carries `shown` and `audible`.
  Outcomes: `rang`, `inaudible` (shown, but the channel was lowered, lost its sound, or the volume is 0),
  `blocked` (not shown). V2 is `v2_pending` until the player reports that it plays: the note `v2_playing` (with
  the alert id and seq) makes it a ring; `v2_volume0`, `v2_failed`, `v2_in_call` do not. With notifications
  refused V2 still plays (the service may run), but nothing is visible: it is journalled `shown=0` and never
  counted as `rang`.
* **V2 is off by default.** `AlertModels.v2Models` is empty until the field test names models.
* **The three field-test switches exist only in a build labelled `field-test`.** One `--dart-define`
  (`RIZQIM_BUILD_LABEL=field-test`) makes `AppConfig.fieldTest` in Dart and the resource `alert_field_test` in
  Gradle. In any other build `AlertSettings` answers the product's values whatever is stored (a field-test build
  may have been installed before), the setters do nothing, and the screen has neither the switches nor the
  button that shares the full push token.
* **V2 can be silenced by hand.** Every alert has its own visible notification (on the fallback's silent
  channel); the service's own notification is a generic "ringing, tap to silence". A tap on it, a swipe of an
  alert's notification and opening the app end the sound; a test ring ends when the app is opened. Silencing is
  not a stop: the next repeat of the alert (a higher `seq`) rings again, and opening the order does not stop
  later repeats. The service ends only when no alert wants it; stopping one alert leaves the other ringing.
  The swipe is a service `PendingIntent`, because the app declares no receiver (`test/app_test.dart`).
* **V2 and a phone call.** V2 does not play while the audio mode says a call is ringing or on
  (`RingService.inCall`): the alert's notification and its vibration stay, the journal says `silent_call` /
  `v2_in_call`. Audio focus is not requested: an alarm that waits for focus could wait for the whole call, and
  from Android 15 focus needs a foreground state the cold process only just got. For V1 the system plays the
  sound and the documentation does not say what it does in a call: a phone question.
* **V2 keeps the processor awake itself.** A partial wake lock taken with a 45 s limit (`WAKE_LOCK_MS`) and
  released on the one way out of the service (`leave()`); the 40 s limit of the sound is a `Handler` message,
  and the wake lock is what lets it run in sleep. The system's own limit (`onTimeout`) stays as the last resort.
* **Start and stop of the service are one queue on the main thread.** Every start and stop is posted there in
  the order it was asked; the service always calls `startForeground` first in `onStartCommand` and stops only
  with `stopSelf(lastStartId)`, which the system ignores when a newer start is queued. So a started service
  cannot be destroyed before it called `startForeground` (the comment on `RingService` has the argument).
* **Unreadable state rings.** Each condition (front, Do Not Disturb, the switches, the path, the call) is read
  on its own; one that throws takes the value that rings. An exception while posting a new ring stops the
  service, tries once more with a bare alarm notification, and only then is journalled as `error`; a ring that
  could not be posted does not consume its `seq`, so the next repeat is not a duplicate.
* **A ring of an alert muted on this phone** (the person tapped "Ko'rdim" here) is not rung again and its quiet
  notification stays (`muted`).
* **The memory of alerts belongs to one server and one sign-in.** The seen store is keyed by the server's name
  (`AppConfig.serverName`, said to Kotlin at every start) and emptied on sign-in, on sign-out and when the server
  changes: alert ids of another environment mean nothing. Inside one server and sign-in "a ring after its stop
  does not ring" holds as before. A store that cannot be written is journalled once a process
  (`seen_unwritable`) and keeps answering from memory; files are fsynced, and so is their directory.
* **Permissions.** `WAKE_LOCK` is declared by the app (the push library brings it anyway), `FOREGROUND_SERVICE`
  for V2. The exact list CI allows (`.github/workflows/ci.yml`) is kept by the coordinator, not by this row:
  the merged release manifest must match it, and a new permission is a line there first.

## Times: the phone's clock is never trusted

A phone's clock is whatever the user or the network set it to; a field test with a phone 20 s off would report
every delivery 20 s wrong, in either direction.

* Every journal line carries the wall clock (for the reader's orientation), the milliseconds since the phone
  started (`elapsedRealtime`, sleep included) and the number of that start (`BOOT_COUNT`; `x` when unreadable).
* At every "share" and every "send to the server" the app measures the server's time: it reads the phone's
  count, makes one empty `POST /staff/alerts/receipts`, reads the count again. The server's time comes from
  **`data.server_time`** of the answer when the server sends it (asked for in "Server contract"), else from the
  answer's HTTP **`Date` header**. The shared result says which (`clock_source=server_time|date_header`).
* From that, each receipt of the same start gets the server's time
  (`server_time − (count_now − count_at_receipt)`); the delay is that minus `sent_at`. The wall clock takes no
  part. The result prints `clock_offset_ms` (phone minus server) and `clock_uncertainty_ms`.
* Uncertainty: half the round trip, and with the `Date` header half a second more (it has whole seconds: the
  time is taken as the middle of that second). A delay that comes out negative within the uncertainty counts
  as 0; a more negative one, a receipt of an earlier start of the phone, a phone that cannot say its start, or
  no measurement at all (signed out, no connection) is **`clock_suspect`** and is in no "within" number.
* What goes to the server says which clock it is: each item has `clock: "corrected" | "phone"`, and
  `received_at` is the server's own time only for `corrected`.

These three are choices made here, not in the plan: the middle-of-the-second reading of the `Date` header, zero
for a small negative delay, and the `clock` field of the receipts item (plan 6.2 lists the item without it).

## Push token

The token is uploaded at every app start (changed or not), when the app comes back to the screen if it is not
the one the server was last given, and on Firebase's own event while the app is open (`TokenSync`).

**For wave H1.** A token that Firebase replaces while the app is closed stays unknown to the server until the
next start: no Dart runs for a push, and Kotlin has no session to call the server with. How the server notices:
the send to the old token fails (`UNREGISTERED`), the server drops the token and clears the device's
`alert_ready_at`; the shop's "who gets the alarm" list then shows that phone as not ready, and the next start of
the app uploads the new token and sets it again. H1 should (a) show "this phone is not ready" from
`alert_ready_at` on the owner's other devices and in the web panel, and (b) decide whether Kotlin's
`onNewToken` should keep a "token changed" mark that posts a visible "open the app" notification.

## Server contract (for H0-S0)

What the phone side relies on. Anything else in a payload is ignored.

* **`alert_id`**: a decimal number, never reused inside one environment (the phone remembers a stopped alert
  for as long as the sign-in lasts). The phone reads up to 40 characters of `[A-Za-z0-9_-]`, but only a decimal
  id becomes a receipt for the server. `test` (the word) is reserved.
* **`ring`**: `seq` starts at 1 and grows strictly for the whole life of the alert, the same number for every
  device (the phone drops `seq <=` the last one it saw; "repeats that never arrived" is counted from the gaps).
* **`test`**: `seq` is the epoch time in milliseconds, with `sent_at`; no `stop` follows. Only a `seq` equal to
  the last one is dropped as a duplicate, so two tests never hide each other. Its `alert_id` is the test's own.
* **Times**: ISO-8601 with a zone (`Z` or an offset), e.g. `2027-01-15T08:00:15.250Z`. A `sent_at` without a
  zone is ignored and its ring is never timed.
* **Limits** (`AlertPayload`): `seq` 1 to 15 digits; `title` 120 characters and `body` 240 (longer text is
  cut, control characters become spaces); `order_uuid` a UUID; `kind` and `reason` lower-case words of at most
  32 letters and `_`; `sent_at` at most 40 characters; at most 64 fields and 8192 characters in all. A payload
  outside them, or without a readable `alert_id`/`seq`, is journalled `bad` and shown as a quiet notification,
  never rung; an `event` the build does not know is `unknown`, handled the same way.
* **FCM**: data-only (no `notification` block), Android priority `HIGH`, **no collapse key** (two alerts must
  not replace each other in FCM's queue), `android.ttl = 30s` (plan 4.2).
* **`stop`** goes to every device that got a ring of that alert, also to the one that answered.
* **`POST /staff/alerts/receipts`**: idempotent per (device, alert, seq); an **empty `items` list is allowed**
  (the app sends one to report `channel_enabled` and to ask the time); an item of an alert the server does not
  know is skipped, the batch does not fail; at most 50 items. Each item:
  `{alert_id, seq, received_at, clock, shown, priority, dnd}`, `clock` = `corrected` (server time) or `phone`
  (the phone's wall clock: not to be used for a delivery time). The answer should carry
  **`data.server_time`** (ISO-8601 with zone and milliseconds); without it the phone uses the `Date` header and
  is half a second less sure.
* **`channel_enabled`** is `false` when the alarm cannot *ring*: notifications or the channel off, the channel
  lowered below default importance, or its sound removed.
* **`DeviceApp::PARTNER`**: the sign-in sends the partner app's device type; the backend enum has no such value
  yet.

## No Flutter engine in a cold process

## No Flutter engine in a cold process

What is proved here (tests):

* `android/app/src/main/AndroidManifest.xml` removes the plugin's `FlutterFirebaseMessagingService` and sets
  `firebase_messaging_background_handler_enabled = false`: the plugin's receiver then never starts its background
  service, the only place where the plugin creates an engine (`FlutterFirebaseMessagingBackgroundGate`).
* No Dart file calls `onBackgroundMessage` or declares a `vm:entry-point` (`test/app_test.dart`).
* No file of `alert/` except `AlertChannel.kt` names a Flutter class, apart from the parent class of
  `AlertMessagingService`; nothing but the activity reaches `AlertChannel` (`test/app_test.dart`).
* The application class is the default one (`${applicationName}`), which creates no engine.

What a phone proves (the `cold_engine` row): every receipt carries `flutter=0|1`, read from `/proc/self/maps`
(`libflutter.so` mapped or not). Procedure:

1. Install the field-test APK, sign in, open the field-test screen once, then swipe the app away from recents.
2. `adb shell pidof uz.rizqim.partner` prints nothing.
3. Send an alert (`php artisan alerts:field-test <device_uuid>`, or one message from the Firebase console to the
   token with `type=order_alert, event=test, seq=<n>`).
4. While it rings: `adb shell "grep -c libflutter.so /proc/$(pidof uz.rizqim.partner)/maps"` prints `0`, and
   `adb logcat -d | grep -i "flutter"` shows no engine start for the new pid.
5. Open the app: the counter "Flutter dvigatelisiz / dvigatel bilan" shows the push in the first number; the
   shared result has `engine_absent=1`.

## What only a phone can prove (field test H0-T)

1. That the alarm is heard at all: `rang` in the journal means the notification was posted on a channel that
   rings at a volume above zero (or V2's player reported that it plays), not that a speaker made a sound. A
   person notes it.
2. Silent and vibrate mode: the alarm channel sounds, on each vendor's system; what the ordinary channel does.
3. Do Not Disturb: silent with the app's check; what the system does with the check off (does `CATEGORY_ALARM` /
   `USAGE_ALARM` get through each vendor's default exceptions?).
4. `FLAG_INSISTENT` on HyperOS, One UI, HiOS/XOS: does the 28 s sound really repeat, and does re-posting every
   30 s restart it or leave a gap? Does notification cooldown (Android 15+) lower it?
5. Delivery with the app swiped away, after 8 h of Doze, in battery saver, after a reboot without opening the
   app, and in the `rare` bucket on Android 12 and older: the numbers of table 4.8, with `priority` per receipt.
6. A force-stopped app (vendor "clean" buttons often force-stop): expected to receive nothing until opened; the
   vendor guide is the only remedy.
7. V2: that `startForegroundService` from `onMessageReceived` is allowed on Android 12-16 with a high-priority
   message, that the sound plays on the alarm stream from a cold process, that a second repeat inside the first
   40 s keeps playing, and what `onTimeout` does if repeats keep one service alive for 3 minutes.
8. The lock screen: the notification is visible whole without `USE_FULL_SCREEN_INTENT`, also on Xiaomi with the
   app's switches at factory state; a tap opens the app.
9. `stop` in Doze within 5 s; without it the ring ends by itself within 75 s (30 s TTL + 45 s timeout).
10. The phone clock moved an hour either way: no change (proved in unit tests; confirmed on the phone).
11. That the name-based sound Uri resolves in a release build on every vendor's system, and that the channel is
    created with the app's sound before the first push when the app was never opened after install (the channels
    are created by the first push too).
12. The ring itself: loud enough in a kitchen on a cheap phone speaker, and not mistaken for a message tone.

### The reviewer's questions that only a phone answers

Each is a row of the field-test screen (the name in brackets is what the shared result carries).

13. Two orders at once in V1 (`two_orders`): both notifications are insistent on one channel. Does stopping one
    silence the other until its next repeat, or does the other keep sounding?
14. The power key or a volume key during a ring (`keys`): does it silence the insistent sound for good, until
    the repeat, or not at all; and V2's player?
15. An alert during a phone call (`in_call`): V1 (what does the system play: nothing, a beep, the full sound in
    the ear?); V2 must stay silent with the notification and vibration (journal `silent_call`).
16. After a reboot (`reboot_locked`): before the first unlock (does FCM deliver at all; the journal is in
    credential-protected storage) and after it without opening the app.
17. V2 from deep Doze (`v2_doze`): the service starts, the wake lock holds, the sound runs its 40 s.
18. Silencing V2 by hand (`v2_silence`): a tap on the service notification, a swipe of the alert, opening the
    app; then the next repeat rings again. Journal: `v2_silenced`.
19. The channel lowered, its sound removed, or the alarm volume at 0 (`channel_lowered`): the journal must say
    `inaudible`, the screen "cannot ring", and the server `channel_enabled=false`; compare with the ear.
20. An update of the app over an existing channel (`app_update`): the channel keeps the user's settings and
    the sound still resolves.
21. Headphones and Bluetooth (`headphones`): where the alarm stream goes (speaker too, or only the ear?).
22. A phone with its time 20 s off, either way (`clock_20s`): the shared result must show
    `clock_offset_ms` near ±20000 and the same delays as a phone on time.
23. Notifications refused with V2 on (`permission_v2`): sound without anything visible? The journal must not
    count it as `rang`.
24. A rotated token (`token_rotated`): clear the app's Google Play services data or reinstall, do not open the
    app; what the server sees, and that the next start repairs it.

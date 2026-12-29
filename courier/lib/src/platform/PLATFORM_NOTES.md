# Courier app: platform notes (wave K1-A4)

Written 2026-12-27. Every web page below was read on that day. "Source" means the code of the package version
pinned in `pubspec.lock` was read, not its documentation. "Phone" marks what only a real device can answer; nothing
here was tried on a device.

Entry point: `courier_platform.dart` (`PlatformScope.of(context)`; tests: `CourierPlatform.fake()`).

## Permissions

- Order on the screen: notifications, precise location, battery. The explanation comes first, the system dialog only
  after a tap, and "Continue" is always enabled.
- Location is asked "while in use" only (docs/PHASE7_PLAN.md, section 4). `ACCESS_BACKGROUND_LOCATION` is not
  declared: a foreground service of type `location` started while the app is visible keeps the access.
  https://developer.android.com/develop/sensors-and-location/location/permissions
- Battery: the system's list (`ACTION_IGNORE_BATTERY_OPTIMIZATION_SETTINGS`), which needs no permission.
  `REQUEST_IGNORE_BATTERY_OPTIMIZATIONS` is not declared.
  https://developer.android.com/reference/android/provider/Settings
- Refusing a dialog more than once is final; the system may take permissions of an unused app back.
  https://developer.android.com/training/permissions/requesting
- Android 13+: notifications are off for a new install; swiping the dialog away changes nothing.
  https://developer.android.com/develop/ui/views/notifications/notification-permission
- Source, permission_handler_android 14.2.1:
  - reading a status never answers "permanently denied", only a request does. So `PermissionFlow` remembers it
    (`blocked.<kind>`) until the permission is granted; without that the button would ask into nothing;
  - with approximate location only, the status reads "denied" while the request answers "granted". So "approximate"
    is read from the app's own Kotlin code;
  - below Android 13 a request with notifications off is refused without a dialog. So the button opens the settings.
- "Not asked yet" and "taken back" are told apart by marks in preferences; the system does not report them.

## Offers channel

- `courier_offers_v1`: high importance, `res/raw/courier_offer.wav`, alarm stream, vibration. Sound and importance of
  an existing channel cannot be changed by the app: a new sound is a new id (`_v2`), here and on the server.
- The sound is the output of `tool/make_offer_ring.py` (standard library only, no recorded material);
  `--check` compares the file in the repository with a fresh run.
- "Can ring" (`OfferGate.check`) = notifications on for the app + the channel exists, importance at least 3, has a
  sound. Do Not Disturb, alarm volume 0 and push off are warnings. An unreadable phone gives `null`: the field
  `notifications_enabled` is left out and the server does not refuse.
- Source, flutter_local_notifications 23.2.0: a channel whose sound was set to "None" reads `playSound == false`.

## Push

- App in front: the library shows nothing, the app shows the notification. Background or killed: the library shows
  the message's `notification` block, and `data` arrives with the tap.
  https://firebase.google.com/docs/cloud-messaging/android/receive
- No Dart background handler, and the manifest switches that path off: no Flutter engine starts for a push.
- Source (bytecode), firebase-messaging 25.0.1: the library posts with id 0 and the message's `tag`; without a tag it
  is `FCM-Notification:<uptime>`. The app posts with id 0 and `delivery-<delivery_uuid>`, so with the same tag from
  the server either one replaces the other. A different tag that contains the uuid is still cleared.
- An offer shown by the app has a time limit. One shown by the library has none: it goes when the server's `released`
  push replaces it (same tag), or when the app opens and calls `push.clearEnded(readLive)`.
- What the server has to do for this: `tag` = `delivery-<delivery_uuid>` on every push about a delivery (`FcmClient`
  sends the collapse key as the tag), `released` to the courier whose offer ended, channel `courier_offers_v1` for
  `offer` and `assigned`, a TTL no longer than the offer, texts with the order number and the branch only.
- Notifications are public on the lock screen. The app's code never puts a delivery's data in one, but a text the
  server wrote is shown as it is.
- Possible: killed after a tap and reopened from the launcher with the old intent, the same tap may be read again
  (phone question 9).

## Token

- Sent at every start, on Firebase's event, after a sign-in, and on resume when it changed.
- A token Firebase replaces while the app is closed is unknown to the server until the app is opened: no Dart code
  runs for it.

## Links

| App | With a point | Address only |
| --- | --- | --- |
| Yandex Navigator | `yandexnavi://build_route_on_map?lat_to=..&lon_to=..` | `yandexnavi://map_search?text=..` |
| Yandex Maps | `yandexmaps://maps.yandex.ru/?rtext=~lat,lon&rtt=auto` | `yandexmaps://maps.yandex.ru/?text=..` |
| 2GIS | `dgis://2gis.ru/routeSearch/rsType/car/to/lon,lat/go` (longitude first) | `dgis://2gis.ru/search/..` |
| Google Maps | `google.navigation:q=lat,lng&mode=d` | `google.navigation:q=..&mode=d` |
| any map | `geo:0,0?q=lat,lng(label)` | `geo:0,0?q=..` |
| browser | `https://www.google.com/maps/dir/?api=1&destination=lat,lng` | the same with the text |

- Yandex Navigator, both links: https://yandex.ru/dev/yandex-apps-launch/navigator/doc/concepts/navigator-url-params-docpage/
- Yandex Maps, `rtext`, `rtt`, `text`: https://yandex.com/dev/yandex-apps-launch-maps/doc/en/concepts/yandexmaps-android-app.md
  The page does not say that the start may be empty (`~lat,lon`): phone question 5.
- 2GIS: https://help.2gis.ru/question/razrabotchikam-zapusk-mobilnogo-prilozheniya-2gis
- Google Maps: https://developer.android.com/guide/components/google-maps-intents
- **Limit without a key.** Yandex counts links that open Navigator or Maps: 5 per phone in 24 hours, over all apps.
  After that the link opens Yandex's web page in the browser, not the app. A link signed with a key (`client` +
  `signature`, RSA over SHA-256) is not counted. A courier passes 5 orders in most shifts.
  https://yandex.ru/dev/navigator/doc/ru/concepts/navigator-commercial-use.md ,
  https://yandex.com/dev/yandex-apps-launch-maps/doc/en/concepts/yandexmaps-commercial-use ,
  https://yandex.ru/dev/navigator/doc/ru/concepts/navigator-commercial-use-signature.md
  The links are not signed now. A private key inside the APK can be taken out of it, so the signature belongs on the
  server. How a key is obtained and its price are not on these pages: a question for the owner.
- `canLaunchUrl` answers false for a scheme missing from the manifest's `<queries>` (Android 11+);
  `test/android_platform_test.dart` compares the two lists.

## Private screens

- `CourierRoute(private: true)` wraps the screen in `PrivateScreen`; `PrivateScreens` counts them and tells
  `DeviceChannel.kt` (`secureScreen`), which sets or clears `FLAG_SECURE` on the window. Anything but a plain `false`
  keeps the window private (`PrivateWindow.kt`).

## Location: what Google Play asks for

Read on 2026-12-28. The page is `features/onboarding/location_page.dart`; a test holds its words in three languages.

- **The explanation** (prominent disclosure) is inside the app, in normal use, not only in the privacy policy; it comes
  immediately before the system's dialog; it says what is collected, what for and with whom it is shared; it has the word
  "location" and "even when the app is closed or not in use".
  https://support.google.com/googleplay/android-developer/answer/10144311 ,
  https://support.google.com/googleplay/android-developer/answer/11150561 ,
  https://support.google.com/googleplay/android-developer/answer/9799150
- **The consent** is a deliberate tap. Back, home or a tap outside is not one; nothing disappears by itself; there is a way
  to refuse; nothing is collected before it; the app goes on without it. "Agree" is better than "Allow", which reads
  like the system's own dialog.
- **The foreground service** continues what the person started and ends when it is done. In Play Console the owner declares
  `FOREGROUND_SERVICE_LOCATION`: what it does, what breaks without it, a video of the way to it, and the use case
  "Background Location Updates: User-initiated location sharing".
  https://support.google.com/googleplay/android-developer/answer/13392821 ,
  https://developer.android.com/develop/background-work/services/fgs/service-types
- **From 2027-01-27**, for apps that target Android 17 (API 37) or newer: an app that asks for `ACCESS_FINE_LOCATION`
  needs a declaration in Play Console. This app targets 36.
  https://support.google.com/googleplay/android-developer/answer/16926792 ,
  https://support.google.com/googleplay/android-developer/answer/16558241
- `ACCESS_BACKGROUND_LOCATION` is not declared, so its own review does not apply.

## Makers' autostart pages

`DeviceRules.autostartPages` names activities of Xiaomi, Tecno/Infinix and Huawei that no maker documents. They may move
with any update, so each is tried in turn and the app's own page in the settings opens when none is there.

## Only a phone can answer

1. Does the channel play `courier_offer.wav` on the alarm stream, and is it loud enough from a pocket? Nobody has
   listened to the sound yet; it was checked by numbers.
2. Does the app's notification replace the library's with the same tag (expected from the bytecode)?
3. Does a tap on a library notification open the right order with the app killed?
4. Does a push arrive after a force stop, and with the battery savers of Xiaomi, Huawei, Samsung?
5. Each link above, with and without a point; Yandex Maps with an empty start; what the sixth Yandex link does.
6. Do the battery list and the channel page open on vendor systems?
7. Does the in-app ring sound in silent mode and under Do Not Disturb, stay quiet during a call, and stop when the
   app is closed?
8. After the person sets the channel's sound to "None", does the check say "channelSilent"?
9. Tap a push, kill the app, open it from the launcher: does the old order open again?
10. Which of the makers' autostart pages open, and do the steps on the phone page match the menus?
11. What the location service does: `docs/COURIER_FIELD_TEST.md`, section 10.
12. Is a screenshot of an order refused, is the order blank in the list of recent apps, and does the list of orders
    allow a screenshot again?

package uz.rizqim.partner.alert

import com.google.firebase.messaging.RemoteMessage
import io.flutter.plugins.firebase.messaging.FlutterFirebaseMessagingService

/**
 * The app's messaging service (docs/PHASE8_PLAN.md 4.2 "Q2"): it takes the place of the plugin's service in the
 * manifest and handles `type = order_alert` in Kotlin, at once, in whatever process the push started. No Dart code
 * and no Flutter engine is involved: nothing in this package's alert path names an engine class, and the plugin's
 * own way of starting one for a background message is switched off in the manifest
 * (`firebase_messaging_background_handler_enabled = false`).
 *
 * The parent is the plugin's service, so token and registration callbacks keep reaching the Dart side when the app
 * is open. Its `onMessageReceived` is empty: the plugin hands messages to Dart from its broadcast receiver, which
 * stays in the manifest and delivers to a running app only.
 */
class AlertMessagingService : FlutterFirebaseMessagingService() {
    override fun onMessageReceived(remoteMessage: RemoteMessage) {
        try {
            AlertRuntime.handler(applicationContext).handle(
                remoteMessage.data,
                priority(remoteMessage.priority),
                priority(remoteMessage.originalPriority),
                "fcm",
            )
        } catch (_: Throwable) {
            // a push never crashes the service; AlertHandler has journalled what it could
        }
        super.onMessageReceived(remoteMessage)
    }

    private fun priority(value: Int): PushPriority = when (value) {
        RemoteMessage.PRIORITY_HIGH -> PushPriority.HIGH
        RemoteMessage.PRIORITY_NORMAL -> PushPriority.NORMAL
        else -> PushPriority.UNKNOWN
    }
}

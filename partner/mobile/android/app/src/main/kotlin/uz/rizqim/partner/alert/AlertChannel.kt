package uz.rizqim.partner.alert

import android.app.Activity
import android.content.ActivityNotFoundException
import android.content.Context
import android.content.Intent
import android.media.AudioManager
import android.net.Uri
import android.os.Build
import android.os.Handler
import android.os.Looper
import android.os.PowerManager
import android.provider.Settings
import io.flutter.plugin.common.BinaryMessenger
import io.flutter.plugin.common.MethodCall
import io.flutter.plugin.common.MethodChannel
import java.util.concurrent.TimeUnit

/**
 * The Dart side's door to the alert module (`lib/src/platform/alert_platform.dart`). The only file of this package
 * that names a Flutter class, and only an activity creates it: the alert path itself (the messaging service, the
 * handler, the notifier, the fallback service) never comes through here and works with no engine at all.
 */
class AlertChannel(private val activity: Activity) : MethodChannel.MethodCallHandler {
    private val app: Context = activity.applicationContext
    private val main = Handler(Looper.getMainLooper())
    private var channel: MethodChannel? = null

    private val listener = object : AlertRuntime.Listener {
        override fun alert(message: AlertMessage) = tell(
            "alert",
            when (message) {
                is AlertMessage.Ring -> mapOf(
                    "event" to "ring",
                    "alertId" to message.alertId,
                    "seq" to message.seq,
                    "orderUuid" to message.orderUuid,
                    "storeId" to message.storeId,
                    "title" to message.title,
                    "body" to message.body,
                )
                is AlertMessage.Stop -> mapOf("event" to "stop", "alertId" to message.alertId, "body" to message.body)
                is AlertMessage.Test -> mapOf("event" to "test", "alertId" to AlertPayload.TEST_ID, "seq" to message.seq)
            },
        )

        override fun ringing(state: String) = tell("ringing", state)
    }

    fun attach(messenger: BinaryMessenger) {
        channel = MethodChannel(messenger, NAME).also { it.setMethodCallHandler(this) }
        AlertRuntime.listener = listener
    }

    /** The engine goes away. */
    fun detach() {
        if (AlertRuntime.listener === listener) AlertRuntime.listener = null
        channel?.setMethodCallHandler(null)
        channel = null
    }

    private fun tell(method: String, value: Any) {
        main.post { channel?.invokeMethod(method, value) }
    }

    /** A notification was tapped while the app was running: tell Dart at once (it may also ask with `takeOpened`). */
    fun notifyOpened() {
        val alert = opened ?: return
        channel?.invokeMethod("opened", alert)
    }

    override fun onMethodCall(call: MethodCall, result: MethodChannel.Result) {
        try {
            when (call.method) {
                "status" -> offMain(result) { status() }
                "setMode" -> {
                    val settings = AlertSettings(app)
                    call.argument<String>("path")?.let { settings.path = it }
                    call.argument<String>("v2")?.let { settings.v2Mode = it }
                    call.argument<Boolean>("dndCheck")?.let { settings.dndCheck = it }
                    result.success(null)
                }
                "setInAppRinger" -> {
                    val ready = call.arguments == true
                    AppFront.inAppRinger = ready
                    offMain(result) {
                        val handler = AlertRuntime.handler(app)
                        if (ready) handler.windowReady() else handler.appLeft()
                        handler.inAppState()
                    }
                }
                "ring" -> {
                    val ring = call.argument<List<Map<String, Any?>>>("ring").orEmpty().mapNotNull {
                        AlertPayload.listed(
                            it["alertId"] as? String,
                            it["orderUuid"] as? String,
                            it["storeId"] as? String,
                            it["title"] as? String,
                            it["body"] as? String,
                        )
                    }
                    val quiet = call.argument<List<String>>("quiet").orEmpty()
                    offMain(result) { AlertRuntime.handler(app).list(ring, quiet) }
                }
                "closed" -> {
                    val alertId = call.argument<String>("alertId").orEmpty()
                    val known = call.argument<Boolean>("known") == true
                    offMain(result) {
                        if (alertId.isNotEmpty()) AlertRuntime.handler(app).closed(alertId, known)
                        null
                    }
                }
                "signedIn" -> {
                    val value = call.arguments != false
                    offMain(result) {
                        AlertRuntime.handler(app).signedIn(value)
                        null
                    }
                }
                "receipts" -> offMain(result) { AlertRuntime.log(app).read() }
                "clearReceipts" -> offMain(result) {
                    AlertRuntime.log(app).clear()
                    null
                }
                "dropReceipts" -> {
                    val count = call.argument<Int>("count") ?: 0
                    offMain(result) {
                        AlertRuntime.log(app).removeFirst(count)
                        null
                    }
                }
                "mute" -> {
                    val alertId = call.argument<String>("alertId").orEmpty()
                    offMain(result) {
                        // the notification stays, without its sound (AlertHandler.mute)
                        if (alertId.isNotEmpty()) AlertRuntime.handler(app).mute(alertId)
                        null
                    }
                }
                "clock" -> offMain(result) {
                    val stamp = AlertRuntime.stamp(app)
                    mapOf("wall" to stamp.wall, "sinceBoot" to stamp.sinceBoot, "boot" to stamp.boot)
                }
                "setServer" -> {
                    // every start: the seen store of another server's alerts is dropped
                    val server = call.argument<String>("server").orEmpty()
                    offMain(result) {
                        AlertRuntime.handler(app).server(server)
                        null
                    }
                }
                "forget" -> offMain(result) {
                    // sign-in and sign-out
                    AlertRuntime.handler(app).forget()
                    null
                }
                "simulate" -> {
                    // A ring made on the phone itself, through the very code a push takes; journalled as `local`
                    val data = HashMap<String, String?>()
                    call.argument<Map<Any?, Any?>>("data")?.forEach { (key, value) ->
                        if (key is String) data[key] = value as? String
                    }
                    val delay = (call.argument<Int>("delayMs") ?: 0).coerceIn(0, 120_000)
                    AlertRuntime.io.schedule(
                        { AlertRuntime.handler(app).handle(data, PushPriority.HIGH, PushPriority.HIGH, SOURCE_LOCAL) },
                        delay.toLong(),
                        TimeUnit.MILLISECONDS,
                    )
                    result.success(null)
                }
                "takeOpened" -> {
                    result.success(opened)
                    opened = null
                }
                "share" -> result.success(share(call.argument<String>("text").orEmpty(), call.argument<String>("subject")))
                "openNotificationSettings" -> result.success(openNotificationSettings(call.argument<String>("channel")))
                "openBatterySettings" -> result.success(openBatterySettings())
                "openAppSettings" -> result.success(openAppSettings())
                "openSoundSettings" -> result.success(launch(Intent(Settings.ACTION_SOUND_SETTINGS)))
                "openDndSettings" -> result.success(
                    launch(Intent(Settings.ACTION_ZEN_MODE_PRIORITY_SETTINGS)) ||
                        launch(Intent(Settings.ACTION_SOUND_SETTINGS)),
                )
                else -> result.notImplemented()
            }
        } catch (e: RuntimeException) {
            // never the message: it may hold a path
            result.error("alert_channel", e.javaClass.simpleName, null)
        }
    }

    /** Runs [work] off the main thread (file and system-service work) and answers on it. */
    private fun offMain(result: MethodChannel.Result, work: () -> Any?) {
        AlertRuntime.io.execute {
            try {
                val value = work()
                main.post { result.success(value) }
            } catch (e: RuntimeException) {
                main.post { result.error("alert_channel", e.javaClass.simpleName, null) }
            }
        }
    }

    private fun status(): Map<String, Any?> {
        val notifier = AlertNotifier(app)
        notifier.ensureChannels()
        val settings = AlertSettings(app)
        val audio = app.getSystemService(Context.AUDIO_SERVICE) as AudioManager
        val power = app.getSystemService(Context.POWER_SERVICE) as PowerManager
        val filter = notifier.interruptionFilter()
        return mapOf(
            "notificationsEnabled" to notifier.notificationsEnabled(),
            "interruptionFilter" to filter,
            "dnd" to AlertModels.isDnd(filter),
            "channels" to mapOf(
                "alarm" to notifier.channelState(AlertNotifier.CHANNEL_ALARM),
                "plain" to notifier.channelState(AlertNotifier.CHANNEL_PLAIN),
                "service" to notifier.channelState(AlertNotifier.CHANNEL_SERVICE),
                "info" to notifier.channelState(AlertNotifier.CHANNEL_INFO),
            ),
            "fieldTest" to settings.fieldTest,
            "path" to settings.path,
            "v2Mode" to settings.v2Mode,
            "v2" to settings.v2,
            "dndCheck" to settings.dndCheck,
            // the alarm path is as loud as the alarm volume: at zero the alarm is silent whatever the mode
            "alarmVolume" to audio.getStreamVolume(AudioManager.STREAM_ALARM),
            "alarmVolumeMax" to audio.getStreamMaxVolume(AudioManager.STREAM_ALARM),
            "notificationVolume" to audio.getStreamVolume(AudioManager.STREAM_NOTIFICATION),
            // 0 silent, 1 vibrate, 2 normal
            "ringerMode" to audio.ringerMode,
            "manufacturer" to Build.MANUFACTURER,
            "model" to Build.MODEL,
            "sdk" to Build.VERSION.SDK_INT,
            "release" to Build.VERSION.RELEASE,
            "batteryUnrestricted" to power.isIgnoringBatteryOptimizations(app.packageName),
            "powerSave" to power.isPowerSaveMode,
            "inCall" to RingService.inCall(audio),
            "inAppRinger" to AppFront.inAppRinger,
        )
    }

    private fun share(text: String, subject: String?): Boolean {
        val send = Intent(Intent.ACTION_SEND).setType("text/plain").putExtra(Intent.EXTRA_TEXT, text)
        if (subject != null) send.putExtra(Intent.EXTRA_SUBJECT, subject)
        return launch(Intent.createChooser(send, subject))
    }

    /** The system page of one channel (its sound, lock screen and importance switches), or of the app's notifications. */
    private fun openNotificationSettings(channel: String?): Boolean {
        val id = when (channel) {
            "alarm" -> AlertNotifier.CHANNEL_ALARM
            "plain" -> AlertNotifier.CHANNEL_PLAIN
            "service" -> AlertNotifier.CHANNEL_SERVICE
            "info" -> AlertNotifier.CHANNEL_INFO
            else -> null
        }
        val appPage = Intent(Settings.ACTION_APP_NOTIFICATION_SETTINGS).putExtra(Settings.EXTRA_APP_PACKAGE, app.packageName)
        if (id == null) return launch(appPage)
        val channelPage = Intent(Settings.ACTION_CHANNEL_NOTIFICATION_SETTINGS)
            .putExtra(Settings.EXTRA_APP_PACKAGE, app.packageName)
            .putExtra(Settings.EXTRA_CHANNEL_ID, id)
        return launch(channelPage) || launch(appPage)
    }

    /**
     * The system's battery optimisation list: the user switches the app to "unrestricted" there themselves.
     * REQUEST_IGNORE_BATTERY_OPTIMIZATIONS is not declared (docs/PHASE8_PLAN.md section 3), so there is no direct
     * prompt; the app's own settings page is the fallback.
     */
    private fun openBatterySettings(): Boolean =
        launch(Intent(Settings.ACTION_IGNORE_BATTERY_OPTIMIZATION_SETTINGS)) ||
            openAppSettings()

    /**
     * The system's page about this app. The battery and autostart switches of the vendors are on it or one step from
     * it; their own pages have no documented address, so the app opens none of them (ALERT_NOTES.md, "Maker guides").
     */
    private fun openAppSettings(): Boolean =
        launch(Intent(Settings.ACTION_APPLICATION_DETAILS_SETTINGS, Uri.fromParts("package", app.packageName, null)))

    private fun launch(intent: Intent): Boolean = try {
        activity.startActivity(intent)
        true
    } catch (_: ActivityNotFoundException) {
        false
    } catch (_: SecurityException) {
        false
    }

    companion object {
        private const val NAME = "uz.rizqim.partner/alert"

        /** The alert whose notification was tapped last, until Dart takes it. Ids only. */
        @Volatile
        private var opened: Map<String, String>? = null

        /**
         * Remembers the alert of [intent] when it comes from one of our notifications, once: [restored] (the
         * activity was recreated) and an intent the system replays from the recents are not a new tap. The extras
         * are read with the payload's patterns ([AlertPayload.opened]); the intent is then marked as taken.
         */
        fun remember(intent: Intent?, restored: Boolean) {
            if (intent == null) return
            val replayed = restored ||
                intent.flags and Intent.FLAG_ACTIVITY_LAUNCHED_FROM_HISTORY != 0 ||
                intent.getBooleanExtra(EXTRA_TAKEN, false)
            val alert = AlertPayload.opened(
                intent.action,
                intent.getStringExtra(AlertNotifier.EXTRA_ALERT_ID),
                intent.getStringExtra(AlertNotifier.EXTRA_EVENT),
                intent.getStringExtra(AlertNotifier.EXTRA_ORDER_UUID),
                intent.getStringExtra(AlertNotifier.EXTRA_STORE_ID),
                replayed,
            ) ?: return
            intent.putExtra(EXTRA_TAKEN, true)
            opened = alert
        }

        private const val EXTRA_TAKEN = "taken"
    }
}

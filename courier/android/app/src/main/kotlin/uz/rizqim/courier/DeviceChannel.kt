package uz.rizqim.courier

import android.app.Activity
import android.app.NotificationManager
import android.content.ActivityNotFoundException
import android.content.Context
import android.content.Intent
import android.media.AudioAttributes
import android.media.AudioManager
import android.media.MediaPlayer
import android.net.Uri
import android.os.Build
import android.os.Handler
import android.os.Looper
import android.os.PowerManager
import android.provider.Settings
import android.view.WindowManager
import io.flutter.plugin.common.BinaryMessenger
import io.flutter.plugin.common.MethodCall
import io.flutter.plugin.common.MethodChannel
import uz.rizqim.courier.device.DeviceRules
import uz.rizqim.courier.device.PrivateWindow

/**
 * What the Dart side needs of the phone and no plugin of the app gives (`lib/src/platform/device_settings.dart`):
 * the battery exception and its system page, the switch of location, the maker's autostart page, the notification pages of the app and of one channel, the interruption
 * filter and the alarm volume, whether location is approximate only, the looping ring of an offer shown while the app
 * is in front, and no screenshots of the screens with a customer or money.
 *
 * Nothing here needs a permission the manifest does not already have, and nothing here posts a notification: the
 * channels and the notifications are made in Dart (flutter_local_notifications) and by the push library.
 */
class DeviceChannel(private val activity: Activity) : MethodChannel.MethodCallHandler {
    private val main = Handler(Looper.getMainLooper())
    private var player: MediaPlayer? = null
    private val ringEnd = Runnable { ringStop() }
    private val privateWindow = PrivateWindow { on ->
        // Called on the main thread, as every method call is
        if (on) {
            activity.window.addFlags(WindowManager.LayoutParams.FLAG_SECURE)
        } else {
            activity.window.clearFlags(WindowManager.LayoutParams.FLAG_SECURE)
        }
    }

    fun attach(messenger: BinaryMessenger) {
        MethodChannel(messenger, NAME).setMethodCallHandler(this)
    }

    /** The activity is going away: a ring must not outlive the screen that started it. */
    fun release() = ringStop()

    override fun onMethodCall(call: MethodCall, result: MethodChannel.Result) {
        try {
            when (call.method) {
                "batteryExempt" -> result.success(batteryExempt())
                "openBatterySettings" -> result.success(openBatterySettings())
                "openLocationSettings" -> result.success(launch(Intent(Settings.ACTION_LOCATION_SOURCE_SETTINGS)))
                "openAutostartSettings" -> result.success(openAutostartSettings())
                "openNotificationSettings" -> result.success(openNotificationSettings(call.argument<String>("channelId")))
                "soundState" -> result.success(soundState())
                "locationApproximate" -> result.success(LocationService.hasCoarseOnly(activity))
                // Android 13+: the notification permission has a dialog; before that only the settings page
                "notificationDialog" -> result.success(Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU)
                "ringStart" -> result.success(ringStart((call.argument<Number>("maxMs") ?: DeviceRules.RING_DEFAULT_MS).toLong()))
                "ringStop" -> {
                    ringStop()
                    result.success(null)
                }
                "secureScreen" -> {
                    privateWindow.ask(call.argument<Any>("on"))
                    result.success(null)
                }
                else -> result.notImplemented()
            }
        } catch (e: RuntimeException) {
            // never the message: it may hold a path
            result.error("device_channel", e.javaClass.simpleName, null)
        }
    }

    private fun batteryExempt(): Boolean {
        val power = activity.getSystemService(Context.POWER_SERVICE) as PowerManager
        return power.isIgnoringBatteryOptimizations(activity.packageName)
    }

    /**
     * The system's battery optimisation list (docs/PHASE7_PLAN.md section 4): the courier switches the app to
     * "unrestricted" there themselves. REQUEST_IGNORE_BATTERY_OPTIMIZATIONS is not declared, so the direct prompt
     * is not used; the app's own settings page is the fallback.
     */
    private fun openBatterySettings(): Boolean =
        launch(Intent(Settings.ACTION_IGNORE_BATTERY_OPTIMIZATION_SETTINGS)) || openAppDetails()

    /** The maker's list of apps that may start by themselves, else the app's own page (battery and permissions). */
    private fun openAutostartSettings(): Boolean =
        DeviceRules.autostartPages(Build.MANUFACTURER).any { (app, page) -> launch(Intent().setClassName(app, page)) } ||
            openAppDetails()

    /** The page of one channel, else the app's notification page, else the app's details page. */
    private fun openNotificationSettings(channelId: String?): Boolean {
        if (DeviceRules.channelIdAllowed(channelId)) {
            val channel = Intent(Settings.ACTION_CHANNEL_NOTIFICATION_SETTINGS)
                .putExtra(Settings.EXTRA_APP_PACKAGE, activity.packageName)
                .putExtra(Settings.EXTRA_CHANNEL_ID, channelId)
            if (launch(channel)) return true
        }
        val app = Intent(Settings.ACTION_APP_NOTIFICATION_SETTINGS)
            .putExtra(Settings.EXTRA_APP_PACKAGE, activity.packageName)
        return launch(app) || openAppDetails()
    }

    private fun openAppDetails(): Boolean =
        launch(Intent(Settings.ACTION_APPLICATION_DETAILS_SETTINGS, Uri.fromParts("package", activity.packageName, null)))

    private fun soundState(): Map<String, Any?> {
        val notifications = activity.getSystemService(Context.NOTIFICATION_SERVICE) as NotificationManager
        val audio = activity.getSystemService(Context.AUDIO_SERVICE) as AudioManager
        return mapOf(
            // needs no permission; 0 = the value is unavailable
            "interruptionFilter" to notifications.currentInterruptionFilter,
            "alarmVolume" to audio.getStreamVolume(AudioManager.STREAM_ALARM),
            "alarmVolumeMax" to audio.getStreamMaxVolume(AudioManager.STREAM_ALARM),
        )
    }

    /**
     * Loops the offer ring on the alarm stream until [ringStop], at most [maxMs]. Not during a phone call: the
     * audio mode says whether one is ringing or on, and reading it needs no permission.
     */
    private fun ringStart(maxMs: Long): Boolean {
        val audio = activity.getSystemService(Context.AUDIO_SERVICE) as AudioManager
        if (DeviceRules.inCall(audio.mode)) return false
        main.removeCallbacks(ringEnd)
        if (player == null) {
            val attributes = AudioAttributes.Builder()
                .setUsage(AudioAttributes.USAGE_ALARM)
                .setContentType(AudioAttributes.CONTENT_TYPE_SONIFICATION)
                .build()
            val created = MediaPlayer.create(activity, R.raw.courier_offer, attributes, audio.generateAudioSessionId())
                ?: return false
            created.isLooping = true
            created.setOnErrorListener { _, _, _ ->
                ringStop()
                true
            }
            created.start()
            player = created
        }
        main.postDelayed(ringEnd, DeviceRules.ringLimit(maxMs))
        return true
    }

    private fun ringStop() {
        main.removeCallbacks(ringEnd)
        val current = player ?: return
        player = null
        try {
            current.stop()
        } catch (_: IllegalStateException) {
            // already stopped or never started
        }
        current.release()
    }

    private fun launch(intent: Intent): Boolean = try {
        activity.startActivity(intent)
        true
    } catch (_: ActivityNotFoundException) {
        false
    } catch (_: SecurityException) {
        false
    }

    private companion object {
        const val NAME = "uz.rizqim.courier/device"
    }
}

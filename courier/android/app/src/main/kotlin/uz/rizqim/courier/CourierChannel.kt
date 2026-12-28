package uz.rizqim.courier

import android.app.Activity
import android.content.ActivityNotFoundException
import android.content.Context
import android.content.Intent
import android.net.Uri
import android.os.Build
import android.os.Handler
import android.os.Looper
import android.os.PowerManager
import android.provider.Settings
import io.flutter.plugin.common.BinaryMessenger
import io.flutter.plugin.common.MethodCall
import io.flutter.plugin.common.MethodChannel
import uz.rizqim.courier.track.BufferFile
import uz.rizqim.courier.track.EventLog
import uz.rizqim.courier.track.TrackSettings

/**
 * The Dart side's door to the location service (`lib/src/platform/location_tracker.dart`). The service itself never
 * needs this channel: it keeps working when the Flutter engine is gone.
 */
class CourierChannel(private val activity: Activity) : MethodChannel.MethodCallHandler {
    private val app: Context = activity.applicationContext
    private val main = Handler(Looper.getMainLooper())
    private var listener: (() -> Unit)? = null

    fun attach(messenger: BinaryMessenger) {
        val channel = MethodChannel(messenger, NAME)
        channel.setMethodCallHandler(this)
        // "Look again": the Dart side reads `status` itself; nothing of the tracking travels in the event
        val listener: () -> Unit = { main.post { channel.invokeMethod("changed", null) } }
        this.listener = listener
        LocationService.listener = listener
    }

    /** The engine is going away; the service goes on without it. */
    fun release() {
        if (LocationService.listener === listener) LocationService.listener = null
        listener = null
    }

    override fun onMethodCall(call: MethodCall, result: MethodChannel.Result) {
        try {
            when (call.method) {
                "start" -> result.success(start(call))
                "stop" -> {
                    LocationService.stop(activity)
                    result.success(null)
                }
                "status" -> result.success(status())
                // The journal can be 2 MB and is read every few seconds: file work goes to the service's I/O thread
                // (the same one its own journal lines outside the service use, so a clear and a start stay in order)
                "fieldTestLog" -> offMain(result) { EventLog(LocationService.logPath(app)).read() }
                "fieldTestClear" -> offMain(result) {
                    EventLog(LocationService.logPath(app)).clear()
                    if (!LocationService.state.running) BufferFile(LocationService.bufferPath(app)).clear()
                    null
                }
                "device" -> result.success(device())
                "share" -> result.success(share(call.argument<String>("text") ?: "", call.argument<String>("subject")))
                "openBatterySettings" -> result.success(openBatterySettings())
                else -> result.notImplemented()
            }
        } catch (e: RuntimeException) {
            // never the message: it may hold a path or an address
            result.error("courier_channel", e.javaClass.simpleName, null)
        }
    }

    /** Runs [work] on the I/O thread and answers on the main thread (where the channel must be answered). */
    private fun offMain(result: MethodChannel.Result, work: () -> Any?) {
        LocationService.io.execute {
            try {
                val value = work()
                main.post { result.success(value) }
            } catch (e: RuntimeException) {
                main.post { result.error("courier_channel", e.javaClass.simpleName, null) }
            }
        }
    }

    /**
     * `null` when the service was asked to start; otherwise `permission`, `permission_coarse`, `location_off`,
     * `not_allowed`, `config`.
     */
    private fun start(call: MethodCall): String? {
        val url = call.argument<String>("url") ?: return "config"
        val mode = call.argument<String>("mode") ?: return "config"
        if (url.isEmpty() || (mode != TrackerConfig.MODE_TEST && mode != TrackerConfig.MODE_INGEST)) return "config"
        return LocationService.start(
            activity,
            TrackerConfig(
                mode = mode,
                url = url,
                token = call.argument<String>("token"),
                activeDelivery = call.argument<Boolean>("activeDelivery") ?: false,
                trackIdle = call.argument<Boolean>("trackIdle") ?: true,
                keepActive = call.argument<Boolean>("keepActive") ?: false,
                label = call.argument<String>("label") ?: "",
                attempt = call.argument<String>("attempt") ?: "",
                settings = TrackSettings.of(
                    (call.argument<Map<String, Any?>>("settings") ?: emptyMap()).mapValues { (it.value as? Number)?.toInt() },
                ),
            ),
        )
    }

    private fun status(): Map<String, Any?> {
        val state = LocationService.state
        return mapOf(
            "running" to state.running,
            "wanted" to (TrackerPrefs.load(activity) != null),
            "mode" to state.mode,
            "source" to state.source,
            "regime" to state.regime,
            "buffered" to state.buffered,
            "lastFixAt" to state.lastFixAt,
            "lastUploadAt" to state.lastUploadAt,
            "lastStatus" to state.lastStatus,
            "lastStop" to (state.lastStop ?: TrackerPrefs.lastStop(activity)),
            "rev" to state.rev,
            "wasKilled" to state.wasKilled,
            "permission" to LocationService.hasLocationPermission(activity),
            "permissionCoarse" to LocationService.hasCoarseOnly(activity),
            "locationEnabled" to LocationService.locationEnabled(activity),
        )
    }

    private fun device(): Map<String, Any?> {
        val power = activity.getSystemService(Context.POWER_SERVICE) as PowerManager
        return mapOf(
            "manufacturer" to Build.MANUFACTURER,
            "model" to Build.MODEL,
            "sdk" to Build.VERSION.SDK_INT,
            "release" to Build.VERSION.RELEASE,
            "batteryUnrestricted" to power.isIgnoringBatteryOptimizations(activity.packageName),
            "powerSave" to power.isPowerSaveMode,
        )
    }

    private fun share(text: String, subject: String?): Boolean {
        val send = Intent(Intent.ACTION_SEND).setType("text/plain").putExtra(Intent.EXTRA_TEXT, text)
        if (subject != null) send.putExtra(Intent.EXTRA_SUBJECT, subject)
        return launch(Intent.createChooser(send, subject))
    }

    /**
     * The system's battery optimisation list (docs/PHASE7_PLAN.md section 4): the courier switches the app to
     * "unrestricted" there themselves. REQUEST_IGNORE_BATTERY_OPTIMIZATIONS is not declared, so the direct prompt is not
     * used; the app's own settings page is the fallback.
     */
    private fun openBatterySettings(): Boolean =
        launch(Intent(Settings.ACTION_IGNORE_BATTERY_OPTIMIZATION_SETTINGS)) ||
            launch(Intent(Settings.ACTION_APPLICATION_DETAILS_SETTINGS, Uri.fromParts("package", activity.packageName, null)))

    private fun launch(intent: Intent): Boolean = try {
        activity.startActivity(intent)
        true
    } catch (_: ActivityNotFoundException) {
        false
    } catch (_: SecurityException) {
        false
    }

    private companion object {
        const val NAME = "uz.rizqim.courier/tracker"
    }
}

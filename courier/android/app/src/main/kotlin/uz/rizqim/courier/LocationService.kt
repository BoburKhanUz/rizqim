package uz.rizqim.courier

import android.Manifest
import android.app.AlarmManager
import android.app.Notification
import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.PendingIntent
import android.app.Service
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.content.pm.ServiceInfo
import android.location.Location
import android.location.LocationManager
import android.os.BatteryManager
import android.os.Build
import android.os.Debug
import android.os.Handler
import android.os.HandlerThread
import android.os.IBinder
import android.os.PowerManager
import android.os.SystemClock
import android.util.Log
import androidx.core.app.NotificationCompat
import androidx.core.app.ServiceCompat
import androidx.core.content.ContextCompat
import androidx.core.location.LocationManagerCompat
import uz.rizqim.courier.track.BufferFile
import uz.rizqim.courier.track.EventLog
import uz.rizqim.courier.track.HttpSender
import uz.rizqim.courier.track.IngestCodec
import uz.rizqim.courier.track.PointBuffer
import uz.rizqim.courier.track.Regime
import uz.rizqim.courier.track.TrackPoint
import uz.rizqim.courier.track.TrackRules
import uz.rizqim.courier.track.TrackSettings
import uz.rizqim.courier.track.Verdict
import uz.rizqim.courier.track.keeps
import java.io.File
import java.util.concurrent.ExecutorService
import java.util.concurrent.Executors

/**
 * The courier's location service ("N" of docs/PHASE7_PLAN.md 3.1).
 *
 * * A foreground service of type `location`, started only while the app has a visible activity (the shift screen,
 *   or [resumeIfWanted] when the courier opens the app): with "while in use" location permission Android 14+ throws
 *   if a `location` service is created from the background.
 * * `START_NOT_STICKY`: a service the system killed is not recreated by the system (it could not be: see above).
 * * It works without the Flutter engine: the app can be swiped away. Fixes go through [TrackRules] into a buffer
 *   kept in a file and are sent with `HttpURLConnection` ([HttpSender]); it knows the ingest token only.
 *
 * Everything that decides (sampling, thinning, batching, the wire format) is in the pure `track` package and is
 * tested on the JVM; this class only connects it to Android.
 */
class LocationService : Service() {
    private lateinit var thread: HandlerThread
    private lateinit var handler: Handler
    private lateinit var uploads: ExecutorService
    private lateinit var bufferFile: BufferFile
    private lateinit var buffer: PointBuffer
    private lateinit var log: EventLog

    private val lock = Any()
    private val sender = HttpSender()
    private val settings = TrackSettings()

    private var config: TrackerConfig? = null
    private var source: LocationSource? = null
    private var sourceIntervalMs = 0L
    private var regime = Regime.ACTIVE
    private var lastKept: TrackPoint? = null
    private var lastMovedAt = 0L
    private var lastUploadAt = 0L
    private var lastSampleAt = 0L
    private var serverUploadS: Int? = null
    private var uploading = false
    private var tracking = false

    override fun onBind(intent: Intent?): IBinder? = null

    override fun onCreate() {
        super.onCreate()
        thread = HandlerThread("courier-track").also { it.start() }
        handler = Handler(thread.looper)
        uploads = Executors.newSingleThreadExecutor()
        bufferFile = BufferFile(bufferPath(this))
        buffer = PointBuffer(initial = bufferFile.load())
        log = EventLog(logPath(this))
        instance = this
    }

    override fun onStartCommand(intent: Intent?, flags: Int, startId: Int): Int {
        if (intent?.action == ACTION_STOP) {
            stopTracking("user")
            return START_NOT_STICKY
        }
        val wanted = TrackerPrefs.load(this)
        // Enter the foreground first, whatever follows: a service started with startForegroundService must do it
        if (!enterForeground()) {
            if (wanted?.mode == TrackerConfig.MODE_TEST) log.start(System.currentTimeMillis(), "refused")
            state = state.copy(running = false, lastStop = "refused")
            stopSelf()
            return START_NOT_STICKY
        }
        if (wanted == null) {
            stopTracking("user")
            return START_NOT_STICKY
        }
        handler.post { begin(wanted) }
        return START_NOT_STICKY
    }

    override fun onDestroy() {
        instance = null
        tracking = false
        handler.removeCallbacksAndMessages(null)
        source?.stop()
        source = null
        cancelAlarm()
        uploads.shutdown()
        thread.quitSafely()
        state = state.copy(running = false)
        super.onDestroy()
    }

    // --- start and stop --------------------------------------------------------------------------------------------

    private fun enterForeground(): Boolean = try {
        val type = if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) ServiceInfo.FOREGROUND_SERVICE_TYPE_LOCATION else 0
        ServiceCompat.startForeground(this, NOTIFICATION_ID, notification(), type)
        true
    } catch (e: RuntimeException) {
        // ForegroundServiceStartNotAllowedException (started from the background) or SecurityException (the
        // permission or location itself was switched off in between)
        Log.w(TAG, "foreground refused: ${e.javaClass.simpleName}")
        false
    }

    /** On the worker thread. A second start with a new config (another regime) replaces the first. */
    private fun begin(wanted: TrackerConfig) {
        val first = !tracking
        config = wanted
        tracking = true
        val now = SystemClock.elapsedRealtime()
        if (first) {
            lastMovedAt = now
            lastUploadAt = now
            lastKept = synchronized(lock) { buffer.last }
            // the run's `start` line is written by start() below: a service that comes back after a kill
            // (resumeIfWanted) continues the same run
            if (wanted.mode == TrackerConfig.MODE_TEST) sample()
        }
        state = state.copy(running = true, mode = wanted.mode, lastStop = null)
        applyRegime(force = true)
        handler.removeCallbacks(ticker)
        handler.postDelayed(ticker, TICK_MS)
        armAlarm()
    }

    private fun stopTracking(reason: String) {
        if (config?.mode == TrackerConfig.MODE_TEST) log.start(System.currentTimeMillis(), "stop")
        TrackerPrefs.clear(this, reason)
        tracking = false
        state = state.copy(running = false, lastStop = reason)
        ServiceCompat.stopForeground(this, ServiceCompat.STOP_FOREGROUND_REMOVE)
        stopSelf()
    }

    // --- fixes -----------------------------------------------------------------------------------------------------

    private fun applyRegime(force: Boolean = false) {
        val cfg = config ?: return
        val now = SystemClock.elapsedRealtime()
        val next = TrackRules.regime(
            activeDelivery = cfg.activeDelivery,
            trackIdle = cfg.trackIdle,
            stillS = (now - lastMovedAt) / 1000,
            batteryPct = batteryLevel(),
            settings = settings,
        )
        if (next == regime && !force) return
        regime = next
        state = state.copy(regime = next.name.lowercase())
        val sampling = TrackRules.sampling(next, cfg.activeDelivery, settings)
        val interval = when (next) {
            Regime.ACTIVE, Regime.IDLE -> sampling.sampleS * 1000L
            // slower while standing still, fast enough to notice that the courier set off again
            Regime.PAUSED -> maxOf(sampling.sampleS * 3, 30) * 1000L
            Regime.SILENT -> 0L
        }
        if (interval == sourceIntervalMs && source != null) return
        source?.stop()
        source = null
        sourceIntervalMs = interval
        if (interval == 0L) return
        if (!hasLocationPermission(this)) {
            stopTracking("permission")
            return
        }
        startSource(LocationSource.best(this), interval)
    }

    private fun startSource(candidate: LocationSource, intervalMs: Long) {
        source = candidate
        state = state.copy(source = candidate.name)
        candidate.start(intervalMs, thread.looper, ::onFix) {
            // the fused provider refused (no Play services after all): the platform one
            handler.post {
                if (tracking && source === candidate && candidate !is ManagerSource) {
                    candidate.stop()
                    startSource(ManagerSource(this), intervalMs)
                }
            }
        }
    }

    /** On the worker thread (the sources deliver on its looper). */
    private fun onFix(location: Location) {
        val cfg = config ?: return
        if (!tracking) return
        val wall = System.currentTimeMillis()
        val point = TrackPoint(
            // the provider's own time when it is sane, so two fixes of one second keep their order
            t = location.time.takeIf { it > 0 && Math.abs(it - wall) < 60_000 } ?: wall,
            lat = location.latitude,
            lng = location.longitude,
            acc = if (location.hasAccuracy()) location.accuracy else Float.MAX_VALUE,
            spd = if (location.hasSpeed()) location.speed else null,
            hdg = if (location.hasBearing()) location.bearing else null,
            bat = batteryLevel(),
            mock = isMock(location),
        )
        val sampling = TrackRules.sampling(regime, cfg.activeDelivery, settings)
        val verdict = TrackRules.judge(lastKept, point, sampling, settings)
        if (cfg.mode == TrackerConfig.MODE_TEST && verdict != Verdict.DROP_INVALID && verdict != Verdict.DROP_INACCURATE) {
            log.point(wall, point.acc, verdict.keeps)
        }
        if (verdict.keeps) {
            lastKept = point
            if (verdict == Verdict.KEEP_MOVED) lastMovedAt = SystemClock.elapsedRealtime()
            synchronized(lock) {
                if (buffer.add(point)) bufferFile.rewrite(buffer.snapshot()) else bufferFile.append(point)
            }
            state = state.copy(lastFixAt = wall, buffered = synchronized(lock) { buffer.size })
        }
        tick()
    }

    // --- the clock -------------------------------------------------------------------------------------------------

    private val ticker = object : Runnable {
        override fun run() {
            tick()
            if (tracking) handler.postDelayed(this, TICK_MS)
        }
    }

    /** On the worker thread: from the timer, from every fix and from the alarm. */
    private fun tick() {
        if (!tracking) return
        applyRegime()
        val now = SystemClock.elapsedRealtime()
        if (config?.mode == TrackerConfig.MODE_TEST && now - lastSampleAt >= SAMPLE_MS) sample()
        uploadIfDue(now)
    }

    /** The field test's memory and battery line. */
    private fun sample() {
        lastSampleAt = SystemClock.elapsedRealtime()
        val wall = System.currentTimeMillis()
        log.memory(wall, Debug.getPss())
        val battery = getSystemService(Context.BATTERY_SERVICE) as BatteryManager
        val power = getSystemService(Context.POWER_SERVICE) as PowerManager
        log.battery(wall, batteryLevel() ?: -1, battery.isCharging, power.isPowerSaveMode)
    }

    private fun armAlarm() {
        val alarm = getSystemService(Context.ALARM_SERVICE) as AlarmManager
        // Inexact and allowed while idle: needs no exact-alarm permission
        alarm.setAndAllowWhileIdle(
            AlarmManager.ELAPSED_REALTIME_WAKEUP,
            SystemClock.elapsedRealtime() + settings.heartbeatS * 1000L,
            alarmIntent(),
        )
    }

    private fun cancelAlarm() {
        (getSystemService(Context.ALARM_SERVICE) as AlarmManager).cancel(alarmIntent())
    }

    private fun alarmIntent(): PendingIntent = PendingIntent.getBroadcast(
        this,
        ALARM_REQUEST,
        Intent(this, HeartbeatReceiver::class.java),
        PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE,
    )

    private fun onAlarm() {
        // keep the processor awake until the worker thread has looked at the clock
        val wake = wakeLock(5_000)
        handler.post {
            try {
                if (tracking) {
                    tick()
                    armAlarm()
                }
            } finally {
                release(wake)
            }
        }
    }

    // --- uploads ---------------------------------------------------------------------------------------------------

    private fun uploadIfDue(now: Long) {
        val cfg = config ?: return
        if (uploading) return
        val buffered = synchronized(lock) { buffer.size }
        if (!TrackRules.uploadDue(regime, (now - lastUploadAt) / 1000, buffered, serverUploadS, settings)) return
        uploading = true
        lastUploadAt = now
        val wake = wakeLock(40_000)
        uploads.execute {
            try {
                upload(cfg)
            } catch (e: RuntimeException) {
                Log.w(TAG, "upload failed: ${e.javaClass.simpleName}")
            } finally {
                release(wake)
                handler.post { uploading = false }
            }
        }
    }

    /** On the upload thread. A refused or lost upload keeps the buffer; it is tried again at the same pace. */
    private fun upload(cfg: TrackerConfig) {
        val wall = System.currentTimeMillis()
        val test = cfg.mode == TrackerConfig.MODE_TEST
        val batch = synchronized(lock) {
            if (!test && buffer.expire(wall, settings.maxAgeS) > 0) bufferFile.rewrite(buffer.snapshot())
            buffer.batch(settings.maxBatch)
        }
        val result = if (test) sender.get(cfg.url) else sender.postJson(cfg.url, cfg.token, IngestCodec.encode(batch, wall))
        if (test) log.request(wall, result.ok, result.status, result.millis)
        val reply = if (result.ok && !test) IngestCodec.parseReply(result.body) else null
        if (result.ok && (test || reply != null) && batch.isNotEmpty()) {
            synchronized(lock) {
                buffer.dropThrough(batch.last().t)
                bufferFile.rewrite(buffer.snapshot())
            }
        }
        state = state.copy(
            lastUploadAt = wall,
            lastStatus = result.status,
            buffered = synchronized(lock) { buffer.size },
            rev = reply?.rev ?: state.rev,
        )
        if (reply != null) {
            serverUploadS = reply.uploadS
            if (!reply.shiftOpen) handler.post { stopTracking("shift_ended") }
        } else if (!test && result.status == 401) {
            // the shift ended, the device was revoked or the courier was blocked: the token is dead for good
            handler.post { stopTracking("ingest_invalid") }
        }
    }

    // --- helpers ---------------------------------------------------------------------------------------------------

    private fun notification(): Notification {
        val manager = getSystemService(Context.NOTIFICATION_SERVICE) as NotificationManager
        manager.createNotificationChannel(
            NotificationChannel(CHANNEL_ID, getString(R.string.tracking_channel), NotificationManager.IMPORTANCE_LOW).apply {
                description = getString(R.string.tracking_channel_description)
                setShowBadge(false)
            },
        )
        val open = PendingIntent.getActivity(
            this,
            0,
            Intent(this, MainActivity::class.java).addFlags(Intent.FLAG_ACTIVITY_SINGLE_TOP),
            PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE,
        )
        return NotificationCompat.Builder(this, CHANNEL_ID)
            .setSmallIcon(R.drawable.ic_stat_courier)
            .setContentTitle(getString(R.string.tracking_title))
            .setContentText(getString(R.string.tracking_text))
            .setOngoing(true)
            .setOnlyAlertOnce(true)
            .setCategory(NotificationCompat.CATEGORY_SERVICE)
            .setForegroundServiceBehavior(NotificationCompat.FOREGROUND_SERVICE_IMMEDIATE)
            .setContentIntent(open)
            .build()
    }

    private fun batteryLevel(): Int? {
        val manager = getSystemService(Context.BATTERY_SERVICE) as BatteryManager
        return manager.getIntProperty(BatteryManager.BATTERY_PROPERTY_CAPACITY).takeIf { it in 0..100 }
    }

    private fun isMock(location: Location): Boolean =
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.S) {
            location.isMock
        } else {
            @Suppress("DEPRECATION")
            location.isFromMockProvider
        }

    private fun wakeLock(timeoutMs: Long): PowerManager.WakeLock? = try {
        (getSystemService(Context.POWER_SERVICE) as PowerManager)
            .newWakeLock(PowerManager.PARTIAL_WAKE_LOCK, "rizqim:courier-track")
            .apply {
                setReferenceCounted(false)
                acquire(timeoutMs)
            }
    } catch (_: RuntimeException) {
        null
    }

    private fun release(wake: PowerManager.WakeLock?) {
        try {
            if (wake != null && wake.isHeld) wake.release()
        } catch (_: RuntimeException) {
            // released by its timeout in between
        }
    }

    /** What the Dart side reads through the channel (`status`). Never a coordinate and never the token. */
    data class State(
        val running: Boolean = false,
        val mode: String? = null,
        val source: String? = null,
        val regime: String? = null,
        val buffered: Int = 0,
        val lastFixAt: Long? = null,
        val lastUploadAt: Long? = null,
        val lastStatus: Int? = null,
        val lastStop: String? = null,
        val rev: String? = null,
    )

    companion object {
        private const val TAG = "CourierTrack"
        private const val ACTION_STOP = "uz.rizqim.courier.action.STOP_TRACKING"
        private const val CHANNEL_ID = "courier_tracking"
        private const val NOTIFICATION_ID = 7001
        private const val ALARM_REQUEST = 7002
        private const val TICK_MS = 10_000L
        private const val SAMPLE_MS = 60_000L

        @Volatile
        private var instance: LocationService? = null

        @Volatile
        var state: State = State()
            private set

        fun bufferPath(context: Context) = File(context.filesDir, "track/buffer.txt")

        fun logPath(context: Context) = File(context.filesDir, "track/field_test.txt")

        fun hasLocationPermission(context: Context): Boolean =
            ContextCompat.checkSelfPermission(context, Manifest.permission.ACCESS_FINE_LOCATION) ==
                PackageManager.PERMISSION_GRANTED ||
                ContextCompat.checkSelfPermission(context, Manifest.permission.ACCESS_COARSE_LOCATION) ==
                PackageManager.PERMISSION_GRANTED

        fun locationEnabled(context: Context): Boolean =
            LocationManagerCompat.isLocationEnabled(context.getSystemService(Context.LOCATION_SERVICE) as LocationManager)

        /**
         * Starts (or reconfigures) the tracking. Call it only while an activity of the app is visible. Returns `null`
         * when the service was asked to start, otherwise why not: `permission`, `location_off`, `not_allowed`.
         */
        fun start(context: Context, config: TrackerConfig): String? {
            if (!hasLocationPermission(context)) return "permission"
            if (!locationEnabled(context)) return "location_off"
            val fresh = TrackerPrefs.load(context) == null
            TrackerPrefs.save(context, config)
            val refusal = launch(context)
            if (refusal != null) {
                TrackerPrefs.clear(context, "refused")
            } else if (fresh && config.mode == TrackerConfig.MODE_TEST) {
                // a new run of the field test (not a reconfiguration, not a return after a kill)
                EventLog(logPath(context)).start(System.currentTimeMillis(), "start")
            }
            return refusal
        }

        private fun launch(context: Context): String? = try {
            ContextCompat.startForegroundService(context, Intent(context, LocationService::class.java))
            null
        } catch (e: RuntimeException) {
            // ForegroundServiceStartNotAllowedException: the app was not visible after all
            Log.w(TAG, "start refused: ${e.javaClass.simpleName}")
            "not_allowed"
        }

        fun stop(context: Context) {
            val running = instance
            val wanted = TrackerPrefs.load(context)
            TrackerPrefs.clear(context, "user")
            if (running == null) {
                // the service is already gone (killed): the field test's run still ends here
                if (wanted?.mode == TrackerConfig.MODE_TEST) EventLog(logPath(context)).start(System.currentTimeMillis(), "stop")
                return
            }
            try {
                // through onStartCommand, so a start that is still on its way is not cut before it entered the foreground
                context.startService(Intent(context, LocationService::class.java).setAction(ACTION_STOP))
            } catch (_: RuntimeException) {
                context.stopService(Intent(context, LocationService::class.java))
            }
        }

        /**
         * The courier opened the app: if tracking was on and the service is gone (the system or the maker's battery
         * manager killed it), it starts again without another tap. The only lawful way back on Android 14+.
         */
        fun resumeIfWanted(context: Context) {
            if (instance != null) return
            val wanted = TrackerPrefs.load(context) ?: return
            if (!hasLocationPermission(context) || !locationEnabled(context)) return
            if (wanted.mode == TrackerConfig.MODE_TEST) EventLog(logPath(context)).start(System.currentTimeMillis(), "resume")
            launch(context)
        }

        /** From [HeartbeatReceiver]. */
        fun poke() {
            instance?.onAlarm()
        }
    }
}

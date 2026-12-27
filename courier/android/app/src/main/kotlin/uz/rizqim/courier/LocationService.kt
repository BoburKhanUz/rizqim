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
import android.os.Looper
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
 *
 * Threads: the tracking itself (fixes, the clock, the buffer file, the journal) runs on one worker thread; uploads
 * on their own single thread; the service's lifecycle calls on the main thread. What crosses threads is `@Volatile`
 * or under a lock, and [state] changes only through [update].
 */
class LocationService : Service() {
    private lateinit var thread: HandlerThread
    private lateinit var handler: Handler
    private lateinit var uploads: ExecutorService
    private lateinit var bufferFile: BufferFile
    private lateinit var log: EventLog

    private val main = Handler(Looper.getMainLooper())
    private val lock = Any()
    private val sender = HttpSender()
    private val settings = TrackSettings()

    /** Under [lock]. Filled from the file by the worker thread's first message. */
    private var buffer = PointBuffer()

    @Volatile
    private var config: TrackerConfig? = null

    @Volatile
    private var tracking = false

    @Volatile
    private var destroyed = false

    @Volatile
    private var serverUploadS: Int? = null

    // Worker thread only
    private var source: LocationSource? = null
    private var sourceIntervalMs = 0L
    private var regime = Regime.ACTIVE
    private var lastKept: TrackPoint? = null
    private var lastKeptElapsed = 0L
    private var lastMovedAt = 0L
    private var lastUploadAt = 0L
    private var lastSampleAt = 0L
    private var uploading = false

    override fun onBind(intent: Intent?): IBinder? = null

    override fun onCreate() {
        super.onCreate()
        thread = HandlerThread("courier-track").also { it.start() }
        handler = Handler(thread.looper)
        uploads = Executors.newSingleThreadExecutor()
        bufferFile = BufferFile(bufferPath(this))
        log = EventLog(logPath(this))
        instance = this
        // File work stays off the main thread; this message is the first, so everything after it sees the buffer
        handler.post {
            val loaded = bufferFile.load()
            val size = synchronized(lock) {
                buffer = PointBuffer(initial = loaded)
                buffer.size
            }
            update { copy(buffered = size) }
        }
    }

    override fun onStartCommand(intent: Intent?, flags: Int, startId: Int): Int {
        if (intent?.action == ACTION_STOP) {
            stopTracking("user")
            return START_NOT_STICKY
        }
        val wanted = TrackerPrefs.load(this)
        val test = wanted?.mode == TrackerConfig.MODE_TEST
        // Enter the foreground first, whatever follows: a service started with startForegroundService must do it.
        // If the system refuses even that (the permission or location was switched off in between), there is nothing
        // left to call: the service ends, and the system may log that it never became a foreground service.
        if (!enterForeground(test)) {
            if (test) handler.post { log.start(System.currentTimeMillis(), "refused") }
            update { copy(running = false, lastStop = "refused") }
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

    /** The app was swiped away or cleared from recent apps; the service goes on (`stopWithTask="false"`). */
    override fun onTaskRemoved(rootIntent: Intent?) {
        if (config?.mode == TrackerConfig.MODE_TEST) {
            handler.post { log.start(System.currentTimeMillis(), "task_removed") }
        }
        super.onTaskRemoved(rootIntent)
    }

    override fun onDestroy() {
        instance = null
        tracking = false
        destroyed = true
        cancelAlarm()
        handler.removeCallbacks(ticker)
        // The source is stopped by the worker thread's last message, after anything [begin] may still be doing there;
        // quitSafely runs the messages that are already due and drops the delayed ones
        handler.post {
            source?.stop()
            source = null
        }
        thread.quitSafely()
        uploads.shutdown()
        update { copy(running = false) }
        super.onDestroy()
    }

    // --- start and stop --------------------------------------------------------------------------------------------

    private fun enterForeground(test: Boolean): Boolean = try {
        val type = if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) ServiceInfo.FOREGROUND_SERVICE_TYPE_LOCATION else 0
        ServiceCompat.startForeground(this, NOTIFICATION_ID, notification(test), type)
        true
    } catch (e: RuntimeException) {
        // ForegroundServiceStartNotAllowedException (started from the background) or SecurityException (the
        // permission or location itself was switched off in between)
        Log.w(TAG, "foreground refused: ${e.javaClass.simpleName}")
        false
    }

    /** From [start] when the service already runs: a new configuration without going through the system again. */
    private fun reconfigure(wanted: TrackerConfig) {
        handler.post { begin(wanted) }
    }

    /** On the worker thread. A second start with a new config (another regime) replaces the first. */
    private fun begin(wanted: TrackerConfig) {
        if (destroyed) return
        val first = !tracking
        config = wanted
        tracking = true
        val now = SystemClock.elapsedRealtime()
        if (first) {
            lastMovedAt = now
            lastUploadAt = now
            lastKept = synchronized(lock) { buffer.last }
            lastKeptElapsed = 0L
            // The run's `start` line is written by start() below, on the I/O thread: a service that comes back after
            // a kill (resumeIfWanted) continues the same run. The first memory and battery line goes through that
            // thread's queue too, so it lands after the start line and belongs to the run
            if (wanted.mode == TrackerConfig.MODE_TEST) {
                lastSampleAt = now
                io.execute { handler.post { if (tracking) sample() } }
            }
        }
        update { copy(running = true, mode = wanted.mode, lastStop = null) }
        applyRegime(force = true)
        handler.removeCallbacks(ticker)
        handler.postDelayed(ticker, TICK_MS)
        armAlarm()
    }

    /**
     * From any thread. The tracking is over: the token and the buffered points go with it, so nothing of this courier
     * is left for the next person who signs in on the phone.
     */
    private fun stopTracking(reason: String) {
        val test = (config ?: TrackerPrefs.load(this))?.mode == TrackerConfig.MODE_TEST
        TrackerPrefs.clear(this, reason)
        tracking = false
        update { copy(running = false, lastStop = reason) }
        handler.post {
            source?.stop()
            source = null
            sourceIntervalMs = 0L
            if (test) log.start(System.currentTimeMillis(), "stop")
            synchronized(lock) {
                buffer = PointBuffer()
                bufferFile.clear()
            }
            update { copy(buffered = 0) }
        }
        main.post {
            ServiceCompat.stopForeground(this, ServiceCompat.STOP_FOREGROUND_REMOVE)
            stopSelf()
        }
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
            keepActive = cfg.keepActive,
        )
        if (next == regime && !force) return
        regime = next
        update { copy(regime = next.name.lowercase()) }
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
        if (destroyed || !tracking) return
        source = candidate
        update { copy(source = candidate.name) }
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
        val elapsed = SystemClock.elapsedRealtime()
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
        val verdict = TrackRules.judge(
            lastKept,
            point,
            sampling,
            settings,
            // a wall clock that was set back must not silence the tracker until it catches up
            elapsedSinceLastMs = if (lastKeptElapsed > 0L) elapsed - lastKeptElapsed else null,
        )
        if (cfg.mode == TrackerConfig.MODE_TEST && verdict != Verdict.DROP_INVALID && verdict != Verdict.DROP_INACCURATE) {
            log.point(wall, point.acc, verdict.keeps)
        }
        if (verdict.keeps) {
            lastKept = point
            lastKeptElapsed = elapsed
            if (verdict == Verdict.KEEP_MOVED) lastMovedAt = elapsed
            val size = synchronized(lock) {
                if (buffer.add(point)) bufferFile.rewrite(buffer.snapshot()) else bufferFile.append(point)
                buffer.size
            }
            update { copy(lastFixAt = wall, buffered = size) }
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
        val cfg = config ?: return
        if (cfg.mode == TrackerConfig.MODE_TEST && TrackRules.testExpired(cfg.startedAt, System.currentTimeMillis())) {
            // a test nobody stopped: it must not track for days
            log.start(System.currentTimeMillis(), "expired")
            stopTracking("expired")
            return
        }
        applyRegime()
        val now = SystemClock.elapsedRealtime()
        if (cfg.mode == TrackerConfig.MODE_TEST && now - lastSampleAt >= SAMPLE_MS) sample()
        uploadIfDue(now)
    }

    /** The field test's memory and battery line. */
    private fun sample() {
        lastSampleAt = SystemClock.elapsedRealtime()
        val wall = System.currentTimeMillis()
        log.memory(wall, Debug.getPss())
        val battery = getSystemService(Context.BATTERY_SERVICE) as BatteryManager
        val power = getSystemService(Context.POWER_SERVICE) as PowerManager
        log.battery(wall, batteryLevel() ?: -1, battery.isCharging, power.isPowerSaveMode, power.isInteractive)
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
        if (uploading) return
        val buffered = synchronized(lock) { buffer.size }
        if (!TrackRules.uploadDue(regime, (now - lastUploadAt) / 1000, buffered, serverUploadS, settings)) return
        startUpload(now, retry = false)
    }

    /** On the worker thread. [retry]: the one quick second try after an upload that got no answer. */
    private fun startUpload(now: Long, retry: Boolean) {
        val cfg = config ?: return
        uploading = true
        lastUploadAt = now
        val wake = wakeLock(40_000)
        uploads.execute {
            val status = try {
                upload(cfg)
            } catch (e: RuntimeException) {
                Log.w(TAG, "upload failed: ${e.javaClass.simpleName}")
                -1
            }
            val again = tracking && TrackRules.quickRetry(status, alreadyRetried = retry)
            // held across the wait, so the phone does not fall asleep again before the second try
            val bridge = if (again) wakeLock((settings.quickRetryS + 5) * 1000L) else null
            release(wake)
            handler.post { uploading = false }
            if (again) {
                val second = Runnable {
                    try {
                        if (tracking && !uploading) startUpload(SystemClock.elapsedRealtime(), retry = true)
                    } finally {
                        release(bridge)
                    }
                }
                handler.postDelayed(second, settings.quickRetryS * 1000L)
            }
        }
    }

    /**
     * On the upload thread; returns the HTTP status (0: no answer). A refused or lost upload keeps the buffer; a
     * refusal is tried again at the same pace, an upload without any answer once more soon ([TrackRules.quickRetry]).
     */
    private fun upload(cfg: TrackerConfig): Int {
        val wall = System.currentTimeMillis()
        val test = cfg.mode == TrackerConfig.MODE_TEST
        val batch = synchronized(lock) {
            if (!test && buffer.expire(wall, settings.maxAgeS) > 0) bufferFile.rewrite(buffer.snapshot())
            buffer.batch(settings.maxBatch)
        }
        val result = if (test) sender.get(cfg.url) else sender.postJson(cfg.url, cfg.token, IngestCodec.encode(batch, wall))
        if (test) log.request(wall, result.ok, result.status, result.millis)
        val reply = if (result.ok && !test) IngestCodec.parseReply(result.body) else null
        val size = synchronized(lock) {
            if (result.ok && (test || reply != null) && batch.isNotEmpty()) {
                buffer.dropThrough(batch.last().t)
                bufferFile.rewrite(buffer.snapshot())
            }
            buffer.size
        }
        update { copy(lastUploadAt = wall, lastStatus = result.status, buffered = size, rev = reply?.rev ?: rev) }
        if (reply != null) {
            serverUploadS = reply.uploadS
            if (!reply.shiftOpen) stopTracking("shift_ended")
        } else if (!test && result.status == 401) {
            // the shift ended, the device was revoked or the courier was blocked: the token is dead for good
            stopTracking("ingest_invalid")
        }
        return result.status
    }

    // --- helpers ---------------------------------------------------------------------------------------------------

    private fun notification(test: Boolean): Notification {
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
        // The field test sends nothing to the store, and its notification must not say it does
        return NotificationCompat.Builder(this, CHANNEL_ID)
            .setSmallIcon(R.drawable.ic_stat_courier)
            .setContentTitle(getString(if (test) R.string.tracking_test_title else R.string.tracking_title))
            .setContentText(getString(if (test) R.string.tracking_test_text else R.string.tracking_text))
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

        private val stateLock = Any()

        @Volatile
        var state: State = State()
            private set

        /** The only way [state] changes: it is written from the main, the worker and the upload thread. */
        private fun update(change: State.() -> State) {
            synchronized(stateLock) { state = state.change() }
        }

        /**
         * File work asked for from outside the service (the channel, a start or stop while the service is not
         * running): one thread, in order, never the main thread.
         */
        val io: ExecutorService = Executors.newSingleThreadExecutor()

        fun bufferPath(context: Context) = File(context.filesDir, "track/buffer.txt")

        fun logPath(context: Context) = File(context.filesDir, "track/field_test.txt")

        /** Precise location: with "approximate" only, every fix is worse than the 100 m the rules accept. */
        fun hasLocationPermission(context: Context): Boolean =
            ContextCompat.checkSelfPermission(context, Manifest.permission.ACCESS_FINE_LOCATION) ==
                PackageManager.PERMISSION_GRANTED

        /** "Approximate" was granted and "precise" was not (Android 12+). */
        fun hasCoarseOnly(context: Context): Boolean =
            !hasLocationPermission(context) &&
                ContextCompat.checkSelfPermission(context, Manifest.permission.ACCESS_COARSE_LOCATION) ==
                PackageManager.PERMISSION_GRANTED

        fun locationEnabled(context: Context): Boolean =
            LocationManagerCompat.isLocationEnabled(context.getSystemService(Context.LOCATION_SERVICE) as LocationManager)

        /**
         * Starts (or reconfigures) the tracking. Call it only while an activity of the app is visible. Returns `null`
         * when the service was asked to start, otherwise why not: `permission`, `permission_coarse`, `location_off`,
         * `not_allowed`, `config`.
         */
        fun start(context: Context, config: TrackerConfig): String? {
            val app = context.applicationContext
            val test = config.mode == TrackerConfig.MODE_TEST
            if (test && !TrackRules.testUrlAllowed(config.url)) return "config"
            if (!hasLocationPermission(app)) return if (hasCoarseOnly(app)) "permission_coarse" else "permission"
            if (!locationEnabled(app)) return "location_off"
            val now = System.currentTimeMillis()
            val running = instance
            val current = TrackerPrefs.load(app)
            if (running != null && current != null) {
                // Already tracking: the new configuration goes straight to the service. Asking the system to start
                // it again could be refused from the background, and a refusal must not take a running shift down
                val next = config.copy(startedAt = current.startedAt)
                TrackerPrefs.save(app, next)
                running.reconfigure(next)
                return null
            }
            val next = config.copy(startedAt = now)
            TrackerPrefs.save(app, next)
            // a new run of the field test (not a reconfiguration, not a return after a kill)
            if (test) io.execute { EventLog(logPath(app)).start(now, "start", config.label, config.attempt) }
            val refusal = launch(app)
            if (refusal != null) {
                TrackerPrefs.clear(app, "refused")
                if (test) io.execute { EventLog(logPath(app)).start(System.currentTimeMillis(), "refused") }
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
            val app = context.applicationContext
            val running = instance
            val wanted = TrackerPrefs.load(app)
            TrackerPrefs.clear(app, "user")
            if (running == null) {
                // The service is already gone (killed): the field test's run still ends here, and the points it
                // left in the file go too
                io.execute {
                    if (wanted?.mode == TrackerConfig.MODE_TEST) {
                        EventLog(logPath(app)).start(System.currentTimeMillis(), "stop")
                    }
                    BufferFile(bufferPath(app)).clear()
                }
                return
            }
            try {
                // through onStartCommand, so a start that is still on its way is not cut before it entered the foreground
                app.startService(Intent(app, LocationService::class.java).setAction(ACTION_STOP))
            } catch (_: RuntimeException) {
                app.stopService(Intent(app, LocationService::class.java))
            }
        }

        /**
         * The courier opened the app: if tracking was on and the service is gone (the system or the maker's battery
         * manager killed it), it starts again without another tap. The only lawful way back on Android 14+.
         */
        fun resumeIfWanted(context: Context) {
            val app = context.applicationContext
            val wanted = TrackerPrefs.load(app) ?: return
            val test = wanted.mode == TrackerConfig.MODE_TEST
            if (instance != null) {
                // the field test's "reopen" row: the service outlived the kill, which is the best outcome
                if (test) io.execute { EventLog(logPath(app)).start(System.currentTimeMillis(), "alive") }
                return
            }
            if (!hasLocationPermission(app) || !locationEnabled(app)) return
            if (test) io.execute { EventLog(logPath(app)).start(System.currentTimeMillis(), "resume") }
            launch(app)
        }

        /** From [HeartbeatReceiver]. */
        fun poke() {
            instance?.onAlarm()
        }
    }
}

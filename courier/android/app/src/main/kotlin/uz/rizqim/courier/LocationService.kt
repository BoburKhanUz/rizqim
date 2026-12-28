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
import uz.rizqim.courier.track.HttpResult
import uz.rizqim.courier.track.HttpSender
import uz.rizqim.courier.track.IngestCodec
import uz.rizqim.courier.track.Outcome
import uz.rizqim.courier.track.PointBuffer
import uz.rizqim.courier.track.Regime
import uz.rizqim.courier.track.RevNews
import uz.rizqim.courier.track.RevWatch
import uz.rizqim.courier.track.Sampling
import uz.rizqim.courier.track.TrackMachine
import uz.rizqim.courier.track.TrackPoint
import uz.rizqim.courier.track.TrackRules
import uz.rizqim.courier.track.Verdict
import uz.rizqim.courier.track.keeps
import java.io.File
import java.util.concurrent.ExecutorService
import java.util.concurrent.Executors
import java.util.concurrent.RejectedExecutionException

/**
 * The courier's location service ("N" of docs/PHASE7_PLAN.md 3.1).
 *
 * * A foreground service of type `location`, started only while the app has a visible activity (the shift screen,
 *   or [resumeIfWanted] when the courier opens the app): with "while in use" location permission Android 14+ throws
 *   if a `location` service is created from the background.
 * * `START_NOT_STICKY`: a service the system killed is not recreated by the system (it could not be: see above).
 * * It works without the Flutter engine: the app can be swiped away. Fixes go through [TrackMachine] into a buffer
 *   kept in a file and are sent with `HttpURLConnection` ([HttpSender]); it knows the ingest token only.
 * * It lives as long as the shift: the app stops it with the shift and with the sign-out, the server with a 401 or
 *   `shift: ended`. Either way the token and the points are deleted.
 *
 * Everything that decides (the regime, which fix is a point, when to upload, what an answer means, the wire format) is
 * in the pure `track` package and is tested on the JVM; this class only connects it to Android.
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

    /** Under [lock]. Filled from the file by the worker thread's first message. */
    private var buffer = PointBuffer()

    @Volatile
    private var config: TrackerConfig? = null

    @Volatile
    private var tracking = false

    @Volatile
    private var destroyed = false

    // Worker thread only
    private var machine = TrackMachine()
    private val revs = RevWatch()
    private var source: LocationSource? = null
    private var asked: Sampling? = null
    private var regime: Regime? = null
    private var locationOff = false
    private var alarmEveryS = 0
    private var lastSampleAt = 0L
    private var uploading = false

    /** What the lasting notification says now. */
    @Volatile
    private var notice: Notice? = null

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
            val wall = System.currentTimeMillis()
            val elapsed = SystemClock.elapsedRealtime()
            val loaded = bufferFile.load().filter { it.sameClocks(wall, elapsed) }
            val size = synchronized(lock) {
                buffer = PointBuffer(loaded)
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
        if (!enterForeground(Notice.of(wanted))) {
            if (test) handler.post { log.start(System.currentTimeMillis(), "refused") }
            update { copy(running = false, lastStop = "refused") }
            tell()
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

    private fun enterForeground(first: Notice): Boolean = try {
        val type = if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) ServiceInfo.FOREGROUND_SERVICE_TYPE_LOCATION else 0
        ServiceCompat.startForeground(this, NOTIFICATION_ID, notification(first), type)
        notice = first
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
        // From the field test into a shift or back: another tracking, and the points of the one never go with the other
        val switched = tracking && config?.mode != wanted.mode
        val first = !tracking || switched
        config = wanted
        tracking = true
        val now = SystemClock.elapsedRealtime()
        if (first) {
            machine = TrackMachine()
            regime = null
            if (switched) {
                synchronized(lock) {
                    buffer = PointBuffer()
                    bufferFile.clear()
                }
            }
            // The run's `start` line is written by start() below, on the I/O thread: a service that comes back after
            // a kill (resumeIfWanted) continues the same run. The first memory and battery line goes through that
            // thread's queue too, so it lands after the start line and belongs to the run
            if (wanted.mode == TrackerConfig.MODE_TEST) {
                lastSampleAt = now
                io.execute { handler.post { if (tracking) sample() } }
            }
        }
        machine.configure(wanted.activeDelivery, wanted.trackIdle, wanted.keepActive, wanted.settings, now)
        update { copy(running = true, mode = wanted.mode, lastStop = null) }
        applyRegime()
        handler.removeCallbacks(ticker)
        handler.postDelayed(ticker, TICK_MS)
        armAlarm()
        if (first) tell()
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
            asked = null
            if (test) log.start(System.currentTimeMillis(), "stop")
            synchronized(lock) {
                buffer = PointBuffer()
                bufferFile.clear()
            }
            update { copy(buffered = 0) }
            tell()
        }
        main.post {
            ServiceCompat.stopForeground(this, ServiceCompat.STOP_FOREGROUND_REMOVE)
            stopSelf()
        }
    }

    // --- fixes -----------------------------------------------------------------------------------------------------

    /** What the phone is asked for now; asked again only when that has changed. */
    private fun applyRegime() {
        val cfg = config ?: return
        val now = SystemClock.elapsedRealtime()
        val next = machine.refresh(now, batteryLevel())
        val off = !locationEnabled(this)
        val changed = next != regime || off != locationOff
        // Switched on again: a fresh request brings the first fix at once instead of at its next turn
        if (locationOff && !off) asked = null
        locationOff = off
        if (next != regime) {
            regime = next
            update { copy(regime = next.name.lowercase()) }
            if (cfg.mode == TrackerConfig.MODE_TEST) log.regime(System.currentTimeMillis(), next)
        }
        if (changed) {
            show(Notice.of(cfg, next, off))
            tell()
        }
        if (machine.uploadEveryS != alarmEveryS) armAlarm()
        val sampling = machine.sampling
        if (sampling == null) {
            source?.stop()
            source = null
            asked = null
            return
        }
        if (source != null && asked?.accuracy == sampling.accuracy && asked?.sampleS == sampling.sampleS) return
        source?.stop()
        source = null
        if (!hasLocationPermission(this)) {
            // Android ends the process when a permission is taken away; this is for a phone that does not
            stopTracking("permission")
            return
        }
        asked = sampling
        startSource(LocationSource.best(this), sampling)
    }

    private fun startSource(candidate: LocationSource, sampling: Sampling) {
        if (destroyed || !tracking) return
        source = candidate
        update { copy(source = candidate.name) }
        candidate.start(sampling.accuracy, sampling.sampleS * 1000L, thread.looper, ::onFix) {
            // the fused provider refused (no Play services after all): the platform one
            handler.post {
                if (tracking && source === candidate && candidate !is ManagerSource) {
                    candidate.stop()
                    startSource(ManagerSource(this), sampling)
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
        // The moment of the fix by the clock that never jumps: the time a provider writes in `location.time` is the
        // satellites' or its own, and Android does not promise that it agrees with the phone's
        val at = (location.elapsedRealtimeNanos / 1_000_000).takeIf { it in 1..elapsed } ?: elapsed
        val point = TrackPoint(
            t = wall - (elapsed - at),
            at = at,
            lat = location.latitude,
            lng = location.longitude,
            acc = if (location.hasAccuracy()) location.accuracy else Float.MAX_VALUE,
            spd = if (location.hasSpeed()) location.speed else null,
            hdg = if (location.hasBearing()) location.bearing else null,
            bat = batteryLevel(),
            mock = isMock(location),
        )
        val verdict = machine.onFix(point, elapsed)
        if (cfg.mode == TrackerConfig.MODE_TEST) {
            when (verdict) {
                Verdict.DROP_INVALID -> Unit
                Verdict.DROP_INACCURATE -> log.coarse(wall, point.acc)
                else -> log.point(wall, point.acc, verdict.keeps)
            }
        }
        if (verdict != Verdict.DROP_INVALID) update { copy(lastFixAt = wall) }
        if (verdict.keeps) {
            val size = synchronized(lock) {
                if (buffer.add(point)) bufferFile.rewrite(buffer.snapshot()) else bufferFile.append(point)
                buffer.size
            }
            update { copy(buffered = size) }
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

    /** The sleeping phone is woken as often as the regime uploads; in deep sleep Android makes that about nine minutes. */
    private fun armAlarm() {
        alarmEveryS = machine.uploadEveryS
        val alarm = getSystemService(Context.ALARM_SERVICE) as AlarmManager
        // Inexact and allowed while idle: needs no exact-alarm permission
        alarm.setAndAllowWhileIdle(
            AlarmManager.ELAPSED_REALTIME_WAKEUP,
            SystemClock.elapsedRealtime() + maxOf(alarmEveryS, MIN_ALARM_S) * 1000L,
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
                    if (tracking) armAlarm()
                }
            } finally {
                release(wake)
            }
        }
    }

    // --- uploads ---------------------------------------------------------------------------------------------------

    /** On the worker thread. */
    private fun uploadIfDue(now: Long) {
        if (uploading || destroyed) return
        val cfg = config ?: return
        val buffered = synchronized(lock) { buffer.size }
        if (!machine.uploadDue(now, buffered)) return
        val test = cfg.mode == TrackerConfig.MODE_TEST
        val batch = synchronized(lock) {
            if (buffer.expire(now, cfg.settings.maxAgeS) > 0) bufferFile.rewrite(buffer.snapshot())
            buffer.batch(cfg.settings.maxBatch)
        }
        val still = machine.still(now, batch)
        uploading = true
        machine.onUploadStarted(now)
        val wake = wakeLock(40_000)
        val send = Runnable {
            val result = try {
                // Both clocks are read here, at this very try: the server counts every age from `sent_at`
                if (test) {
                    sender.get(cfg.url)
                } else {
                    sender.postJson(
                        cfg.url,
                        cfg.token,
                        IngestCodec.encode(batch, System.currentTimeMillis(), SystemClock.elapsedRealtime(), still),
                    )
                }
            } catch (e: RuntimeException) {
                Log.w(TAG, "upload failed: ${e.javaClass.simpleName}")
                HttpResult(0, null, 0)
            }
            val queued = handler.post {
                try {
                    uploading = false
                    if (tracking) onAnswer(cfg, batch, still, now, result)
                } finally {
                    release(wake)
                }
            }
            if (!queued) release(wake)
        }
        try {
            uploads.execute(send)
        } catch (_: RejectedExecutionException) {
            // the service is being destroyed at this very moment
            release(wake)
        }
    }

    /** On the worker thread: what the answer means ([TrackRules.outcome]). */
    private fun onAnswer(cfg: TrackerConfig, batch: List<TrackPoint>, still: Boolean, startedAt: Long, result: HttpResult) {
        val wall = System.currentTimeMillis()
        val test = cfg.mode == TrackerConfig.MODE_TEST
        if (test) log.request(wall, result.ok, result.status, result.millis)
        val reply = if (result.ok && !test) IngestCodec.parseReply(result.body) else null
        val outcome = TrackRules.outcome(result.status, answered = reply != null || (test && result.ok), shiftOpen = reply?.shiftOpen ?: true)
        if (outcome == Outcome.STOP) {
            // The answer to a token that has been replaced meanwhile says nothing about the shift that is open now
            if (config?.token != cfg.token) return
            stopTracking(if (reply == null) "ingest_invalid" else "shift_ended")
            update { copy(lastUploadAt = wall, lastStatus = result.status) }
            return
        }
        machine.onUploaded(outcome, batch, still, reply?.accepted ?: batch.size, startedAt, reply?.uploadS)
        val size = synchronized(lock) {
            if (outcome != Outcome.KEEP && buffer.drop(batch) > 0) bufferFile.rewrite(buffer.snapshot())
            buffer.size
        }
        update { copy(lastUploadAt = wall, lastStatus = result.status, buffered = size, rev = reply?.rev ?: rev) }
        when (revs.onReply(reply?.rev, visible)) {
            RevNews.NONE -> Unit
            RevNews.REFRESH -> tell()
            RevNews.ALERT -> {
                tell()
                alertNews()
            }
        }
    }

    // --- helpers ---------------------------------------------------------------------------------------------------

    /** Shows [next] in the lasting notification, if it says something else now. */
    private fun show(next: Notice) {
        if (next == notice || !tracking) return
        notice = next
        try {
            (getSystemService(Context.NOTIFICATION_SERVICE) as NotificationManager).notify(NOTIFICATION_ID, notification(next))
        } catch (e: RuntimeException) {
            Log.w(TAG, "notification refused: ${e.javaClass.simpleName}")
        }
    }

    private fun notification(notice: Notice): Notification {
        val manager = getSystemService(Context.NOTIFICATION_SERVICE) as NotificationManager
        manager.createNotificationChannel(
            NotificationChannel(CHANNEL_ID, getString(R.string.tracking_channel), NotificationManager.IMPORTANCE_LOW).apply {
                description = getString(R.string.tracking_channel_description)
                setShowBadge(false)
            },
        )
        val text = getString(notice.text)
        return NotificationCompat.Builder(this, CHANNEL_ID)
            .setSmallIcon(R.drawable.ic_stat_courier)
            .setContentTitle(getString(notice.title))
            .setContentText(text)
            .setStyle(NotificationCompat.BigTextStyle().bigText(text))
            .setOngoing(true)
            .setOnlyAlertOnce(true)
            .setCategory(NotificationCompat.CATEGORY_SERVICE)
            .setForegroundServiceBehavior(NotificationCompat.FOREGROUND_SERVICE_IMMEDIATE)
            .setContentIntent(openApp())
            .build()
    }

    private fun openApp(): PendingIntent = PendingIntent.getActivity(
        this,
        0,
        Intent(this, MainActivity::class.java).addFlags(Intent.FLAG_ACTIVITY_SINGLE_TOP),
        PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE,
    )

    /**
     * Something of this courier's work changed while nobody looks at the app: a phone that gets no push hears of it
     * here (docs/PHASE7_PLAN.md 7.4). The service knows nothing more, so the text says nothing more. On the offers'
     * channel, which the app makes at its first launch; without it there is nothing to post on.
     */
    private fun alertNews() {
        val manager = getSystemService(Context.NOTIFICATION_SERVICE) as NotificationManager
        try {
            if (manager.getNotificationChannel(OFFERS_CHANNEL_ID) == null) return
            val text = getString(R.string.news_text)
            manager.notify(
                NEWS_ID,
                NotificationCompat.Builder(this, OFFERS_CHANNEL_ID)
                    .setSmallIcon(R.drawable.ic_stat_courier)
                    .setContentTitle(getString(R.string.news_title))
                    .setContentText(text)
                    .setAutoCancel(true)
                    .setContentIntent(openApp())
                    .build(),
            )
        } catch (e: RuntimeException) {
            Log.w(TAG, "notification refused: ${e.javaClass.simpleName}")
        }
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

    /** The lasting notification: whether the location is on, and why. Never a claim that is not true at the moment. */
    private enum class Notice(val title: Int, val text: Int) {
        ON(R.string.tracking_title, R.string.tracking_text),

        /** No order and the store does not follow couriers without one: the phone is not asked for its location. */
        RESTING(R.string.tracking_idle_title, R.string.tracking_idle_text),

        /** Switched off in the phone. */
        OFF(R.string.tracking_off_title, R.string.tracking_off_text),

        /** The field test sends nothing to the store, and must not say it does. */
        TEST(R.string.tracking_test_title, R.string.tracking_test_text),
        ;

        companion object {
            fun of(config: TrackerConfig?, regime: Regime? = null, locationOff: Boolean = false): Notice = when {
                config?.mode == TrackerConfig.MODE_TEST -> TEST
                locationOff -> OFF
                regime == Regime.SILENT -> RESTING
                regime == null && config != null && !config.activeDelivery && !config.trackIdle -> RESTING
                else -> ON
            }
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

        /** This shift's service was found dead when the app was opened: the phone's battery manager stops it. */
        val wasKilled: Boolean = false,
    )

    companion object {
        private const val TAG = "CourierTrack"
        private const val ACTION_STOP = "uz.rizqim.courier.action.STOP_TRACKING"
        private const val CHANNEL_ID = "courier_tracking"
        private const val NOTIFICATION_ID = 7001
        private const val ALARM_REQUEST = 7002
        private const val NEWS_ID = 7003

        /** Made by the Dart side (`CourierPlatform.offersChannelId`). */
        private const val OFFERS_CHANNEL_ID = "courier_offers_v1"
        private const val TICK_MS = 10_000L
        private const val SAMPLE_MS = 60_000L

        /** While GPS works the phone does not sleep, and a timer is enough: no alarm more often than this. */
        private const val MIN_ALARM_S = 60

        @Volatile
        private var instance: LocationService? = null

        /** Set while the Flutter engine lives ([CourierChannel]): called when [state] is worth reading again. */
        @Volatile
        var listener: (() -> Unit)? = null

        /** An activity of the app is on the screen. */
        @Volatile
        private var visible = false

        private fun tell() {
            listener?.invoke()
        }

        /** From [MainActivity]: what the courier now sees for themselves needs no notification. */
        fun setVisible(context: Context, on: Boolean) {
            visible = on
            if (on) (context.getSystemService(Context.NOTIFICATION_SERVICE) as NotificationManager).cancel(NEWS_ID)
        }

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
            if (!TrackRules.urlAllowed(config.url)) return "config"
            if (!hasLocationPermission(app)) return if (hasCoarseOnly(app)) "permission_coarse" else "permission"
            if (!locationEnabled(app)) return "location_off"
            val now = System.currentTimeMillis()
            val running = instance
            val current = TrackerPrefs.load(app)
            if (running != null && current != null) {
                // Already tracking: the new configuration goes straight to the service. Asking the system to start
                // it again could be refused from the background, and a refusal must not take a running shift down
                val again = test && current.mode == config.mode
                val next = config.copy(startedAt = if (again) current.startedAt else now)
                TrackerPrefs.save(app, next)
                if (test && !again) io.execute { EventLog(logPath(app)).start(now, "start", config.label, config.attempt) }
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
            update { copy(wasKilled = false) }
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
            val stayedOn = TrackRules.phoneStayedOn(wanted.startedAt, System.currentTimeMillis(), SystemClock.elapsedRealtime())
            if (launch(app) == null && !test && stayedOn) update { copy(wasKilled = true) }
        }

        /** From [HeartbeatReceiver]. */
        fun poke() {
            instance?.onAlarm()
        }
    }
}

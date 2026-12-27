package uz.rizqim.partner.alert

import android.app.PendingIntent
import android.app.Service
import android.content.Context
import android.content.Intent
import android.content.pm.ServiceInfo
import android.media.AudioAttributes
import android.media.AudioManager
import android.media.MediaPlayer
import android.net.Uri
import android.os.Build
import android.os.Handler
import android.os.IBinder
import android.os.Looper
import android.os.PowerManager
import java.util.concurrent.CountDownLatch
import java.util.concurrent.TimeUnit
import java.util.concurrent.atomic.AtomicInteger

/**
 * V2, the fallback for phone models whose system does not ring the channel sound reliably (docs/PHASE8_PLAN.md 4.2):
 * a foreground service of type `shortService` that plays the ring itself for at most [AlertLimits.MAX_RING_MS].
 * Started only from a high-priority push (the one case in which the background may start a foreground service
 * here); [AlertHandler] never asks for it otherwise.
 *
 * Who wants the sound. Every alert that rings is in [wanted]; the sound goes on while any alert is in it and ends
 * when the last one leaves (a `stop`, a mute, the person's tap or swipe, the limit). Each alert has its own visible
 * notification ([AlertNotifier.postCarried]); the service's own one only says "ringing, tap to silence".
 *
 * One order, one thread. [start] and [stop] may be called from any thread (the messaging service's, the app's);
 * both do their work on the main thread, in the order they were called, and the service's callbacks run there too.
 * So `wanted`, the player and the wake lock are only ever touched by one thread and need no lock.
 *
 * "Context.startForegroundService() did not then call Service.startForeground()" cannot happen through the order
 * of our calls:
 * 1. every start command that came through `startForegroundService` calls `startForeground` as the first thing
 *    [onStartCommand] does, before it looks at anything (also when nothing wants the sound any more);
 * 2. the service is stopped in one place only, [leave], with `stopSelf(startId)` of the last command it received:
 *    the system ignores that call when a newer start is already queued, so a queued start always finds its service
 *    and reaches step 1;
 * 3. nothing calls `stopService`, and a stop request that arrives before the service's start only takes the alert
 *    out of [wanted].
 * What is left is `startForeground` itself throwing (the system took the permission back between the two calls):
 * that is caught, the alerts are handed back to V1, and the service leaves.
 *
 * Whenever it cannot ring it hands the alert back to V1: the channel notification is posted, so the failure of the
 * fallback is never silence. It never returns by itself (START_NOT_STICKY; `shortService` cannot be sticky anyway).
 */
class RingService : Service() {
    private var player: MediaPlayer? = null
    private var playing = false
    private var wakeLock: PowerManager.WakeLock? = null
    private var lastStartId = 0
    private val limit = Runnable { expire("v2_limit") }

    override fun onBind(intent: Intent?): IBinder? = null

    override fun onCreate() {
        super.onCreate()
        instance = this
    }

    override fun onStartCommand(intent: Intent?, flags: Int, startId: Int): Int {
        lastStartId = startId
        if (intent?.action == ACTION_SILENCE) {
            // From a notification (a tap on the service's own one, a swipe of an alert's): an ordinary start, with
            // no promise to enter the foreground
            silence(intent.getStringExtra(EXTRA_TAG), byPerson = true)
            return START_NOT_STICKY
        }
        // Step 1 of the class comment: first, always
        try {
            val notification = AlertNotifier(this).serviceNotification()
            if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.UPSIDE_DOWN_CAKE) {
                startForeground(
                    AlertNotifier.SERVICE_NOTIFICATION_ID,
                    notification,
                    ServiceInfo.FOREGROUND_SERVICE_TYPE_SHORT_SERVICE,
                )
            } else {
                startForeground(AlertNotifier.SERVICE_NOTIFICATION_ID, notification)
            }
        } catch (_: RuntimeException) {
            // ForegroundServiceStartNotAllowedException, SecurityException. V1 rings instead.
            handBack("v2_refused")
            leave()
            return START_NOT_STICKY
        }
        // A stop (or a mute) arrived while the service was starting: it entered the foreground, as it must, and
        // leaves at once
        if (wanted.isEmpty()) {
            leave()
            return START_NOT_STICKY
        }
        holdAwake()
        play()
        main.removeCallbacks(limit)
        main.postDelayed(limit, AlertLimits.MAX_RING_MS)
        return START_NOT_STICKY
    }

    /** Android 14: the system's own limit for a short service ran out. */
    override fun onTimeout(startId: Int) {
        expire("v2_timeout")
    }

    /** Android 15+: the same, with the type. */
    override fun onTimeout(startId: Int, fgsType: Int) {
        expire("v2_timeout")
    }

    override fun onDestroy() {
        main.removeCallbacks(limit)
        release()
        if (instance === this) instance = null
        super.onDestroy()
    }

    /**
     * A partial wake lock for as long as the player plays. A high-priority push wakes the phone for a moment only;
     * without the lock the CPU may go back to sleep with the player and the limit's timer (a Handler counts time
     * the phone is awake). It lets go by itself after [AlertLimits.WAKE_LOCK_MS] whatever happens, and [release]
     * lets it go on every way out (stop, limit, timeout, error, onDestroy).
     */
    private fun holdAwake() {
        try {
            val lock = wakeLock ?: (getSystemService(Context.POWER_SERVICE) as PowerManager)
                .newWakeLock(PowerManager.PARTIAL_WAKE_LOCK, "rizqim:order-alert")
                .also {
                    it.setReferenceCounted(false)
                    wakeLock = it
                }
            lock.acquire(AlertLimits.WAKE_LOCK_MS)
        } catch (_: RuntimeException) {
            // no lock: the ring may be cut short in deep sleep; the next repeat starts it again
        }
    }

    private fun play() {
        if (player != null) {
            // already ringing: the new alert only renewed the limit. It is heard like the others.
            if (playing) notePlaying()
            return
        }
        val first = wanted.values.first()
        val audio = getSystemService(Context.AUDIO_SERVICE) as AudioManager
        // Never over a call (the handler asks before it starts the service; this is the call that began since).
        // AudioManager.getMode needs no permission: MODE_RINGTONE, MODE_IN_CALL, MODE_IN_COMMUNICATION,
        // MODE_CALL_SCREENING. The alerts' own notifications stay, and they vibrate.
        if (inCall(audio)) {
            noteAll("v2_in_call")
            wanted.clear()
            leave()
            return
        }
        try {
            val created = MediaPlayer()
            player = created
            created.setAudioAttributes(
                AudioAttributes.Builder()
                    // The same audio path the channel sound would use on this phone (4.8 measures both)
                    .setUsage(
                        if (first.path == AlertModes.PATH_PLAIN) AudioAttributes.USAGE_NOTIFICATION else AudioAttributes.USAGE_ALARM,
                    )
                    .setContentType(AudioAttributes.CONTENT_TYPE_SONIFICATION)
                    .build(),
            )
            created.setDataSource(this, AlertNotifier.soundUri(this))
            created.isLooping = true
            created.setOnPreparedListener {
                if (player === it) {
                    it.start()
                    playing = true
                    notePlaying()
                }
            }
            created.setOnErrorListener { _, _, _ ->
                handBack("v2_failed")
                leave()
                true
            }
            created.prepareAsync()
        } catch (_: Exception) {
            // IOException, IllegalStateException, SecurityException: no sound from here
            handBack("v2_failed")
            leave()
        }
    }

    /** The player plays: every alert it plays for gets its note, once. Volume zero is said, not hidden. */
    private fun notePlaying() {
        for (alert in wanted.values) {
            if (alert.noted) continue
            alert.noted = true
            val heard = AlertNotifier.pathVolume(this, alert.path) > 0
            note(alert, if (heard) "v2_playing" else "v2_volume0")
        }
    }

    /** The fallback could not ring: V1's channel notification rings in its place, and the journal says so. */
    private fun handBack(note: String) {
        val alerts = wanted.values.toList()
        wanted.clear()
        for (alert in alerts) {
            try {
                note(alert, note)
                AlertNotifier(this).postAlarm(alert.tag, alert.message, alert.path)
            } catch (_: RuntimeException) {
                // nothing more to try
            }
        }
    }

    private fun expire(note: String) {
        // `v2_limit` is the plan's 40 s and needs no line; the system's own timeout does
        if (note == "v2_timeout") noteAll(note)
        wanted.clear()
        leave()
    }

    /** [tag] (`null`: every alert) no longer wants the sound. */
    private fun silence(tag: String?, byPerson: Boolean) {
        val gone = if (tag == null) wanted.values.toList() else listOfNotNull(wanted[tag])
        if (tag == null) wanted.clear() else wanted.remove(tag)
        if (byPerson) for (alert in gone) note(alert, "v2_silenced")
        if (wanted.isEmpty()) leave()
    }

    private fun noteAll(note: String) {
        for (alert in wanted.values) note(alert, note)
    }

    private fun note(alert: Wanted, note: String) {
        try {
            AlertRuntime.log(this).note(AlertRuntime.stamp(this), note, alert.tag, alert.seq)
        } catch (_: RuntimeException) {
            // the journal is a measurement, never a reason to fail
        }
    }

    /** The one way out: the sound and the wake lock end, and the service stops unless a newer start is queued. */
    private fun leave() {
        main.removeCallbacks(limit)
        release()
        try {
            stopForeground(STOP_FOREGROUND_REMOVE)
        } catch (_: RuntimeException) {
            // not in the foreground
        }
        // Step 2 of the class comment: ignored by the system when a start came after `lastStartId`
        stopSelf(lastStartId)
    }

    private fun release() {
        playing = false
        val current = player
        player = null
        if (current != null) {
            try {
                current.setOnErrorListener(null)
                current.setOnPreparedListener(null)
                current.release()
            } catch (_: RuntimeException) {
                // already released
            }
        }
        try {
            wakeLock?.let { if (it.isHeld) it.release() }
        } catch (_: RuntimeException) {
            // timed out by itself in this very moment
        }
    }

    /** An alert the sound is wanted for. */
    private class Wanted(val tag: String, val message: AlertMessage, val path: String) {
        var noted = false
        val seq: Long
            get() = when (message) {
                is AlertMessage.Ring -> message.seq
                is AlertMessage.Test -> message.seq
                is AlertMessage.Stop -> 0
            }
    }

    /** One request to start, made on any thread and carried out on the main one. */
    private class Request(val context: Context, val alert: Wanted) {
        /** 0 waiting, 1 carried out (or being), 2 given up by the caller. */
        val state = AtomicInteger(0)

        @Volatile
        var started = false

        fun run() {
            if (!state.compareAndSet(0, 1)) return
            wanted.remove(alert.tag)
            wanted[alert.tag] = alert
            started = try {
                context.startForegroundService(Intent(context, RingService::class.java).setAction(ACTION_RING))
                true
            } catch (_: RuntimeException) {
                // ForegroundServiceStartNotAllowedException (Android 12+), SecurityException
                wanted.remove(alert.tag)
                false
            }
        }
    }

    companion object {
        private const val ACTION_RING = "uz.rizqim.partner.alert.RING"
        private const val ACTION_SILENCE = "uz.rizqim.partner.alert.SILENCE"
        private const val EXTRA_TAG = "tag"

        /** How long a caller waits for the main thread; after that V1 rings instead. */
        private const val START_WAIT_MS = 3_000L

        private val main = Handler(Looper.getMainLooper())

        /** The alerts the sound is wanted for, oldest first. Main thread only. */
        private val wanted = LinkedHashMap<String, Wanted>()

        /** Main thread only. */
        private var instance: RingService? = null

        /**
         * Asks the system to start the service for [tag]; `false` when the system refuses, or when the main thread
         * did not get to it in [START_WAIT_MS] (the request is then withdrawn, so the caller's V1 alarm is the only
         * sound).
         */
        fun start(context: Context, tag: String, message: AlertMessage, path: String): Boolean {
            val request = Request(context.applicationContext, Wanted(tag, message, path))
            if (Looper.myLooper() == Looper.getMainLooper()) {
                request.run()
                return request.started
            }
            val done = CountDownLatch(1)
            main.post {
                request.run()
                done.countDown()
            }
            try {
                if (!done.await(START_WAIT_MS, TimeUnit.MILLISECONDS) && request.state.compareAndSet(0, 2)) return false
                // it is being carried out right now: its answer is a moment away
                done.await(START_WAIT_MS, TimeUnit.MILLISECONDS)
            } catch (_: InterruptedException) {
                Thread.currentThread().interrupt()
                if (request.state.compareAndSet(0, 2)) return false
            }
            return request.started
        }

        /**
         * [tag] (`null`: every alert) no longer wants the sound; it ends when nothing wants it. [byPerson]: somebody
         * silenced it by hand (journalled as `v2_silenced`), as opposed to a `stop` or a mute.
         */
        fun stop(context: Context, tag: String?, byPerson: Boolean) {
            main.post {
                val running = instance
                if (running != null) {
                    running.silence(tag, byPerson)
                } else if (tag == null) {
                    // not started yet (or never): its start command finds nothing wanted and leaves
                    wanted.clear()
                } else {
                    wanted.remove(tag)
                }
            }
        }

        /** What a tap on the service's notification ([tag] `null`) or a swipe of an alert's notification sends. */
        fun silenceIntent(context: Context, tag: String?): PendingIntent {
            val intent = Intent(context, RingService::class.java)
                .setAction(ACTION_SILENCE)
                // one PendingIntent per alert
                .setData(Uri.fromParts("rizqim-silence", tag ?: "all", null))
            if (tag != null) intent.putExtra(EXTRA_TAG, tag)
            return PendingIntent.getService(context, 0, intent, PendingIntent.FLAG_IMMUTABLE or PendingIntent.FLAG_UPDATE_CURRENT)
        }

        /** A call is ringing or going on. No permission is needed to read the audio mode. */
        fun inCall(audio: AudioManager): Boolean = when (audio.mode) {
            AudioManager.MODE_RINGTONE, AudioManager.MODE_IN_CALL, AudioManager.MODE_IN_COMMUNICATION -> true
            else -> Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q && audio.mode == AudioManager.MODE_CALL_SCREENING
        }
    }
}

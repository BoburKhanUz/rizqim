package uz.rizqim.partner.alert

import android.app.KeyguardManager
import android.content.Context
import android.media.AudioManager
import android.os.SystemClock
import android.provider.Settings
import java.io.File
import java.io.IOException
import java.util.concurrent.Executors
import java.util.concurrent.ScheduledExecutorService

/**
 * The one set of alert objects of the process: the two files must have a single owner, because the messaging
 * service's thread, the fallback service and the app's channel all reach them.
 */
object AlertRuntime {
    /** File work and delayed local rings asked for by the app; never the main thread. */
    val io: ScheduledExecutorService = Executors.newSingleThreadScheduledExecutor()

    @Volatile
    private var handler: AlertHandler? = null

    @Volatile
    private var log: ReceiptLog? = null

    @Volatile
    private var flutterSeen = false

    /** The open app's Dart side (an activity with an engine sets it); `null` in a process a push started. */
    interface Listener {
        /** A new ring, a stop or a test was handled. */
        fun alert(message: AlertMessage)

        /** What the in-app ring sounds like now ([InAppRing]). */
        fun ringing(state: String)
    }

    @Volatile
    var listener: Listener? = null

    /** Not backed up, not transferred to a new phone (and the app has backups off altogether). */
    private fun dir(context: Context): File = File(context.applicationContext.noBackupFilesDir, "alert")

    fun log(context: Context): ReceiptLog {
        log?.let { return it }
        synchronized(this) {
            return log ?: ReceiptLog(File(dir(context), "receipts.txt")).also { log = it }
        }
    }

    fun handler(context: Context): AlertHandler {
        handler?.let { return it }
        synchronized(this) {
            handler?.let { return it }
            val app = context.applicationContext
            val notifier = AlertNotifier(app)
            val settings = AlertSettings(app)
            return AlertHandler(
                seen = SeenStore(File(dir(app), "seen.txt")),
                log = log(app),
                effects = notifier,
                // Each read by itself: the handler takes the ringing answer for one that throws
                probe = object : AlertProbe {
                    override fun front() = AppFront.front

                    // Reading the filter needs no permission and no policy access (4.2)
                    override fun dnd() = AlertModels.isDnd(notifier.interruptionFilter())

                    override fun dndCheck() = settings.dndCheck

                    override fun v2() = settings.v2

                    override fun path() = settings.path

                    override fun inCall() = RingService.inCall(app.getSystemService(Context.AUDIO_SERVICE) as AudioManager)

                    override fun volume() = AlertNotifier.pathVolume(app, AlertModes.PATH_ALARM)

                    override fun locked() = (app.getSystemService(Context.KEYGUARD_SERVICE) as KeyguardManager).isKeyguardLocked

                    override fun flutterLoaded() = AlertRuntime.flutterLoaded()
                },
                sound = AppRinger(
                    app,
                    later = { work -> later(app, work) },
                    told = { state -> listener?.ringing(state) },
                ),
                // For the journal's lines; AlertHandler uses it for nothing else
                now = { stamp(app) },
            ).also { handler = it }
        }
    }

    /** Work of the handler off the caller's thread, in the order it was asked for. */
    fun later(context: Context, work: AlertHandler.() -> Unit) {
        io.execute {
            try {
                handler(context).work()
            } catch (_: RuntimeException) {
                // a system service that failed: the next push or the next change of the screen puts it right
            }
        }
    }

    /**
     * The phone's time for a journal line. The wall clock is what the user (or a wrong network) set it to, so two
     * more things are written with it: the milliseconds since the phone started, sleep included, which no setting
     * moves, and the number of that start (`Settings.Global.BOOT_COUNT`, readable without a permission), because
     * the count begins again with every start. The app turns the pair into the server's time when it reads the
     * journal (partner_data: `TimeFix`). `x`: the start's number could not be read; such a line is never corrected.
     */
    fun stamp(context: Context): Stamp {
        val boot = try {
            Settings.Global.getInt(context.contentResolver, Settings.Global.BOOT_COUNT).toString()
        } catch (_: Settings.SettingNotFoundException) {
            "x"
        } catch (_: RuntimeException) {
            "x"
        }
        return Stamp(System.currentTimeMillis(), SystemClock.elapsedRealtime(), boot)
    }

    /**
     * Whether the Flutter engine's library is mapped into this process. The alert path never asks for it, so in a
     * process that a push started the answer is `false`; the journal carries it with every receipt, which is how a
     * phone proves "no engine in a cold process" (ALERT_NOTES.md). Reads the process's own map and touches no
     * Flutter class.
     */
    fun flutterLoaded(): Boolean {
        if (flutterSeen) return true
        try {
            File("/proc/self/maps").bufferedReader().use { reader ->
                while (true) {
                    val line = reader.readLine() ?: break
                    if (line.endsWith("libflutter.so")) {
                        flutterSeen = true
                        return true
                    }
                }
            }
        } catch (_: IOException) {
            // unreadable: unknown is reported as not loaded
        } catch (_: SecurityException) {
            // the same
        }
        return false
    }
}

package uz.rizqim.partner.alert

import android.app.NotificationManager
import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent
import android.content.IntentFilter
import android.media.AudioManager
import android.os.Build
import android.os.Handler
import android.os.Looper

/**
 * While an alarm may be sounding outside the open app: Do Not Disturb that is switched on and a call that comes in end
 * it ([AlertHandler.phoneChanged]). The system tells of both; nothing is asked again and again. Registered for the
 * longest ring and no longer, needs no permission, and is not in the manifest (a receiver there would start the app).
 *
 * What it cannot do (ALERT_NOTES.md, phone list): a process that was killed or frozen after the push hears of nothing,
 * and before Android 12 the system does not tell an app of a call.
 */
object PhoneWatch {
    private val main = Handler(Looper.getMainLooper())

    /** Main thread only, as everything below; `null`: not listening. */
    private var app: Context? = null
    private var mode: AudioManager.OnModeChangedListener? = null
    private val end = Runnable { stop() }

    private val filter = object : BroadcastReceiver() {
        override fun onReceive(context: Context, intent: Intent) = changed(context)
    }

    /** An alarm was started: listens for as long as it can sound. */
    fun ringing(context: Context) {
        val app = context.applicationContext
        main.post {
            main.removeCallbacks(end)
            main.postDelayed(end, AlertLimits.RING_TIMEOUT_MS)
            if (this.app == null) listen(app)
            // What changed between the look before the alarm and now was told to nobody
            changed(app)
        }
    }

    private fun changed(context: Context) = AlertRuntime.later(context) { phoneChanged() }

    private fun listen(app: Context) {
        this.app = app
        try {
            val wanted = IntentFilter(NotificationManager.ACTION_INTERRUPTION_FILTER_CHANGED)
            if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
                app.registerReceiver(filter, wanted, Context.RECEIVER_NOT_EXPORTED)
            } else {
                app.registerReceiver(filter, wanted)
            }
        } catch (_: RuntimeException) {
            // the ring goes on as it began
        }
        if (Build.VERSION.SDK_INT < Build.VERSION_CODES.S) return
        try {
            val listener = AudioManager.OnModeChangedListener { changed(app) }
            (app.getSystemService(Context.AUDIO_SERVICE) as AudioManager)
                .addOnModeChangedListener(app.mainExecutor, listener)
            mode = listener
        } catch (_: RuntimeException) {
            // the same
        }
    }

    private fun stop() {
        val app = this.app ?: return
        this.app = null
        try {
            app.unregisterReceiver(filter)
        } catch (_: RuntimeException) {
            // it was not registered
        }
        val listener = mode ?: return
        mode = null
        if (Build.VERSION.SDK_INT < Build.VERSION_CODES.S) return
        try {
            (app.getSystemService(Context.AUDIO_SERVICE) as AudioManager).removeOnModeChangedListener(listener)
        } catch (_: RuntimeException) {
            // the same
        }
    }
}

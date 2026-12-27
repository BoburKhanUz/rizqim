package uz.rizqim.partner.alert

import android.content.Context
import android.media.AudioAttributes
import android.media.MediaPlayer
import android.os.Handler
import android.os.Looper

/**
 * The sound of the open app: the alarm channel's own ring on the alarm path (heard in silent and vibrate mode), looping
 * until [InAppRing] stops it. Played here and not by a Dart package, so that the same lock that decides about the
 * notifications decides about this sound, and so that a busy or stuck Dart side cannot end it.
 *
 * The screen is on while it plays: no wake lock. No audio focus is asked for (ALERT_NOTES.md: an alarm must not wait).
 * The player is touched on the main thread only; every call to [handler] leaves it.
 */
class AppRinger(
    private val app: Context,
    /** Later work of the handler, never on the main thread. */
    private val later: (AlertHandler.() -> Unit) -> Unit,
    private val told: (String) -> Unit,
) : AppSound {
    private val main = Handler(Looper.getMainLooper())
    private var player: MediaPlayer? = null
    private var watching = false
    private val second = object : Runnable {
        override fun run() {
            if (!watching) return
            later { tick() }
            main.postDelayed(this, SECOND_MS)
        }
    }

    override fun play() {
        main.post { start() }
    }

    override fun stop() {
        main.post { release() }
    }

    override fun watch(on: Boolean) {
        main.post {
            main.removeCallbacks(second)
            watching = on
            if (on) main.postDelayed(second, SECOND_MS)
        }
    }

    override fun told(state: String) = told.invoke(state)

    private fun start() {
        release()
        try {
            val created = MediaPlayer()
            player = created
            created.setAudioAttributes(
                AudioAttributes.Builder()
                    .setUsage(AudioAttributes.USAGE_ALARM)
                    .setContentType(AudioAttributes.CONTENT_TYPE_SONIFICATION)
                    .build(),
            )
            created.setDataSource(app, AlertNotifier.soundUri(app))
            created.isLooping = true
            created.setOnPreparedListener { if (player === it) it.start() }
            created.setOnErrorListener { failing, _, _ ->
                if (player === failing) failed()
                true
            }
            created.prepareAsync()
        } catch (_: Exception) {
            // IOException, IllegalStateException, SecurityException
            failed()
        }
    }

    private fun failed() {
        release()
        later { soundFailed() }
    }

    private fun release() {
        val current = player ?: return
        player = null
        try {
            current.setOnPreparedListener(null)
            current.setOnErrorListener(null)
            current.release()
        } catch (_: RuntimeException) {
            // already released
        }
    }

    private companion object {
        const val SECOND_MS = 1_000L
    }
}

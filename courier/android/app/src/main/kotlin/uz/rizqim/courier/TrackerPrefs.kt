package uz.rizqim.courier

import android.content.Context
import android.content.SharedPreferences

/**
 * What the location service needs to work without the Flutter engine: where to send, with which ingest token, and in
 * which regime. Nothing else of the session is here (docs/PHASE7_PLAN.md 3.1: the service knows the ingest token
 * only). App-private preferences; the app is excluded from backups (allowBackup=false, data_extraction_rules.xml).
 */
data class TrackerConfig(
    /** [MODE_TEST]: the field test (GET to a health address); [MODE_INGEST]: `POST /courier/locations`. */
    val mode: String,
    val url: String,
    val token: String?,
    val activeDelivery: Boolean,
    val trackIdle: Boolean,
) {
    companion object {
        const val MODE_TEST = "test"
        const val MODE_INGEST = "ingest"
    }
}

object TrackerPrefs {
    private const val FILE = "courier_tracker"
    private const val WANTED = "wanted"
    private const val MODE = "mode"
    private const val URL = "url"
    private const val TOKEN = "token"
    private const val ACTIVE = "active_delivery"
    private const val TRACK_IDLE = "track_idle"
    private const val LAST_STOP = "last_stop"

    private fun prefs(context: Context): SharedPreferences =
        context.applicationContext.getSharedPreferences(FILE, Context.MODE_PRIVATE)

    /** The tracking the courier asked for and has not stopped; `null` when there is none. */
    fun load(context: Context): TrackerConfig? {
        val p = prefs(context)
        if (!p.getBoolean(WANTED, false)) return null
        val url = p.getString(URL, null) ?: return null
        return TrackerConfig(
            mode = p.getString(MODE, TrackerConfig.MODE_INGEST) ?: TrackerConfig.MODE_INGEST,
            url = url,
            token = p.getString(TOKEN, null),
            activeDelivery = p.getBoolean(ACTIVE, false),
            trackIdle = p.getBoolean(TRACK_IDLE, true),
        )
    }

    fun save(context: Context, config: TrackerConfig) {
        prefs(context).edit()
            .putBoolean(WANTED, true)
            .putString(MODE, config.mode)
            .putString(URL, config.url)
            .putString(TOKEN, config.token)
            .putBoolean(ACTIVE, config.activeDelivery)
            .putBoolean(TRACK_IDLE, config.trackIdle)
            .remove(LAST_STOP)
            .apply()
    }

    /** Tracking is over: the token goes with it. [reason]: `user`, `shift_ended`, `ingest_invalid`, `refused`. */
    fun clear(context: Context, reason: String) {
        prefs(context).edit()
            .putBoolean(WANTED, false)
            .remove(TOKEN)
            .putString(LAST_STOP, reason)
            .apply()
    }

    fun lastStop(context: Context): String? = prefs(context).getString(LAST_STOP, null)
}

package uz.rizqim.courier

import android.annotation.SuppressLint
import android.content.Context
import android.content.SharedPreferences
import uz.rizqim.courier.track.BufferFile
import uz.rizqim.courier.track.TrackRules
import uz.rizqim.courier.track.TrackSettings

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
    /** Field test, walking rows: never leave the active regime ([uz.rizqim.courier.track.TrackRules.regime]). */
    val keepActive: Boolean = false,
    /** Field test: the row of the table and the attempt this run measures; written into the journal's start line. */
    val label: String = "",
    val attempt: String = "",
    /**
     * Wall clock, set by [LocationService.start]: a field test's start (it expires by it), or when this ingest token was
     * taken (a token that cannot be alive any more is thrown away).
     */
    val startedAt: Long = 0L,
    /** The server's numbers (`gps`). */
    val settings: TrackSettings = TrackSettings(),
) {
    /** Never the token: this text may end up in a log or a crash report. */
    override fun toString(): String = "TrackerConfig($mode, order=$activeDelivery, idle=$trackIdle)"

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
    private const val KEEP_ACTIVE = "keep_active"
    private const val LABEL = "label"
    private const val ATTEMPT = "attempt"
    private const val STARTED_AT = "started_at"
    private const val SETTINGS = "settings"
    private const val LAST_STOP = "last_stop"

    private fun prefs(context: Context): SharedPreferences =
        context.applicationContext.getSharedPreferences(FILE, Context.MODE_PRIVATE)

    private fun buffer(context: Context) = BufferFile(LocationService.bufferPath(context.applicationContext))

    /**
     * The tracking the courier asked for and has not stopped; `null` when there is none. A field test that nobody
     * stopped is over after a few hours: it must not start tracking again days later. Neither must a shift whose token
     * is a day old.
     */
    fun load(context: Context): TrackerConfig? = load(prefs(context), buffer(context))

    internal fun load(p: SharedPreferences, buffer: BufferFile): TrackerConfig? {
        if (!p.getBoolean(WANTED, false)) return null
        val url = p.getString(URL, null) ?: return null
        val config = TrackerConfig(
            mode = p.getString(MODE, TrackerConfig.MODE_INGEST) ?: TrackerConfig.MODE_INGEST,
            url = url,
            token = p.getString(TOKEN, null),
            activeDelivery = p.getBoolean(ACTIVE, false),
            trackIdle = p.getBoolean(TRACK_IDLE, true),
            keepActive = p.getBoolean(KEEP_ACTIVE, false),
            label = p.getString(LABEL, null) ?: "",
            attempt = p.getString(ATTEMPT, null) ?: "",
            startedAt = p.getLong(STARTED_AT, 0L),
            settings = TrackSettings.parseLine(p.getString(SETTINGS, null)) ?: TrackSettings(),
        )
        val now = System.currentTimeMillis()
        val over = if (config.mode == TrackerConfig.MODE_TEST) {
            TrackRules.testExpired(config.startedAt, now)
        } else {
            TrackRules.tokenOutlived(config.startedAt, now)
        }
        if (over) {
            clear(p, buffer, "expired")
            return null
        }
        return config
    }

    fun save(context: Context, config: TrackerConfig) = save(prefs(context), config)

    internal fun save(p: SharedPreferences, config: TrackerConfig) {
        p.edit()
            .putBoolean(WANTED, true)
            .putString(MODE, config.mode)
            .putString(URL, config.url)
            .putString(TOKEN, config.token)
            .putBoolean(ACTIVE, config.activeDelivery)
            .putBoolean(TRACK_IDLE, config.trackIdle)
            .putBoolean(KEEP_ACTIVE, config.keepActive)
            .putString(LABEL, config.label)
            .putString(ATTEMPT, config.attempt)
            .putLong(STARTED_AT, config.startedAt)
            .putString(SETTINGS, config.settings.toLine())
            .remove(LAST_STOP)
            .apply()
    }

    /**
     * Tracking is over: the token goes with it, and everything else but the reason. `commit`, not `apply`: the process
     * may be gone a moment later, and the token must not outlive the shift on the phone. Nor must the points that were not
     * sent: whoever clears here may be the last one who knows of them (`expired` is noticed with no service left, and the
     * app asks for no stop then). [reason]: `user`, `shift_ended`, `ingest_invalid`, `refused`, `permission`, `expired`.
     */
    fun clear(context: Context, reason: String) = clear(prefs(context), buffer(context), reason)

    @SuppressLint("ApplySharedPref")
    internal fun clear(p: SharedPreferences, buffer: BufferFile, reason: String) {
        p.edit()
            .clear()
            .putString(LAST_STOP, reason)
            .commit()
        buffer.clear()
    }

    fun lastStop(context: Context): String? = prefs(context).getString(LAST_STOP, null)
}

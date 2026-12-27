package uz.rizqim.courier.device

/**
 * The small decisions of [uz.rizqim.courier.DeviceChannel] that do not need Android to be tested
 * (`src/test/kotlin/.../device/DeviceRulesTest.kt`).
 */
object DeviceRules {
    /** How long the in-app ring plays when the caller names no limit. */
    const val RING_DEFAULT_MS = 180_000L

    /** No ring shorter than a second, none longer than ten minutes, whatever the caller asks. */
    const val RING_MIN_MS = 1_000L
    const val RING_MAX_MS = 600_000L

    // android.media.AudioManager.MODE_*: constants of the platform, stable since API 1 / 11
    private const val MODE_RINGTONE = 1
    private const val MODE_IN_CALL = 2
    private const val MODE_IN_COMMUNICATION = 3

    fun ringLimit(asked: Long): Long = when {
        asked < RING_MIN_MS -> RING_MIN_MS
        asked > RING_MAX_MS -> RING_MAX_MS
        else -> asked
    }

    /** A call is being signalled or is on (telephony or VoIP): the ring stays silent. */
    fun inCall(audioMode: Int): Boolean =
        audioMode == MODE_RINGTONE || audioMode == MODE_IN_CALL || audioMode == MODE_IN_COMMUNICATION

    /**
     * A channel id the settings page may be asked for: the app's own ids are short lower-case words. Anything else
     * (nothing, or a string that is not an id) opens the app's notification page instead.
     */
    fun channelIdAllowed(id: String?): Boolean {
        if (id == null || id.isEmpty() || id.length > 64) return false
        for (c in id) {
            if (!(c in 'a'..'z' || c in '0'..'9' || c == '_')) return false
        }
        return true
    }
}

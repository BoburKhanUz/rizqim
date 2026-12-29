package uz.rizqim.courier.track

/**
 * What the server tunes (`gps` of `GET /courier/me`); the defaults are the numbers of docs/PHASE7_PLAN.md, "K3-S0 da
 * aniqlangan". The rules the server does not send are the constants of [TrackRules].
 */
data class TrackSettings(
    /** With an order, on the way: a point every so many seconds and metres, an upload every so many seconds. */
    val activeSampleS: Int = 10,
    val activeDistanceM: Int = 25,
    val activeUploadS: Int = 30,
    /** Without an order, when the store follows them too (`track_idle`). */
    val idleSampleS: Int = 60,
    val idleDistanceM: Int = 150,
    val idleUploadS: Int = 120,
    /** With an order, standing: how often the phone looks whether it has left, and says that it is still there. */
    val pausedSampleS: Int = 60,
    /** Without an order and standing, or not followed at all: one sign of life this often. */
    val heartbeatS: Int = 300,
    val maxBatch: Int = 50,
    val maxAgeS: Int = 300,
) {
    /** For the phone's own storage: the service comes back without the Flutter engine. */
    fun toLine(): String = listOf(
        activeSampleS, activeDistanceM, activeUploadS, idleSampleS, idleDistanceM, idleUploadS, pausedSampleS, heartbeatS, maxBatch, maxAgeS,
    ).joinToString(";")

    companion object {
        /** The server's numbers, held within what a phone can do: a slip in a setting must not drain or silence it. */
        fun of(values: Map<String, Int?>): TrackSettings {
            val d = TrackSettings()
            fun n(key: String, default: Int, range: IntRange) = (values[key] ?: default).coerceIn(range)
            return TrackSettings(
                activeSampleS = n("activeSampleS", d.activeSampleS, 5..300),
                activeDistanceM = n("activeDistanceM", d.activeDistanceM, 0..1000),
                activeUploadS = n("activeUploadS", d.activeUploadS, TrackRules.MIN_UPLOAD_GAP_S..TrackRules.MAX_UPLOAD_S),
                idleSampleS = n("idleSampleS", d.idleSampleS, 10..900),
                idleDistanceM = n("idleDistanceM", d.idleDistanceM, 0..5000),
                idleUploadS = n("idleUploadS", d.idleUploadS, 30..TrackRules.MAX_UPLOAD_S),
                pausedSampleS = n("pausedSampleS", d.pausedSampleS, 20..300),
                heartbeatS = n("heartbeatS", d.heartbeatS, 60..TrackRules.MAX_UPLOAD_S),
                maxBatch = n("maxBatch", d.maxBatch, 1..PointBuffer.CAPACITY),
                maxAgeS = n("maxAgeS", d.maxAgeS, 60..600),
            )
        }

        /** `null` for anything that is not a whole line of [toLine]. */
        fun parseLine(line: String?): TrackSettings? {
            val n = line?.split(';')?.map { it.toIntOrNull() ?: return null } ?: return null
            if (n.size != 10) return null
            return TrackSettings(n[0], n[1], n[2], n[3], n[4], n[5], n[6], n[7], n[8], n[9])
        }
    }
}

package uz.rizqim.courier.track

import java.util.Locale

/**
 * One location fix as it is buffered and sent (docs/PHASE7_PLAN.md 7.2, `POST /courier/locations`). Pure JVM: no
 * Android type in this package, so the rules are tested with plain JUnit (`app/src/test`).
 *
 * [t] is epoch milliseconds (the phone's clock when the fix was taken), [at] the same moment by the clock that never
 * jumps (`elapsedRealtime`, milliseconds since the phone started): ages and the time sent to the server are counted
 * from [at], [t] only tells whether the phone was restarted since ([sameClocks]). [acc] metres, [spd] metres per second, [hdg] degrees, [bat] percent.
 */
data class TrackPoint(
    val t: Long,
    val at: Long,
    val lat: Double,
    val lng: Double,
    val acc: Float,
    val spd: Float? = null,
    val hdg: Float? = null,
    val bat: Int? = null,
    val mock: Boolean = false,
) {
    /** A fix that can exist on Earth; (0, 0) is what a broken provider reports. */
    val isValid: Boolean
        get() = lat in -90.0..90.0 && lng in -180.0..180.0 && !(lat == 0.0 && lng == 0.0) &&
            !lat.isNaN() && !lng.isNaN() && !acc.isNaN() && acc >= 0f && t > 0

    /**
     * Whether [at] still belongs to the running clock: after a restart of the phone that clock began anew, and a point
     * read from the file would get a wrong time. A date changed by the user looks the same; those few points are lost.
     */
    fun sameClocks(wallNow: Long, elapsedNow: Long): Boolean =
        at <= elapsedNow && Math.abs((wallNow - t) - (elapsedNow - at)) < 60_000L

    /**
     * One line of the buffer file. The trailing [END] proves the line was written whole: a line cut by a power loss
     * has no terminator and is dropped on load instead of being read as a shorter number.
     */
    fun toLine(): String = buildString {
        append(t).append(SEP)
        append(at).append(SEP)
        append(String.format(Locale.US, "%.6f", lat)).append(SEP)
        append(String.format(Locale.US, "%.6f", lng)).append(SEP)
        append(String.format(Locale.US, "%.1f", acc)).append(SEP)
        append(spd?.let { String.format(Locale.US, "%.1f", it) } ?: "").append(SEP)
        append(hdg?.let { String.format(Locale.US, "%.0f", it) } ?: "").append(SEP)
        append(bat?.toString() ?: "").append(SEP)
        append(if (mock) "1" else "0").append(SEP)
        append(END)
    }

    companion object {
        private const val SEP = ';'
        private const val END = "."

        /** `null` for anything that is not a whole, valid line. */
        fun parseLine(line: String): TrackPoint? {
            val parts = line.split(SEP)
            if (parts.size != 10 || parts[9] != END) return null
            return try {
                TrackPoint(
                    t = parts[0].toLong(),
                    at = parts[1].toLong(),
                    lat = parts[2].toDouble(),
                    lng = parts[3].toDouble(),
                    acc = parts[4].toFloat(),
                    spd = parts[5].ifEmpty { null }?.toFloat(),
                    hdg = parts[6].ifEmpty { null }?.toFloat(),
                    bat = parts[7].ifEmpty { null }?.toInt(),
                    mock = parts[8] == "1",
                ).takeIf { it.isValid }
            } catch (_: NumberFormatException) {
                null
            }
        }
    }
}

/** Great-circle distance in metres. */
fun distanceMeters(a: TrackPoint, b: TrackPoint): Double {
    val r = 6_371_000.0
    val dLat = Math.toRadians(b.lat - a.lat)
    val dLng = Math.toRadians(b.lng - a.lng)
    val h = Math.sin(dLat / 2).let { it * it } +
        Math.cos(Math.toRadians(a.lat)) * Math.cos(Math.toRadians(b.lat)) * Math.sin(dLng / 2).let { it * it }
    return 2 * r * Math.asin(Math.min(1.0, Math.sqrt(h)))
}

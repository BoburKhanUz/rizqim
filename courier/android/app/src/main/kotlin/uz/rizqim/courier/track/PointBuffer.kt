package uz.rizqim.courier.track

/**
 * The points the server has not taken yet (docs/PHASE7_PLAN.md, "Eski nuqtalar va bufer"): one batch at most. Only the
 * newest point matters to anybody, so a full buffer lets the oldest go, and nothing older than `max_age_s` is sent.
 * Oldest first.
 *
 * Not thread-safe: the owner serialises access.
 */
class PointBuffer(initial: List<TrackPoint> = emptyList()) {
    private val points = ArrayList<TrackPoint>()

    init {
        for (p in initial) add(p)
    }

    val size: Int get() = points.size

    val last: TrackPoint? get() = points.lastOrNull()

    fun snapshot(): List<TrackPoint> = points.toList()

    /** Adds [point]; true when an old one fell out, so the file must be rewritten. */
    fun add(point: TrackPoint): Boolean {
        val full = points.size >= CAPACITY
        if (full) points.removeAt(0)
        points.add(point)
        return full
    }

    /** The oldest [max] points (the next batch); nothing is removed until [drop]. */
    fun batch(max: Int): List<TrackPoint> = points.subList(0, minOf(max, points.size)).toList()

    /** Removes a batch, and nothing taken since. Returns how many went. */
    fun drop(batch: List<TrackPoint>): Int {
        val until = batch.lastOrNull()?.at ?: return 0
        val before = points.size
        points.removeAll { it.at <= until }
        return before - points.size
    }

    /** Removes the points older than [maxAgeS] at [now] (`elapsedRealtime`). Returns how many went. */
    fun expire(now: Long, maxAgeS: Int): Int {
        val before = points.size
        val oldest = now - maxAgeS * 1000L
        points.removeAll { it.at < oldest }
        return before - points.size
    }

    companion object {
        /** `max_batch` of the contract. */
        const val CAPACITY = 50
    }
}

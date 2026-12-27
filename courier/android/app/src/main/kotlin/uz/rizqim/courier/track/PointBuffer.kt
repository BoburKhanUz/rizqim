package uz.rizqim.courier.track

/**
 * The phone's buffer of points not yet taken by the server (docs/PHASE7_PLAN.md 7.5): at most [capacity] points
 * (2 000); when it is full the oldest half is thinned (every second point of it goes), so a long time without a
 * connection keeps the whole way at a lower density instead of losing its beginning. Oldest first.
 *
 * Not thread-safe: the owner serialises access.
 */
class PointBuffer(private val capacity: Int = 2000, initial: List<TrackPoint> = emptyList()) {
    private val points = ArrayList<TrackPoint>()

    init {
        require(capacity >= 4) { "capacity" }
        for (p in initial) add(p)
    }

    val size: Int get() = points.size

    val last: TrackPoint? get() = points.lastOrNull()

    fun snapshot(): List<TrackPoint> = points.toList()

    /** Adds [point]; returns true when the buffer was rewritten (thinned), so the file must be rewritten too. */
    fun add(point: TrackPoint): Boolean {
        var thinned = false
        if (points.size >= capacity) {
            thinOldestHalf()
            thinned = true
        }
        points.add(point)
        return thinned
    }

    /** The oldest [max] points (the next batch); nothing is removed until [dropThrough]. */
    fun batch(max: Int): List<TrackPoint> = points.subList(0, minOf(max, points.size)).toList()

    /** Removes every point not newer than [t] (the server took the batch that ended at it). Returns how many went. */
    fun dropThrough(t: Long): Int {
        val before = points.size
        points.removeAll { it.t <= t }
        return before - points.size
    }

    /** Removes the points older than [maxAgeS] at [now] (the server would refuse them). Returns how many went. */
    fun expire(now: Long, maxAgeS: Int): Int {
        val before = points.size
        val oldest = now - maxAgeS * 1000L
        points.removeAll { it.t < oldest }
        return before - points.size
    }

    private fun thinOldestHalf() {
        val half = points.size / 2
        val kept = ArrayList<TrackPoint>(points.size - half / 2)
        // the very first point stays (where the gap began), then every second one of the oldest half
        for (i in 0 until half) if (i % 2 == 0) kept.add(points[i])
        for (i in half until points.size) kept.add(points[i])
        points.clear()
        points.addAll(kept)
    }
}

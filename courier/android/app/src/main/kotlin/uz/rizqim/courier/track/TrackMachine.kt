package uz.rizqim.courier.track

/**
 * The tracker's memory: where the courier stopped, what the server knows, when the last upload was. It decides
 * everything ([TrackRules]) and does nothing: the service gives it fixes, answers and the time, and acts on what it
 * says. Every time is milliseconds of the clock that never jumps (`elapsedRealtime`).
 *
 * One thread only (the service's worker).
 */
class TrackMachine {
    private var settings = TrackSettings()
    private var activeDelivery = false
    private var trackIdle = false
    private var keepActive = false
    private var configured = false

    /** Where the courier stood when they last left a place, and since when they have not left it. */
    private var stop: TrackPoint? = null
    private var stillSince = 0L

    private var lastKept: TrackPoint? = null
    private var lastUploadAt = 0L
    private var serverUploadS: Int? = null

    /** The point the server holds, and when it was last told that it is true. */
    private var held: TrackPoint? = null
    private var heldAt = 0L

    /** When a fix last said that the courier is still at [held]. */
    private var confirmedAt: Long? = null

    var regime: Regime = Regime.SILENT
        private set

    val sampling: Sampling? get() = TrackRules.sampling(regime, settings)

    /** The pace now; also how often the sleeping phone must be woken. */
    val uploadEveryS: Int get() = TrackRules.uploadEveryS(regime, serverUploadS, settings)

    /** A start, or a change while running (an order came or went, new numbers). The memory of the way stays. */
    fun configure(activeDelivery: Boolean, trackIdle: Boolean, keepActive: Boolean, settings: TrackSettings, now: Long) {
        if (!configured) lastUploadAt = now
        // An order came: the courier is about to set off, however long they have been standing
        if (!configured || (activeDelivery && !this.activeDelivery)) stillSince = now
        configured = true
        this.activeDelivery = activeDelivery
        this.trackIdle = trackIdle
        this.keepActive = keepActive
        this.settings = settings
    }

    /** The regime by the time and the battery. */
    fun refresh(now: Long, battery: Int?): Regime {
        regime = TrackRules.regime(activeDelivery, trackIdle, (now - stillSince) / 1000, battery, settings, keepActive)
        return regime
    }

    /** Whether the fix becomes a point; a courier who has left wakes the active regime with this very fix. */
    fun onFix(fix: TrackPoint, now: Long): Verdict {
        if (!fix.isValid) return Verdict.DROP_INVALID
        if (TrackRules.left(stop, fix)) {
            stop = fix
            stillSince = now
            if (regime == Regime.PAUSED) regime = Regime.ACTIVE
            if (regime == Regime.IDLE_PAUSED) regime = Regime.IDLE
        }
        val verdict = TrackRules.judge(lastKept, fix, regime, settings, lapsed = !alive(now))
        if (verdict.keeps) {
            lastKept = fix
            if (stop == null) stop = fix
        }
        if (held != null) confirmedAt = if (TrackRules.left(held, fix)) null else fix.at
        return verdict
    }

    fun uploadDue(now: Long, buffered: Int): Boolean =
        TrackRules.uploadDue(regime, (now - lastUploadAt) / 1000, buffered, serverUploadS, settings)

    /**
     * `still` of an empty batch: "my last point is true now". Only when the server still holds that point and the phone
     * has just seen that the courier is there: with location switched off nobody knows, and nothing is claimed.
     */
    fun still(now: Long, batch: List<TrackPoint>): Boolean {
        val seen = confirmedAt ?: return false
        val fresh = maxOf(SEEN_WITHIN_S, 3 * (sampling?.sampleS ?: return false)) * 1000L
        return batch.isEmpty() && alive(now) && now - seen <= fresh
    }

    fun onUploadStarted(now: Long) {
        lastUploadAt = now
    }

    /** [startedAt]: when the upload began (the server's own clock for the point started no earlier). */
    fun onUploaded(outcome: Outcome, batch: List<TrackPoint>, still: Boolean, accepted: Int, startedAt: Long, uploadS: Int?) {
        if (uploadS != null) serverUploadS = uploadS
        if (outcome != Outcome.TAKEN) return
        if (batch.isNotEmpty() && accepted > 0) {
            held = batch.last()
            heldAt = startedAt
            confirmedAt = held?.at
        } else if (still) {
            heldAt = startedAt
        }
    }

    /** The server still holds the last point. */
    private fun alive(now: Long): Boolean = held != null && now - heldAt < TrackRules.POINT_LIFE_S * 1000L

    private companion object {
        const val SEEN_WITHIN_S = 60
    }
}

package uz.rizqim.courier.track

/**
 * What the tracker does now (docs/PHASE7_PLAN.md, "Telefon rejimlari"):
 *
 * | regime      | when                                              | location         | upload             |
 * |-------------|---------------------------------------------------|------------------|--------------------|
 * | ACTIVE      | an order, on the way                              | GPS, 10 s, 25 m  | 30 s or 6 points   |
 * | PAUSED      | an order, standing for 3 minutes                  | no GPS, 60 s     | 60 s               |
 * | IDLE        | no order, the store follows (`track_idle`)        | no GPS, 60 s, 150 m | 120 s           |
 * | IDLE_PAUSED | the same, standing for 3 minutes or battery < 10% | no GPS, 300 s    | 300 s              |
 * | SILENT      | no order, `track_idle` off                        | not asked for    | empty, every 300 s |
 */
enum class Regime { ACTIVE, PAUSED, IDLE, IDLE_PAUSED, SILENT }

/** HIGH switches GPS on; BALANCED is Wi-Fi and the antennas. */
enum class Accuracy { HIGH, BALANCED }

data class Sampling(
    val accuracy: Accuracy,
    /** Seconds between fixes. */
    val sampleS: Int,
    /** Metres that make a new point; `null`: standing, a fix only says whether the courier has left. */
    val minDistanceM: Int?,
)

/** Why a fix was kept or dropped (the reason is logged in the field test, never the coordinates). */
enum class Verdict {
    KEEP_MOVED,

    /** The same place once more: the server has forgotten the last point. */
    KEEP_AGAIN,
    DROP_INVALID,
    DROP_INACCURATE,
    DROP_OLD,
    DROP_TOO_SOON,
    DROP_TOO_CLOSE,
}

val Verdict.keeps: Boolean get() = this == Verdict.KEEP_MOVED || this == Verdict.KEEP_AGAIN

/** What an answer means for the batch and for the tracking. */
enum class Outcome {
    /** The server has it: forget the whole batch, however many points it accepted. */
    TAKEN,

    /** The server will never take it: forget it, go on. */
    DROP,

    /** Busy, broken or no network: the points wait for the next regular upload. */
    KEEP,

    /** The shift is over or the token is dead: stop, forget the token and the points. */
    STOP,
}

/** The rules themselves, as pure functions; [TrackMachine] puts them on a timeline. */
object TrackRules {
    /** A rougher fix is never sent (the server would leave it out). */
    const val MAX_ACCURACY_M = 100f

    /** Not farther than this from where they stopped: the courier is still there. */
    const val STILL_WITHIN_M = 50.0
    const val STILL_AFTER_S = 180
    const val LOW_BATTERY_PCT = 10

    /** How long the server keeps a point nobody confirms. */
    const val POINT_LIFE_S = 180

    /** The same place is sent again at most this often. */
    const val AGAIN_AFTER_S = 60

    /** Never upload more often than this, whatever happens. */
    const val MIN_UPLOAD_GAP_S = 10

    /** Never less often than this, whatever the server says: it calls a courier silent for longer "lost". */
    const val MAX_UPLOAD_S = 900

    /** [stillS]: seconds since the courier last left a place; [batteryPct] `null` when unknown. */
    fun regime(
        activeDelivery: Boolean,
        trackIdle: Boolean,
        stillS: Long,
        batteryPct: Int?,
        settings: TrackSettings,
        keepActive: Boolean = false,
    ): Regime = when {
        // The field test's walking rows count fixes against the active pace: a stop at a crossing must not thin them
        keepActive -> Regime.ACTIVE
        activeDelivery -> if (stillS >= STILL_AFTER_S) Regime.PAUSED else Regime.ACTIVE
        !trackIdle -> Regime.SILENT
        stillS >= STILL_AFTER_S || (batteryPct != null && batteryPct < LOW_BATTERY_PCT) -> Regime.IDLE_PAUSED
        else -> Regime.IDLE
    }

    /** What to ask of the phone in [regime]; `null`: nothing at all. */
    fun sampling(regime: Regime, settings: TrackSettings): Sampling? = when (regime) {
        Regime.ACTIVE -> Sampling(Accuracy.HIGH, settings.activeSampleS, settings.activeDistanceM)
        Regime.PAUSED -> Sampling(Accuracy.BALANCED, settings.pausedSampleS, null)
        Regime.IDLE -> Sampling(Accuracy.BALANCED, settings.idleSampleS, settings.idleDistanceM)
        Regime.IDLE_PAUSED -> Sampling(Accuracy.BALANCED, settings.heartbeatS, null)
        Regime.SILENT -> null
    }

    /**
     * Whether the courier has left [stop]. A fix too rough to be sent counts too: in PAUSED there is no GPS, and
     * waiting for a good fix would cost the first minutes of the way.
     */
    fun left(stop: TrackPoint?, next: TrackPoint): Boolean =
        stop != null && next.isValid && distanceMeters(stop, next) > maxOf(STILL_WITHIN_M, next.acc.toDouble())

    /**
     * Whether [next] becomes a point after [last] (`null`: the first one). [lapsed]: the server no longer knows where
     * the courier is ([POINT_LIFE_S] passed), so the same place is worth sending again.
     *
     * Time is counted by [TrackPoint.at], the clock that never jumps: a phone whose date is set back or forward goes on.
     */
    fun judge(last: TrackPoint?, next: TrackPoint, regime: Regime, settings: TrackSettings, lapsed: Boolean = false): Verdict {
        if (!next.isValid) return Verdict.DROP_INVALID
        if (next.acc > MAX_ACCURACY_M) return Verdict.DROP_INACCURATE
        if (last == null) return Verdict.KEEP_MOVED
        val sampling = sampling(regime, settings) ?: return Verdict.DROP_TOO_SOON
        val dt = next.at - last.at
        if (dt <= 0) return Verdict.DROP_OLD
        val again = lapsed && dt >= AGAIN_AFTER_S * 1000L
        if (sampling.minDistanceM == null) return if (again) Verdict.KEEP_AGAIN else Verdict.DROP_TOO_CLOSE
        if (dt < sampling.sampleS * 1000L) return Verdict.DROP_TOO_SOON
        if (distanceMeters(last, next) >= sampling.minDistanceM) return Verdict.KEEP_MOVED
        return if (again) Verdict.KEEP_AGAIN else Verdict.DROP_TOO_CLOSE
    }

    /**
     * Seconds between uploads in [regime]. [serverUploadS]: `upload_s` of the last answer, the pace of the active
     * regime (the server doubles it under pressure: 30, 60, 120, 300); the longer of the two holds.
     */
    fun uploadEveryS(regime: Regime, serverUploadS: Int?, settings: TrackSettings): Int {
        val own = when (regime) {
            Regime.ACTIVE -> settings.activeUploadS
            Regime.PAUSED -> settings.pausedSampleS
            Regime.IDLE -> settings.idleUploadS
            Regime.IDLE_PAUSED, Regime.SILENT -> settings.heartbeatS
        }
        return maxOf(own, serverUploadS ?: 0).coerceAtMost(MAX_UPLOAD_S)
    }

    /** Points that bring the active upload forward: 6 at 30 s and 10 s. */
    private fun uploadAtPoints(uploadEveryS: Int, settings: TrackSettings): Int =
        maxOf(6, 2 * uploadEveryS / maxOf(1, settings.activeSampleS))

    /**
     * Whether an upload is due [sinceLastS] seconds after the last attempt, successful or not: a refused upload and one
     * without an answer are tried again at the same pace, never faster.
     */
    fun uploadDue(regime: Regime, sinceLastS: Long, buffered: Int, serverUploadS: Int?, settings: TrackSettings): Boolean {
        if (sinceLastS < MIN_UPLOAD_GAP_S) return false
        val every = uploadEveryS(regime, serverUploadS, settings)
        if (sinceLastS >= every) return true
        return when (regime) {
            Regime.ACTIVE -> buffered >= uploadAtPoints(every, settings)
            // The one point of five minutes must not wait until it is too old to be taken
            Regime.IDLE_PAUSED -> buffered > 0 && sinceLastS >= every / 2
            Regime.PAUSED, Regime.IDLE, Regime.SILENT -> false
        }
    }

    /**
     * What an answer means, by its status alone: nginx refuses with its own 429 and 503, without a reason in the body.
     * [answered]: a 2xx whose body is the contract's.
     */
    fun outcome(status: Int, answered: Boolean, shiftOpen: Boolean): Outcome = when {
        answered && !shiftOpen -> Outcome.STOP
        answered -> Outcome.TAKEN
        status == 401 -> Outcome.STOP
        status == 413 || status == 422 -> Outcome.DROP
        else -> Outcome.KEEP
    }

    /**
     * A field test that was started and never stopped ends by itself: the longest row lasts 90 minutes, so after
     * [maxHours] the "wanted" mark no longer restarts the tracking when the app is opened. A shift is ended by the
     * server, not by this.
     */
    fun testExpired(startedAt: Long, now: Long, maxHours: Int = 6): Boolean =
        startedAt <= 0 || now < startedAt || now - startedAt > maxHours * 3_600_000L

    /** An ingest token lives a day; one kept longer (a phone that lay switched off) is thrown away unused. */
    fun tokenOutlived(savedAt: Long, now: Long, hours: Int = 24): Boolean = now - savedAt >= hours * 3_600_000L

    /** The phone was already on when the tracking began: a dead service is then not the work of a restart or an empty battery. */
    fun phoneStayedOn(startedAt: Long, now: Long, elapsed: Long): Boolean = now - elapsed < startedAt

    /** The tracker sends to an `https://` address only (cleartext is blocked on the phone anyway). */
    fun urlAllowed(url: String): Boolean =
        url.length > "https://".length && url.startsWith("https://", ignoreCase = true)
}

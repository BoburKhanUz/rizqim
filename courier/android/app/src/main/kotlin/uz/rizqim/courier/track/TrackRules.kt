package uz.rizqim.courier.track

/**
 * Sampling and upload rules of docs/PHASE7_PLAN.md 7.5, as pure functions.
 *
 * | regime  | sample             | upload                                  |
 * |---------|--------------------|-----------------------------------------|
 * | ACTIVE  | 10 s, 25 m, <=100 m | every 30 s or 6 points                  |
 * | IDLE    | 60 s, 150 m        | every 120 s (`track_idle` on)           |
 * | PAUSED  | one point / 5 min  | with it (still > 3 min, or low battery) |
 * | SILENT  | no points          | an empty batch every 5 min (`track_idle` off) |
 */
enum class Regime { ACTIVE, IDLE, PAUSED, SILENT }

data class Sampling(
    /** Seconds between kept points. */
    val sampleS: Int,
    /** Metres the courier must have moved for a point to be kept. */
    val minDistanceM: Int,
    /** Seconds between uploads. */
    val uploadS: Int,
)

/**
 * What the server may tune (`gps` of `GET /courier/me` and the answer of every upload); the defaults are the plan's.
 */
data class TrackSettings(
    val active: Sampling = Sampling(sampleS = 10, minDistanceM = 25, uploadS = 30),
    val idle: Sampling = Sampling(sampleS = 60, minDistanceM = 150, uploadS = 120),
    /** PAUSED and SILENT: one point (or an empty batch) this often. */
    val heartbeatS: Int = 300,
    val maxAccuracyM: Float = 100f,
    /** Still for longer than this: PAUSED. */
    val stillAfterS: Int = 180,
    /** Below this battery level a courier without an active delivery is PAUSED. */
    val lowBatteryPct: Int = 10,
    val maxBatch: Int = 50,
    /** Points older than this are not worth sending: the server refuses them (time +-5 minutes). */
    val maxAgeS: Int = 300,
    /** Never upload more often than this, whatever happens (the server allows 6 a minute per token). */
    val minUploadGapS: Int = 10,
    /** An upload that got no answer at all is tried once more after this ([TrackRules.quickRetry]). */
    val quickRetryS: Int = 10,
)

/** Why a fix was kept or dropped (the reason is logged in the field test, never the coordinates). */
enum class Verdict { KEEP_MOVED, KEEP_HEARTBEAT, DROP_INVALID, DROP_INACCURATE, DROP_OLD, DROP_TOO_SOON, DROP_TOO_CLOSE }

val Verdict.keeps: Boolean get() = this == Verdict.KEEP_MOVED || this == Verdict.KEEP_HEARTBEAT

object TrackRules {
    /**
     * The regime the tracker works in.
     *
     * [stillS]: seconds since the courier last moved by the regime's distance; [batteryPct] `null` when unknown.
     */
    fun regime(
        activeDelivery: Boolean,
        trackIdle: Boolean,
        stillS: Long,
        batteryPct: Int?,
        settings: TrackSettings = TrackSettings(),
        keepActive: Boolean = false,
    ): Regime = when {
        // The field test's walking rows count fixes against the active pace: a stop at a crossing must not thin them
        keepActive -> Regime.ACTIVE
        !activeDelivery && !trackIdle -> Regime.SILENT
        stillS > settings.stillAfterS -> Regime.PAUSED
        !activeDelivery && batteryPct != null && batteryPct < settings.lowBatteryPct -> Regime.PAUSED
        activeDelivery -> Regime.ACTIVE
        else -> Regime.IDLE
    }

    /** The sampling of [regime]; PAUSED keeps the distance of where it came from so that movement wakes it up. */
    fun sampling(regime: Regime, activeDelivery: Boolean, settings: TrackSettings = TrackSettings()): Sampling =
        when (regime) {
            Regime.ACTIVE -> settings.active
            Regime.IDLE -> settings.idle
            Regime.PAUSED, Regime.SILENT -> if (activeDelivery) settings.active else settings.idle
        }

    /**
     * Whether [next] is kept after [last] (the last kept point; `null`: the first one).
     *
     * A point is kept when the courier moved by the distance and the sample time passed, or, standing still, once
     * every heartbeat. Anything inaccurate, impossible, or not newer than [last] is dropped.
     *
     * [elapsedSinceLastMs]: time since [last] was kept by a clock that never jumps (`elapsedRealtime`), when the
     * caller has one. Point times are wall clock; if that clock is set back, every new fix would look older than
     * [last] until the clock caught up. With real time having passed, the elapsed time is used in place of the
     * difference of the two wall times.
     */
    fun judge(
        last: TrackPoint?,
        next: TrackPoint,
        sampling: Sampling,
        settings: TrackSettings = TrackSettings(),
        elapsedSinceLastMs: Long? = null,
    ): Verdict {
        if (!next.isValid) return Verdict.DROP_INVALID
        if (next.acc > settings.maxAccuracyM) return Verdict.DROP_INACCURATE
        if (last == null) return Verdict.KEEP_MOVED
        var dt = next.t - last.t
        if (dt <= 0) {
            if (elapsedSinceLastMs == null || elapsedSinceLastMs < sampling.sampleS * 1000L) return Verdict.DROP_OLD
            dt = elapsedSinceLastMs
        }
        if (dt >= settings.heartbeatS * 1000L) {
            return if (distanceMeters(last, next) >= sampling.minDistanceM) Verdict.KEEP_MOVED else Verdict.KEEP_HEARTBEAT
        }
        if (dt < sampling.sampleS * 1000L) return Verdict.DROP_TOO_SOON
        if (distanceMeters(last, next) < sampling.minDistanceM) return Verdict.DROP_TOO_CLOSE
        return Verdict.KEEP_MOVED
    }

    /**
     * Seconds between uploads in [regime]. [serverUploadS] is the `upload_s` of the last answer (the server doubles
     * it under pressure: 30, 60, 120, 300); it only ever slows the active regime down.
     */
    fun uploadEveryS(regime: Regime, serverUploadS: Int?, settings: TrackSettings = TrackSettings()): Int =
        when (regime) {
            Regime.ACTIVE -> maxOf(settings.active.uploadS, serverUploadS ?: 0)
            Regime.IDLE -> maxOf(settings.idle.uploadS, serverUploadS ?: 0)
            Regime.PAUSED, Regime.SILENT -> maxOf(settings.heartbeatS, serverUploadS ?: 0)
        }

    /** Points that trigger an upload before its time in the active regime: 6 at the plan's 30 s / 10 s. */
    fun uploadAtPoints(uploadEveryS: Int, settings: TrackSettings = TrackSettings()): Int =
        maxOf(6, 2 * uploadEveryS / maxOf(1, settings.active.sampleS))

    /**
     * Whether an upload is due [sinceLastS] seconds after the last attempt (successful or not: a refused upload is
     * retried at the same pace, never faster) with [buffered] points waiting.
     */
    fun uploadDue(
        regime: Regime,
        sinceLastS: Long,
        buffered: Int,
        serverUploadS: Int? = null,
        settings: TrackSettings = TrackSettings(),
    ): Boolean {
        if (sinceLastS < settings.minUploadGapS) return false
        val every = uploadEveryS(regime, serverUploadS, settings)
        if (sinceLastS >= every) return true
        return when (regime) {
            Regime.ACTIVE -> buffered >= uploadAtPoints(every, settings)
            // "with it": the heartbeat point goes as soon as it is taken
            Regime.PAUSED -> buffered > 0 && sinceLastS >= settings.minUploadGapS * 3L
            Regime.IDLE, Regime.SILENT -> false
        }
    }

    /**
     * Whether a failed upload is tried once more after [TrackSettings.quickRetryS] instead of at the next regular
     * time. Only when there was no answer at all ([status] 0): asleep in Doze the phone is woken by an alarm about
     * every nine minutes and the radio may not be up yet, so waiting for the next alarm would double the gap. An
     * answer of the server (429, 503, anything) keeps the pace: it is never retried faster (7.5).
     */
    fun quickRetry(status: Int, alreadyRetried: Boolean): Boolean = status == 0 && !alreadyRetried

    /**
     * A field test that was started and never stopped ends by itself: the longest row lasts 90 minutes, so after
     * [maxHours] the "wanted" mark no longer restarts the tracking when the app is opened. A shift (ingest mode) is
     * ended by the server, not by this.
     */
    fun testExpired(startedAt: Long, now: Long, maxHours: Int = 6): Boolean =
        startedAt <= 0 || now < startedAt || now - startedAt > maxHours * 3_600_000L

    /** The field test sends its requests to an `https://` address only (cleartext is blocked on the phone anyway). */
    fun testUrlAllowed(url: String): Boolean =
        url.length > "https://".length && url.startsWith("https://", ignoreCase = true)
}
